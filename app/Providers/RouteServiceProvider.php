<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // SSO diverifikasi oleh satu backend ujian, sehingga tidak memakai
        // limiter API umum yang hanya mengizinkan 60 request/menit per IP.
        RateLimiter::for('ujian-sso-verify', function () {
            return Limit::perMinute((int) config('services.ujian_sso.verify_per_minute', 2000))
                ->by('ujian-back');
        });

        // Penerbitan kode tetap dibatasi per akun siswa, bukan per IP sekolah.
        RateLimiter::for('ujian-sso-code', function (Request $request) {
            return Limit::perMinute((int) config('services.ujian_sso.code_per_minute', 10))
                ->by((string) optional($request->user())->getAuthIdentifier());
        });
    }
}
