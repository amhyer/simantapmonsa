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

        $hasTenants = Tenant::exists();
        $totalUsers = User::withTrashed()
            ->whereNull('deleted_at')
            ->when($hasTenants, fn ($q) => $q->whereNotNull('tenant_id'))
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

        // Hitung statistik lengkap per tenant untuk tabel ringkasan eksekutif (agregasi GROUP BY, bebas N+1)
        $topTenants = Tenant::orderByDesc('created_at')->take(10)->get();
        $topTenantIds = $topTenants->pluck('id')->all();

        $siswaCountsByTenant = $topTenantIds !== []
            ? Siswa::withoutGlobalScope(TenantScope::class)
                ->withTrashed()
                ->whereIn('tenant_id', $topTenantIds)
                ->selectRaw('tenant_id, COUNT(*) as total')
                ->groupBy('tenant_id')
                ->pluck('total', 'tenant_id')
            : collect();

        $userRoleCounts = [];
        if ($topTenantIds !== []) {
            $roleRows = User::withTrashed()
                ->whereNull('deleted_at')
                ->whereIn('tenant_id', $topTenantIds)
                ->selectRaw('tenant_id, peran, COUNT(*) as total')
                ->groupBy('tenant_id', 'peran')
                ->get();
            foreach ($roleRows as $row) {
                $userRoleCounts[(int) $row->getAttribute('tenant_id')][(string) $row->peran] = (int) $row->getAttribute('total');
            }
        }

        $leadersByTenantRole = [];
        if ($topTenantIds !== []) {
            $leaderRows = User::withTrashed()
                ->whereNull('deleted_at')
                ->whereIn('tenant_id', $topTenantIds)
                ->whereIn('peran', ['admin', 'kepsek'])
                ->orderBy('id')
                ->get();
            foreach ($leaderRows as $leader) {
                $tid = (int) $leader->getAttribute('tenant_id');
                $role = (string) $leader->peran;
                if (! isset($leadersByTenantRole[$tid][$role])) {
                    $leadersByTenantRole[$tid][$role] = $leader;
                }
            }
        }

        $rombelCountsByTenant = $topTenantIds !== []
            ? Rombel::withoutGlobalScope(TenantScope::class)
                ->whereIn('tenant_id', $topTenantIds)
                ->selectRaw('tenant_id, COUNT(*) as total')
                ->groupBy('tenant_id')
                ->pluck('total', 'tenant_id')
            : collect();

        $tenantsWithStats = $topTenants->map(function ($t) use ($siswaCountsByTenant, $userRoleCounts, $leadersByTenantRole, $rombelCountsByTenant) {
            $tid = (int) $t->id;
            $siswaCount = (int) ($siswaCountsByTenant[$tid] ?? 0);
            if ($siswaCount === 0) {
                $siswaCount = (int) ($userRoleCounts[$tid]['siswa'] ?? 0);
            }

            return [
                'tenant' => $t,
                'admin' => $leadersByTenantRole[$tid]['admin'] ?? null,
                'kepsek' => $leadersByTenantRole[$tid]['kepsek'] ?? null,
                'total_siswa' => $siswaCount,
                'total_guru' => (int) ($userRoleCounts[$tid]['guru'] ?? 0),
                'total_tendik' => (int) ($userRoleCounts[$tid]['tendik'] ?? 0),
                'total_rombel' => (int) ($rombelCountsByTenant[$tid] ?? 0),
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
