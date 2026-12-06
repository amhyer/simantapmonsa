<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CbtQuestionBank;
use App\Models\CbtTestSession;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SchoolSupportTicket;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index()
    {
        $totalTenants = Tenant::count();
        $activeTenants = Tenant::where('aktif', true)->count();
        $inactiveTenants = $totalTenants - $activeTenants;
        $expiredTenants = Tenant::whereNotNull('tgl_kedaluwarsa')
            ->where('tgl_kedaluwarsa', '<', now()->toDateString())
            ->count();
        $expiringSoonTenants = Tenant::whereNotNull('tgl_kedaluwarsa')
            ->where('tgl_kedaluwarsa', '>=', now()->toDateString())
            ->where('tgl_kedaluwarsa', '<=', now()->addDays(30)->toDateString())
            ->count();
        $pendingApprovalCount = Tenant::where('aktif', false)
            ->where('meta->approval_status', 'pending')
            ->count();
        $openTicketsCount = Schema::hasTable('school_support_tickets')
            ? SchoolSupportTicket::where('status', 'menunggu')->count()
            : 0;

        $totalUsers = User::withTrashed()
            ->whereNull('deleted_at')
            ->whereNotNull('tenant_id')
            ->count();
        $totalSiswa = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()->count();
        $totalKuotaSiswa = (int) Tenant::sum('kuota_siswa') ?: 500;
        $totalGuru = User::withTrashed()
            ->whereNull('deleted_at')
            ->whereIn('peran', ['guru', 'kepsek'])
            ->count();
        $totalTendik = User::withTrashed()
            ->whereNull('deleted_at')
            ->where('peran', 'tendik')
            ->count();
        $totalPtk = Ptk::withoutGlobalScope('schoolOwnership')->count();
        $totalRombel = Rombel::withoutGlobalScope(TenantScope::class)->count();

        // Statistik CBT & kesehatan isolasi data
        $totalCbtBanks = CbtQuestionBank::withoutGlobalScope(TenantScope::class)->count();
        $totalCbtSessions = CbtTestSession::withoutGlobalScope(TenantScope::class)->count();
        $unassignedUsersCount = User::withTrashed()
            ->whereNull('deleted_at')
            ->whereNull('tenant_id')
            ->where('peran', '!=', 'super_admin')
            ->count();
        $orphanPtkCount = Ptk::withoutGlobalScope('schoolOwnership')->whereNull('tenant_id')->count();
        $orphanSiswaCount = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()->whereNull('tenant_id')->count();

        // 5 Sekolah terbaru
        $recentTenants = Tenant::orderByDesc('created_at')->take(5)->get();

        // Hitung statistik lengkap per tenant untuk tabel ringkasan eksekutif
        $tenantsWithStats = Tenant::orderByDesc('created_at')
            ->take(10)
            ->get()
            ->map(function ($t) {
                $siswaCount = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()->where('tenant_id', $t->id)->count();
                if ($siswaCount === 0) {
                    $siswaCount = User::withTrashed()
                        ->whereNull('deleted_at')
                        ->where('tenant_id', $t->id)
                        ->where('peran', 'siswa')
                        ->count();
                }

                return [
                    'tenant' => $t,
                    'admin' => User::withTrashed()
                        ->whereNull('deleted_at')
                        ->where('tenant_id', $t->id)
                        ->where('peran', 'admin')
                        ->first(),
                    'kepsek' => User::withTrashed()
                        ->whereNull('deleted_at')
                        ->where('tenant_id', $t->id)
                        ->where('peran', 'kepsek')
                        ->first(),
                    'total_siswa' => $siswaCount,
                    'total_guru' => User::withTrashed()
                        ->whereNull('deleted_at')
                        ->where('tenant_id', $t->id)
                        ->where('peran', 'guru')
                        ->count(),
                    'total_tendik' => User::withTrashed()
                        ->whereNull('deleted_at')
                        ->where('tenant_id', $t->id)
                        ->where('peran', 'tendik')
                        ->count(),
                    'total_rombel' => Rombel::withoutGlobalScope(TenantScope::class)
                        ->where('tenant_id', $t->id)
                        ->count(),
                ];
            });

        // Aktivitas login terakhir lintas tenant
        $recentLogins = User::withTrashed()
            ->with('tenant')
            ->whereNull('deleted_at')
            ->whereNotNull('terakhir_masuk')
            ->orderByDesc('terakhir_masuk')
            ->take(6)
            ->get();

        return view('superadmin.dashboard', compact(
            'totalTenants',
            'activeTenants',
            'inactiveTenants',
            'expiredTenants',
            'expiringSoonTenants',
            'pendingApprovalCount',
            'openTicketsCount',
            'totalUsers',
            'totalSiswa',
            'totalKuotaSiswa',
            'totalGuru',
            'totalTendik',
            'totalPtk',
            'totalRombel',
            'totalCbtBanks',
            'totalCbtSessions',
            'unassignedUsersCount',
            'orphanPtkCount',
            'orphanSiswaCount',
            'recentTenants',
            'tenantsWithStats',
            'recentLogins'
        ));
    }
}
