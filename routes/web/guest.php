<?php

use App\Http\Controllers\AccountProfileController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\MfaSettingsController;
use App\Http\Controllers\Auth\RegisterRedirectController;
use App\Http\Controllers\Auth\RegisterSekolahController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Media\PegawaiFotoController;
use App\Http\Controllers\Media\SiswaFotoController;
use App\Http\Controllers\Pegawai\PresensiController;
use App\Http\Controllers\Security\CspReportController;
use App\Http\Controllers\TkaController as TkaStatsController;
use App\Http\Middleware\CspReportOnlyHeaders;
use App\Http\Middleware\IdentifyTenant;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Landing Page & Halaman Publik
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/demo', [LandingController::class, 'demo'])->name('demo');
Route::get('/kebijakan-privasi', [LandingController::class, 'kebijakanPrivasi'])->name('legal.privasi');
Route::get('/syarat-ketentuan', [LandingController::class, 'syaratKetentuan'])->name('legal.syarat');
Route::get('/offline', [LandingController::class, 'offline'])->name('offline');
Route::get('/sitemap.xml', [LandingController::class, 'sitemap'])->name('sitemap');

// TKA Statistics (public view, protected write)
Route::get('/tka-statistik', [TkaStatsController::class, 'index'])->name('tka.statistik');
Route::get('/api/tka-statistik', [TkaStatsController::class, 'api'])->middleware('throttle:60,1')->name('tka.api');
Route::post('/tka-statistik/refresh', [TkaStatsController::class, 'refresh'])
    ->middleware(['auth', 'role:admin,super_admin', 'throttle:10,1'])
    ->name('tka.refresh');

// Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
    Route::get('/mfa/challenge', [MfaChallengeController::class, 'show'])->name('mfa.challenge');
    Route::post('/mfa/challenge', [MfaChallengeController::class, 'verify'])->middleware('throttle:10,1')->name('mfa.challenge.verify');
    // Tidak ada registrasi untuk guru, siswa, maupun orang tua.
    // Akses /register langsung diarahkan ke Pendaftaran Akun Sekolah (jika diaktifkan).
    Route::get('/register', RegisterRedirectController::class)
        ->name('register');

    // Reset sandi mandiri. Pengguna yang belum punya email tetap diarahkan ke admin.
    Route::get('/lupa-sandi', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/lupa-sandi', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-sandi/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-sandi', [ResetPasswordController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');

    // Pendaftaran Sekolah Baru (Multi-Tenant SaaS)
    Route::get('/daftar-sekolah', [RegisterSekolahController::class, 'create'])->name('sekolah.register');
    Route::post('/daftar-sekolah', [RegisterSekolahController::class, 'store'])->middleware('throttle:5,1')->name('sekolah.register.store');
});

// Status & Verifikasi Email Pendaftaran Sekolah (dapat diakses baik saat guest maupun sudah login)
Route::get('/daftar-sekolah/status/{uuid}', [RegisterSekolahController::class, 'status'])->whereUuid('uuid')->middleware('throttle:30,1')->name('sekolah.status');
Route::get('/daftar-sekolah/verifikasi/{uuid}/{token}', [RegisterSekolahController::class, 'verifyEmail'])->whereUuid('uuid')->middleware('throttle:10,1')->name('sekolah.verify-email');
Route::post('/daftar-sekolah/verifikasi/{uuid}/kirim-ulang', [RegisterSekolahController::class, 'resendVerificationEmail'])->whereUuid('uuid')->middleware('throttle:5,1')->name('sekolah.verify-email.resend');
Route::post('/csp-report', [CspReportController::class, 'store'])
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        IdentifyTenant::class,
        CspReportOnlyHeaders::class,
    ])
    ->middleware('throttle:csp-report')
    ->name('csp.report');

Route::post('/logout', [LoginController::class, 'logout'])->middleware('throttle:30,1')->name('logout');

Route::get('/media/siswa/{siswa:uuid}/foto', [SiswaFotoController::class, 'show'])
    ->middleware(['auth', 'school.context'])
    ->name('media.siswa.foto');

Route::get('/media/pegawai/{user:uuid}/foto', [PegawaiFotoController::class, 'show'])
    ->middleware(['auth', 'school.context'])
    ->name('media.pegawai.foto');

// Force Password Change
Route::middleware(['auth'])->group(function () {
    Route::get('/force-password-change', [ForcePasswordChangeController::class, 'show'])->name('force-password-change.show');
    Route::put('/force-password-change', [ForcePasswordChangeController::class, 'update'])->middleware('throttle:10,1')->name('force-password-change.update');
});

// Profil & Ubah Kata Sandi Mandiri (semua peran terautentikasi)
Route::middleware(['auth', 'force.password.change', 'mfa.setup'])->prefix('akun')->name('account.')->group(function () {
    Route::get('/profil', [AccountProfileController::class, 'show'])->name('profile.show');
    Route::put('/profil', [AccountProfileController::class, 'updateProfile'])->middleware('throttle:10,1')->name('profile.update');
    Route::put('/profil/password', [AccountProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');
    Route::get('/keamanan/mfa', [MfaSettingsController::class, 'show'])->name('mfa.show');
    Route::post('/keamanan/mfa/aktifkan', [MfaSettingsController::class, 'enable'])->middleware('throttle:10,1')->name('mfa.enable');
    Route::post('/keamanan/mfa/recovery', [MfaSettingsController::class, 'regenerateRecoveryCodes'])->middleware('throttle:5,1')->name('mfa.recovery');
    Route::delete('/keamanan/mfa', [MfaSettingsController::class, 'disable'])->middleware('throttle:5,1')->name('mfa.disable');
});

// Presensi mandiri pegawai (guru, kepala sekolah, dan tendik): kartu identitas QR & geofence sekolah.
Route::middleware(['auth', 'role:guru,kepsek,tendik', 'force.password.change', 'mfa.setup', 'school.context', 'tenant.feature:presensi', 'menu.telemetry'])
    ->prefix('presensi/pegawai')->name('presensi.pegawai.')->group(function () {
        Route::get('/', [PresensiController::class, 'index'])->name('index');
        Route::get('/kartu-identitas', [PresensiController::class, 'kartuSaya'])->name('kartu');
        Route::post('/scan', [PresensiController::class, 'scanMandiri'])->middleware('throttle:20,1')->name('scan');
        Route::post('/masuk', [PresensiController::class, 'masuk'])->middleware('throttle:10,1')->name('masuk');
        Route::post('/pulang', [PresensiController::class, 'pulang'])->middleware('throttle:10,1')->name('pulang');
    });

// Dashboard redirect (controller invokable agar route:cache berfungsi)
Route::get('/dashboard', DashboardRedirectController::class)->name('home');
