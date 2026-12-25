<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SuperAdmin\TenantDataDeletionService;
use App\Support\SessionSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class TenantUserController extends Controller
{
    public function users(Request $request)
    {
        $search = trim((string) $request->get('q', ''));
        $peran = $request->get('peran');
        $wilayah = $request->get('wilayah');
        $tenantId = $request->get('tenant_id');
        $tab = $request->get('tab', 'semua'); // 'semua', 'per_sekolah', 'per_wilayah'
        $perPageParam = $request->get('per_page', '10');

        $query = User::withTrashed()->whereNull('deleted_at')->with('tenant');

        if ($search !== '') {
            $needle = '%'.mb_strtolower($search, 'UTF-8').'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(nama_lengkap) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(nama_pengguna) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$needle]));
        }

        if ($peran !== null && $peran !== '') {
            $query->where('peran', $peran);
        }

        if ($tenantId === 'unassigned') {
            $query->whereNull('tenant_id');
        } elseif ($tenantId !== null && $tenantId !== '') {
            $query->where('tenant_id', $tenantId);
        }

        if ($wilayah !== null && $wilayah !== '') {
            $query->whereHas('tenant', fn ($q) => $q->where('wilayah', $wilayah));
        }

        $perPage = $perPageParam === 'all' ? max(1, (clone $query)->count()) : (int) $perPageParam;
        if (! in_array($perPage, [10, 20, 50, 100], true) && $perPageParam !== 'all') {
            $perPage = 10;
            $perPageParam = '10';
        }

        $users = $query->orderByDesc('created_at')->paginate($perPage)->withQueryString();

        // Daftar wilayah unik untuk filter & rekap
        $wilayahList = Tenant::whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->distinct()
            ->orderBy('wilayah')
            ->pluck('wilayah');

        // Daftar sekolah untuk filter
        $tenantsList = Tenant::query()
            ->when($wilayah, fn ($q) => $q->where('wilayah', $wilayah))
            ->orderBy('nama_sekolah')
            ->get(['id', 'nama_sekolah', 'wilayah', 'npsn', 'subdomain']);

        // Rekap per-sekolah
        $rekapSekolah = Tenant::withCount([
            'users as total_akun',
            'users as guru_count' => fn ($q) => $q->where('peran', 'guru'),
            'users as siswa_count' => fn ($q) => $q->where('peran', 'siswa'),
            'users as admin_count' => fn ($q) => $q->where('peran', 'admin'),
            'users as tendik_count' => fn ($q) => $q->whereIn('peran', ['tendik', 'kepsek']),
        ])
            ->when($wilayah, fn ($q) => $q->where('wilayah', $wilayah))
            ->orderBy('nama_sekolah')
            ->get();

        // Rekap per-wilayah
        $rekapWilayah = Tenant::query()
            ->whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->select('wilayah', DB::raw('count(id) as total_sekolah'))
            ->groupBy('wilayah')
            ->orderBy('wilayah')
            ->get()
            ->map(function (Tenant $rw): object {
                $tenantIds = Tenant::where('wilayah', $rw->wilayah)->pluck('id');

                return (object) [
                    'wilayah' => (string) $rw->wilayah,
                    'total_sekolah' => (int) $rw->getAttribute('total_sekolah'),
                    'total_akun' => User::withTrashed()->whereNull('deleted_at')->whereIn('tenant_id', $tenantIds)->count(),
                    'total_siswa' => User::withTrashed()->whereNull('deleted_at')->whereIn('tenant_id', $tenantIds)->where('peran', 'siswa')->count(),
                    'total_guru' => User::withTrashed()->whereNull('deleted_at')->whereIn('tenant_id', $tenantIds)->where('peran', 'guru')->count(),
                    'total_admin' => User::withTrashed()->whereNull('deleted_at')->whereIn('tenant_id', $tenantIds)->where('peran', 'admin')->count(),
                ];
            });

        $totalUsersPlatform = User::withTrashed()->whereNull('deleted_at')->count();
        $totalUnassigned = User::withTrashed()->whereNull('deleted_at')->whereNull('tenant_id')->where('peran', '!=', 'super_admin')->count();

        return view('superadmin.users.index', compact(
            'users',
            'search',
            'peran',
            'wilayah',
            'tenantId',
            'tab',
            'perPageParam',
            'wilayahList',
            'tenantsList',
            'rekapSekolah',
            'rekapWilayah',
            'totalUsersPlatform',
            'totalUnassigned'
        ));
    }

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
