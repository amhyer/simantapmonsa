<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\PlatformBillingController;
use App\Http\Controllers\SuperAdmin\PlatformMonitoringController;
use App\Http\Controllers\SuperAdmin\PlatformNotificationController;
use App\Http\Controllers\SuperAdmin\PlatformReferenceController;
use App\Http\Controllers\SuperAdmin\PlatformSettingsController;
use App\Http\Controllers\SuperAdmin\PlatformSystemController;
use App\Http\Controllers\SuperAdmin\TenantAccessController;
use App\Http\Controllers\SuperAdmin\TenantController;
use Illuminate\Support\Facades\Route;

// ==================== SUPER ADMIN ROUTES ====================
Route::middleware(['auth', 'role:super_admin', 'force.password.change', 'mfa.setup', 'menu.telemetry'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
    Route::post('/tenants', [TenantController::class, 'store'])->middleware('throttle:30,1')->name('tenants.store');
    Route::post('/tenants/bulk-destroy-expired', [TenantController::class, 'destroyExpiredTenants'])->middleware('throttle:10,1')->name('tenants.bulk-destroy-expired');
    Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
    Route::put('/tenants/{tenant}', [TenantController::class, 'update'])->middleware('throttle:30,1')->name('tenants.update');
    Route::post('/tenants/{tenant}/verify-dns', [TenantController::class, 'verifyCustomDomainDns'])->middleware('throttle:15,1')->name('tenants.verify-dns');
    Route::post('/tenants/{tenant}/extend', [TenantController::class, 'extend'])->middleware('throttle:20,1')->name('tenants.extend');
    Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->middleware('throttle:15,1')->name('tenants.destroy');
    Route::post('/tenants/{tenant}/toggle', [TenantController::class, 'toggleActive'])->middleware('throttle:30,1')->name('tenants.toggle');
    Route::post('/tenants/{tenant}/approve', [TenantController::class, 'approve'])->middleware('throttle:30,1')->name('tenants.approve');
    Route::post('/tenants/{tenant}/reject', [TenantController::class, 'reject'])->middleware('throttle:30,1')->name('tenants.reject');
    Route::post('/tenants/{tenant}/impersonate', [TenantAccessController::class, 'impersonate'])->middleware('throttle:20,1')->name('tenants.impersonate');
    Route::post('/tenants/{tenant}/reset-admin-password', [TenantAccessController::class, 'resetAdminPassword'])->middleware('throttle:10,1')->name('tenants.reset-admin-password');
    Route::post('/tenants/{tenant}/reset-admin-mfa', [TenantAccessController::class, 'resetAdminMfa'])->middleware('throttle:10,1')->name('tenants.reset-admin-mfa');
    Route::get('/users', [TenantController::class, 'users'])->name('users.index');
    Route::post('/users/{user}/reset-password', [PlatformSystemController::class, 'resetUserPassword'])->middleware('throttle:20,1')->name('users.reset-password');
    Route::post('/users/{user}/reset-mfa', [PlatformSystemController::class, 'resetUserMfa'])->middleware('throttle:20,1')->name('users.reset-mfa');
    Route::post('/users/{user}/toggle-active', [PlatformSystemController::class, 'toggleUserActive'])->middleware('throttle:30,1')->name('users.toggle-active');
    Route::delete('/users/{user}', [TenantAccessController::class, 'destroyUser'])->middleware('throttle:20,1')->name('users.destroy');
    Route::post('/users/bulk-destroy', [TenantAccessController::class, 'bulkDestroyUsers'])->middleware('throttle:10,1')->name('users.bulk-destroy');
    Route::post('/users/{user}/assign-tenant', [TenantAccessController::class, 'assignTenant'])->middleware('throttle:30,1')->name('users.assign-tenant');

    // Monitoring Kesiapan, Backup Terpusat, Feature Flags, Tagihan SPJ BOS, Referensi & Pengaturan Global
    Route::get('/monitoring', [PlatformMonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/monitoring/{tenant}/backup', [PlatformMonitoringController::class, 'triggerBackup'])->middleware('throttle:15,1')->name('monitoring.backup');
    Route::put('/tenants/{tenant}/features', [PlatformMonitoringController::class, 'updateFeatures'])->middleware('throttle:30,1')->name('tenants.features.update');
    Route::get('/sistem', [PlatformSystemController::class, 'index'])->name('system.index');

    Route::get('/tagihan', [PlatformBillingController::class, 'index'])->name('billing.index');
    Route::post('/tagihan', [PlatformBillingController::class, 'store'])->middleware('throttle:20,1')->name('billing.store');
    Route::post('/tagihan/{invoice}/verifikasi', [PlatformBillingController::class, 'verify'])->middleware('throttle:30,1')->name('billing.verify');
    Route::get('/tagihan/{invoice}/bukti', [PlatformBillingController::class, 'downloadProof'])->name('billing.proof');
    Route::get('/tagihan/{invoice}/pdf', [PlatformBillingController::class, 'cetakPdf'])->middleware('throttle:20,1')->name('billing.pdf');

    Route::get('/referensi', [PlatformReferenceController::class, 'index'])->name('references.index');
    Route::get('/referensi/mapel', [PlatformReferenceController::class, 'redirectToIndex']);
    Route::post('/referensi/hari-libur', [PlatformReferenceController::class, 'pushHoliday'])->middleware('throttle:15,1')->name('references.push-holiday');
    Route::post('/referensi/mapel', [PlatformReferenceController::class, 'pushSubjects'])->middleware('throttle:15,1')->name('references.push-subjects');
    Route::post('/referensi/tanggal-rapor', [PlatformReferenceController::class, 'pushTanggalRapor'])->middleware('throttle:15,1')->name('references.push-rapor-date');
    Route::post('/referensi/tka-framework', [PlatformReferenceController::class, 'pushTkaFramework'])->middleware('throttle:15,1')->name('references.push-tka');

    Route::get('/pengaturan', [PlatformSettingsController::class, 'index'])->name('settings.index');
    Route::put('/pengaturan', [PlatformSettingsController::class, 'update'])->middleware('throttle:20,1')->name('settings.update');

    // Pemberitahuan & Siaran ke Admin Sekolah + Tiket Bantuan Masuk
    Route::get('/pemberitahuan', [PlatformNotificationController::class, 'index'])->name('notifications.index');
    Route::post('/pemberitahuan', [PlatformNotificationController::class, 'store'])->middleware('throttle:20,1')->name('notifications.store');
    Route::post('/pemberitahuan/tiket/{ticket}/balas', [PlatformNotificationController::class, 'replyTicket'])->middleware('throttle:30,1')->name('notifications.reply-ticket');
    Route::post('/pemberitahuan/{notification}/toggle', [PlatformNotificationController::class, 'toggle'])->middleware('throttle:30,1')->name('notifications.toggle');
    Route::delete('/pemberitahuan/{notification}', [PlatformNotificationController::class, 'destroy'])->middleware('throttle:20,1')->name('notifications.destroy');
});

Route::post('/superadmin/impersonate/leave', [TenantAccessController::class, 'leaveImpersonate'])
    ->middleware('auth')
    ->name('superadmin.impersonate.leave');

Route::post('/admin/impersonate/leave', [UserController::class, 'leaveGuruImpersonate'])
    ->middleware('auth')
    ->name('admin.impersonate.leave');
