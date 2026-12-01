<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUjianSsoSecret;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Rate limiter SSO Ujian Online untuk lonjakan login siswa bersamaan.
 * Memakai SQLite in-memory + cache array agar tidak menyentuh database lokal.
 */
class UjianSsoRateLimitTest extends TestCase
{
    private const SECRET = 'test-sso-secret-yang-cukup-panjang-123456';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'services.ujian_sso.secret' => self::SECRET,
            'services.ujian_sso.verify_per_minute' => 2000,
            'services.ujian_sso.code_per_minute' => 10,
        ]);
        DB::purge('sqlite');

        Schema::create('siswa', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nik')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Cache::flush();
    }

    private function siswa(): User
    {
        $nik = (string) random_int(1000000000, 9999999999);
        DB::table('siswa')->insert(['id' => (string) Str::uuid(), 'nik' => $nik]);

        $user = new User();
        $user->forceFill([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa ' . $nik,
            'username' => 'siswa' . $nik,
            'identitas' => $nik,
        ]);

        return $user;
    }

    /** Simpan kode langsung ke cache, seperti hasil sso-code. */
    private function issueCode(string $username): string
    {
        $code = Str::random(48);
        Cache::put('ujian_sso:' . hash('sha256', $code), [
            'username' => $username,
            'name' => 'Nama ' . $username,
        ], now()->addSeconds(60));

        return $code;
    }

    private function verify(string $code, ?string $secret = self::SECRET, string $ip = '10.0.0.5')
    {
        $headers = ['Accept' => 'application/json'];
        if ($secret !== null) {
            $headers['X-SSO-Secret'] = $secret;
        }

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/ujian/sso-verify', ['code' => $code], $headers);
    }

    public function test_seribu_verifikasi_dari_satu_ujian_back_tidak_kena_429()
    {
        for ($i = 0; $i < 1000; $i++) {
            $username = 'siswa' . $i;
            $this->verify($this->issueCode($username))
                ->assertOk()
                ->assertJson(['username' => $username]);
        }
    }

    public function test_verifikasi_melebihi_kuota_mendapat_429_dengan_retry_after()
    {
        config(['services.ujian_sso.verify_per_minute' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->verify($this->issueCode('s' . $i))->assertOk();
        }

        $this->verify($this->issueCode('s4'))
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_secret_salah_ditolak_dan_tidak_mengurangi_kuota_ujian_back()
    {
        config(['services.ujian_sso.verify_per_minute' => 2]);

        // Percobaan tidak sah dari IP lain: 30 kali 401, lalu 429.
        for ($i = 0; $i < 30; $i++) {
            $this->verify('kode-asal', 'secret-salah', '203.0.113.9')->assertStatus(401);
        }
        $this->verify('kode-asal', 'secret-salah', '203.0.113.9')
            ->assertStatus(429)
            ->assertHeader('Retry-After');
        $this->verify('kode-asal', null, '203.0.113.10')->assertStatus(401);

        // Kuota ujian-back (2) masih utuh.
        $this->verify($this->issueCode('a'))->assertOk();
        $this->verify($this->issueCode('b'))->assertOk();
    }

    public function test_kode_hanya_bisa_dipakai_sekali()
    {
        $code = $this->issueCode('siswa-x');

        $this->verify($code)->assertOk()->assertJson(['username' => 'siswa-x']);
        $this->verify($code)->assertStatus(404);
    }

    public function test_kode_yang_sedang_dikonsumsi_tidak_bisa_dipakai_request_lain()
    {
        $code = $this->issueCode('siswa-y');
        $key = 'ujian_sso:' . hash('sha256', $code);

        // Simulasikan request lain yang sedang memegang lock konsumsi kode ini.
        $lock = Cache::lock($key . ':consume', 10);
        $this->assertTrue($lock->get());

        $this->verify($code)->assertStatus(404);
        $this->assertNotNull(Cache::get($key), 'Data tetap milik request pemegang lock');

        $lock->release();
        $this->verify($code)->assertOk()->assertJson(['username' => 'siswa-y']);
        $this->verify($code)->assertStatus(404);
    }

    public function test_sso_code_dibatasi_per_akun_bukan_per_ip()
    {
        config(['services.ujian_sso.code_per_minute' => 2]);
        $ipSekolah = ['REMOTE_ADDR' => '192.168.1.50'];

        Sanctum::actingAs($this->siswa());
        $this->withServerVariables($ipSekolah)->postJson('/api/ujian/sso-code')->assertOk();
        $this->withServerVariables($ipSekolah)->postJson('/api/ujian/sso-code')->assertOk();
        $this->withServerVariables($ipSekolah)->postJson('/api/ujian/sso-code')
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // Siswa lain dari Wi-Fi sekolah yang sama tetap bisa.
        Sanctum::actingAs($this->siswa());
        $this->withServerVariables($ipSekolah)->postJson('/api/ujian/sso-code')
            ->assertOk()
            ->assertJsonStructure(['code', 'expires_in']);
    }

    public function test_alur_sso_code_lalu_verify_berhasil()
    {
        $siswa = $this->siswa();
        Sanctum::actingAs($siswa);

        $code = $this->postJson('/api/ujian/sso-code')->assertOk()->json('code');

        $this->verify($code)->assertOk()->assertJson(['username' => $siswa->username]);
    }

    /** Middleware rute setelah di-resolve dan diurutkan seperti saat runtime. */
    private function middlewareOf(string $uri, string $method): array
    {
        $router = app('router');
        $route = $router->getRoutes()->match(Request::create($uri, $method));

        return $router->gatherRouteMiddleware($route);
    }

    public function test_hanya_sso_verify_yang_lepas_dari_limiter_api_umum()
    {
        $apiThrottle = ThrottleRequests::class . ':api';

        $this->assertNotContains($apiThrottle, $this->middlewareOf('/api/ujian/sso-verify', 'POST'));
        $this->assertContains($apiThrottle, $this->middlewareOf('/api/ujian/sso-code', 'POST'));
        $this->assertContains($apiThrottle, $this->middlewareOf('/api/login', 'POST'));
        $this->assertContains($apiThrottle, $this->middlewareOf('/api/pesan-harian', 'GET'));
    }

    public function test_secret_divalidasi_sebelum_limiter_backend()
    {
        $middleware = $this->middlewareOf('/api/ujian/sso-verify', 'POST');

        $secretIndex = array_search(EnsureUjianSsoSecret::class, $middleware, true);
        $throttleIndex = array_search(ThrottleRequests::class . ':ujian-sso-verify', $middleware, true);

        $this->assertNotFalse($secretIndex);
        $this->assertNotFalse($throttleIndex);
        $this->assertLessThan($throttleIndex, $secretIndex);
    }
}
