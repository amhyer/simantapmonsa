<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SuperAdmin\TenantDataDeletionService;
use App\Support\SessionSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Pengelolaan akses pengguna lintas sekolah oleh Super Admin:
 * tautan tenant, mode impersonate, reset kredensial/MFA admin sekolah, dan hapus akun.
 */
class TenantAccessController extends Controller
{
    public function assignTenant(Request $request, User $user)
    {
        $validated = $request->validate([
            'tenant_id' => 'required|exists:tenants,id',
        ]);

        $tenant = Tenant::findOrFail($validated['tenant_id']);
        if ($user->tenant_id !== null && (int) $user->tenant_id !== (int) $tenant->id) {
            return back()->with('error', 'Pemindahan akun antar sekolah dinonaktifkan sampai riwayat datanya dapat dipindahkan dengan aman.');
        }
        $user->tenant_id = $tenant->id;
        $user->save();

        // NISN tidak cukup menjadi bukti untuk memindahkan data siswa lama.

        return back()->with('success', "Akun '{$user->nama_lengkap}' berhasil ditautkan kembali ke sekolah {$tenant->nama_sekolah}.");
    }

    public function impersonate(Request $request, Tenant $tenant)
    {
        $admin = User::where('tenant_id', $tenant->id)
            ->where('peran', 'admin')
            ->first();

        if (! $admin) {
            return back()->with('error', "Gagal: Sekolah '{$tenant->nama_sekolah}' belum memiliki akun administrator.");
        }

        if (! $admin->aktif || $admin->archived_at !== null) {
            return back()->with('error', "Gagal: Akun administrator sekolah '{$tenant->nama_sekolah}' sedang nonaktif.");
        }

        $superAdminId = auth()->id();
        session([
            'impersonator_id' => $superAdminId,
            'impersonator_tenant_uuid' => $tenant->uuid,
        ]);

        auth()->login($admin);
        // Perpindahan hak akses wajib meregenerasi sesi (anti session fixation),
        // sama seperti login normal di LoginController.
        $request->session()->regenerate();

        Log::info('Super admin impersonate admin sekolah', [
            'super_admin_id' => $superAdminId,
            'target_admin_id' => $admin->id,
            'tenant_id' => $tenant->id,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('admin.dashboard')
            ->with('success', "Berhasil masuk ke dasbor sekolah '{$tenant->nama_sekolah}'. Anda sedang dalam mode supervisi.");
    }

    public function leaveImpersonate(Request $request)
    {
        $superAdminId = session('impersonator_id');
        $tenantUuid = session('impersonator_tenant_uuid');

        if (! $superAdminId) {
            return redirect()->route('home');
        }

        $superAdmin = User::withTrashed()->find($superAdminId);
        if (! $superAdmin || ! $superAdmin->aktif || $superAdmin->archived_at !== null || $superAdmin->peran !== 'super_admin') {
            session()->forget(['impersonator_id', 'impersonator_tenant_uuid']);
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        session()->forget(['impersonator_id', 'impersonator_tenant_uuid']);
        auth()->login($superAdmin);
        $request->session()->regenerate();

        Log::info('Super admin keluar dari mode impersonate', [
            'super_admin_id' => $superAdmin->id,
            'ip' => $request->ip(),
        ]);

        if ($tenantUuid) {
            return redirect()->route('superadmin.tenants.show', $tenantUuid)
                ->with('success', 'Kembali ke sesi Super Administrator.');
        }

        return redirect()->route('superadmin.dashboard')
            ->with('success', 'Kembali ke sesi Super Administrator.');
    }

    public function resetAdminMfa(Request $request, Tenant $tenant)
    {
        $admin = User::withTrashed()
            ->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)
            ->where('peran', 'admin')
            ->first();

        if (! $admin) {
            return back()->with('error', "Sekolah '{$tenant->nama_sekolah}' belum memiliki akun administrator.");
        }

        $admin->forceFill([
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'mfa_last_used_window' => null,
            'remember_token' => Str::random(60),
        ])->save();

        SessionSecurity::invalidateUserSessions((int) $admin->id);

        Log::warning('Super admin mereset MFA admin sekolah', [
            'super_admin_id' => auth()->id(),
            'target_admin_id' => $admin->id,
            'tenant_id' => $tenant->id,
            'ip' => $request->ip(),
        ]);

        return back()->with('success', "MFA untuk administrator sekolah '{$tenant->nama_sekolah}' ({$admin->nama_pengguna}) berhasil direset.");
    }

    public function resetAdminPassword(Request $request, Tenant $tenant)
    {
        $admin = User::withTrashed()
            ->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)
            ->where('peran', 'admin')
            ->first();

        if (! $admin) {
            return back()->with('error', "Gagal: Sekolah '{$tenant->nama_sekolah}' belum memiliki akun administrator.");
        }

        $validated = $request->validate([
            'password_baru' => ['required', 'string', Password::defaults()],
        ]);

        $admin->forceFill([
            'kata_sandi' => Hash::make($validated['password_baru']),
            'force_password_change' => true,
            'remember_token' => Str::random(60),
        ])->save();

        SessionSecurity::invalidateUserSessions((int) $admin->id);

        Log::info('Super admin mereset kata sandi admin sekolah', [
            'super_admin_id' => auth()->id(),
            'target_admin_id' => $admin->id,
            'tenant_id' => $tenant->id,
            'ip' => $request->ip(),
        ]);

        return back()->with('success', "Kata sandi admin sekolah '{$admin->nama_lengkap}' ({$admin->nama_pengguna}) berhasil direset!");
    }

    public function destroyUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.');
        }

        if ($user->peran === 'super_admin' && User::where('peran', 'super_admin')->count() <= 1) {
            return back()->with('error', 'Tidak dapat menghapus Super Admin terakhir dalam sistem.');
        }

        $nama = $user->nama_lengkap ?? $user->nama_pengguna;
        app(TenantDataDeletionService::class)->forceDeleteUsers([(int) $user->id]);

        return back()->with('success', "Akun pengguna '{$nama}' berhasil dihapus permanen dari sistem.");
    }

    public function bulkDestroyUsers(Request $request)
    {
        $request->validate([
            'user_ids' => 'required|array',
            'user_ids.*' => 'exists:users,id',
        ], [
            'user_ids.required' => 'Pilih minimal satu akun pengguna yang ingin dihapus.',
        ]);

        $currentId = (int) auth()->id();
        $rawIds = array_map('intval', $request->input('user_ids', []));

        $targetIds = User::withTrashed()
            ->whereIn('id', $rawIds)
            ->where('id', '!=', $currentId)
            ->where('peran', '!=', 'super_admin')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($targetIds)) {
            return back()->with('error', 'Tidak ada akun valid yang dapat dihapus.');
        }

        $count = app(TenantDataDeletionService::class)->forceDeleteUsers($targetIds);

        return back()->with('success', "Sebanyak {$count} akun pengguna berhasil dihapus permanen.");
    }
}
