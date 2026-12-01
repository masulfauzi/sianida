<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GuruController;
use App\Http\Controllers\IjinController;
use App\Http\Controllers\IjinKeluarKelasController;
use App\Http\Controllers\IjinSholatController;
use App\Http\Controllers\JenisIjinKelasController;
use App\Http\Controllers\FcmTokenController;
use App\Http\Controllers\JurnalController;
use App\Http\Controllers\KelasController;
use App\Http\Controllers\MapelController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\PresensiSholatController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\UjianSsoController;
use App\Http\Controllers\UjianSyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::get('/pesan-harian', function () {
    return response()->json(['status' => 200, 'message' => 'Pendidikan adalah kunci untuk membuka pintu masa depanmu. Setiap pelajaran adalah langkah menuju mimpi.'], 200);
});

// Public authentication routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/login-guru', [AuthController::class, 'login_guru']);

// Presensi kartu (RFID) - tanpa middleware, otentikasi via username/password di body
Route::post('/presensi-kartu', [PresensiController::class, 'presensiKartu']);

// Detail siswa berdasarkan NISN - tanpa middleware
Route::get('/siswa/nisn', [SiswaController::class, 'siswaByNisn']);

// Pencarian siswa berdasarkan nama - tanpa middleware
Route::get('/siswa/cari', [SiswaController::class, 'cariSiswa']);

// SSO Ujian Online: dipanggil server ujian (ujian-back) dengan header X-SSO-Secret, bukan oleh siswa
Route::post('/ujian/sso-verify', [UjianSsoController::class, 'verify'])
    ->withoutMiddleware('throttle:api')
    ->middleware(['ujian.sso.secret', 'throttle:ujian-sso-verify']);

// Throttle sinkron diberi prefix agar tiap endpoint punya counter sendiri (default: satu counter per IP).
// Sinkronisasi data siswa ke Ujian Online: dipanggil ujian-back dengan header X-Ujian-Secret
Route::get('/ujian/siswa', [UjianSyncController::class, 'siswa'])->middleware('throttle:10,1,ujian-siswa');

// Sinkronisasi bank soal ke Ujian Online: dipanggil ujian-back dengan header X-Ujian-Secret
Route::get('/ujian/bank-soal', [UjianSyncController::class, 'bankSoal'])->middleware('throttle:10,1,ujian-bank-soal');

// Satu bank soal (untuk sinkron per bank di Ujian Online)
Route::get('/ujian/bank-soal/{id}', [UjianSyncController::class, 'bankSoalDetail'])->middleware('throttle:30,1,ujian-bank-soal-detail');

// Protected routes (require authentication)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/revoke-all-tokens', [AuthController::class, 'revokeAllTokens']);

    // Siswa API endpoints
    Route::get('/siswa', [SiswaController::class, 'siswa']);
    Route::post('/siswa/upload-foto', [SiswaController::class, 'uploadFotoProfil']);

    // Guru API endpoints
    Route::get('/get_guru', [GuruController::class, 'index']);
    Route::get('/guru/profil', [GuruController::class, 'profil']);

    // Presensi API endpoints
    Route::post('/presensi', [PresensiController::class, 'store']);
    Route::get('/presensi/kelas/{idKelas}', [PresensiController::class, 'perKelas']);
    Route::get('/presensi/{userId}/{currentmonth}/{currentyear}', [PresensiController::class, 'index']);
    Route::put('/presensi/{id}', [PresensiController::class, 'update']);

    // Ijin API endpoints
    Route::get('/ijin', [IjinController::class, 'index']);
    Route::post('/ijin', [IjinController::class, 'store']);

    // Jenis Ijin Kelas API endpoints
    Route::get('/jenis-ijin-kelas', [JenisIjinKelasController::class, 'index']);

    // Ijin Keluar Kelas API endpoints
    Route::get('/riwayat-izin', [IjinKeluarKelasController::class, 'index']);
    Route::get('/daftar-ijin-siswa', [IjinKeluarKelasController::class, 'index_guru']);
    Route::post('/keluar-kelas', [IjinKeluarKelasController::class, 'store']);
    Route::get('/keluar-kelas/{id}', [IjinKeluarKelasController::class, 'show']);
    Route::patch('/keluar-kelas/{id}/approve', [IjinKeluarKelasController::class, 'approve']);

    // Presensi Sholat API endpoints
    Route::get('/presensi-sholat', [PresensiSholatController::class, 'index']);

    // Ijin Sholat API endpoints
    Route::get('/ijin-sholat', [IjinSholatController::class, 'index']);
    Route::post('/ijin-sholat', [IjinSholatController::class, 'store']);

    // Jurnal API endpoints
    Route::get('/jurnal', [JurnalController::class, 'index']);
    Route::post('/jurnal', [JurnalController::class, 'store']);
    Route::get('/jurnal/kelas/{idKelas}', [JurnalController::class, 'perKelas']);
    Route::get('/jurnal/{id}', [JurnalController::class, 'show']);

    // Push notification (token perangkat FCM)
    Route::post('/fcm-token', [FcmTokenController::class, 'store']);
    Route::delete('/fcm-token', [FcmTokenController::class, 'destroy']);

    // SSO Ujian Online: kode sekali pakai (60 detik) untuk login otomatis situs ujian
    Route::post('/ujian/sso-code', [UjianSsoController::class, 'code'])
        ->middleware('throttle:ujian-sso-code');

    // Kelas API endpoints
    Route::get('/kelas', [KelasController::class, 'index']);

    // Mapel API endpoints
    Route::get('/mapel', [MapelController::class, 'index']);
});
