<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Aktivitas;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\AktivitasService;
use App\Support\InitialPassword;
use App\Support\SchemaTableCache;
use App\Support\SessionSecurity;
use App\Support\ThrottledFailureLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlatformSystemController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tenantFilter = $request->query('tenant_id');

        $pendingJobs = SchemaTableCache::has('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = SchemaTableCache::has('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $activeSessions = SchemaTableCache::has('sessions')
            ? DB::table('sessions')->where('last_activity', '>=', now()->subMinutes(30)->timestamp)->count()
            : 0;

        $dbSizeLabel = $this->resolveDatabaseSizeLabel();

        $healthItems = [
            ['label' => 'Versi PHP & Laravel', 'value' => 'PHP '.PHP_VERSION.' • Laravel '.app()->version(), 'ok' => true],
            ['label' => 'Environment & Debug', 'value' => strtoupper((string) config('app.env')).' • Debug '.(config('app.debug') ? 'ON' : 'OFF'), 'ok' => ! config('app.debug') || config('app.env') !== 'production'],
            ['label' => 'Database & Ukuran', 'value' => strtoupper(DB::getDriverName()).' ('.$dbSizeLabel.')', 'ok' => true],
            ['label' => 'Cache & Sesi Aktif (30 mnt)', 'value' => config('cache.default').' • '.$activeSessions.' sesi aktif', 'ok' => true],
            ['label' => 'Antrean Pekerjaan (Queue)', 'value' => config('queue.default')." ({$pendingJobs} antre)", 'ok' => $pendingJobs < 50],
            ['label' => 'Pekerjaan Gagal (Failed Jobs)', 'value' => $failedJobs.' gagal', 'ok' => $failedJobs === 0],
        ];

        $tenants = Tenant::query()->orderBy('nama_sekolah')->get(['id', 'nama_sekolah', 'npsn']);
        $tenantMap = $tenants->keyBy('id');

        $logsQuery = Aktivitas::withoutGlobalScope('schoolOwnership')->orderByDesc('created_at');
        if ($tenantFilter !== null && $tenantFilter !== '') {
            if ($tenantFilter === 'pusat') {
                $logsQuery->whereNull('tenant_id');
            } else {
                $logsQuery->where('tenant_id', (int) $tenantFilter);
            }
        }
        if ($search !== '') {
            $needle = '%'.mb_strtolower($search, 'UTF-8').'%';
            $logsQuery->where(fn ($q) => $q->whereRaw('LOWER(judul) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(deskripsi, \'\')) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(nama_guru, \'\')) LIKE ?', [$needle]));
        }

        $auditLogs = $logsQuery->paginate(20)->withQueryString();

        return view('superadmin.system.index', compact(
            'healthItems',
            'auditLogs',
            'tenants',
            'tenantMap',
            'search',
            'tenantFilter',
            'failedJobs'
        ));
    }

    public function resetUserPassword(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($user->id === auth()->id()) {
            $msg = 'Gunakan halaman Profil & Ubah Sandi untuk mengubah kata sandi akun Anda sendiri.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $plainPassword = InitialPassword::generate();
        $user->forceFill([
            'kata_sandi' => Hash::make($plainPassword),
            'force_password_change' => true,
            'remember_token' => Str::random(60),
        ])->save();

        SessionSecurity::invalidateUserSessions((int) $user->id);

        AktivitasService::auditPlatform(
            'Reset Sandi oleh Super Admin',
            "Super Admin mereset kata sandi akun '{$user->nama_lengkap}' ({$user->nama_pengguna}).",
            $user->tenant_id !== null ? (int) $user->tenant_id : null,
            'users',
            $user->id
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'password_baru' => $plainPassword,
                'message' => "Kata sandi akun {$user->nama_lengkap} ({$user->nama_pengguna}) berhasil direset.",
            ]);
        }

        return back()->with('success', "Kata sandi '{$user->nama_lengkap}' berhasil direset menjadi: {$plainPassword}");
    }

    public function resetUserMfa(User $user): RedirectResponse
    {
        $user->forceFill([
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'mfa_last_used_window' => null,
            'remember_token' => Str::random(60),
        ])->save();

        SessionSecurity::invalidateUserSessions((int) $user->id);

        AktivitasService::auditPlatform(
            'Reset MFA Darurat oleh Super Admin',
            "Super Admin mereset autentikasi 2 faktor (MFA) untuk '{$user->nama_lengkap}' ({$user->nama_pengguna}).",
            $user->tenant_id !== null ? (int) $user->tenant_id : null,
            'users',
            $user->id
        );

        return back()->with('success', "MFA untuk akun '{$user->nama_lengkap}' ({$user->nama_pengguna}) berhasil direset.");
    }

    public function toggleUserActive(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak dapat menonaktifkan akun Super Admin yang sedang Anda gunakan.');
        }

        $user->forceFill(['aktif' => ! $user->aktif])->save();
        if (! $user->aktif) {
            SessionSecurity::invalidateUserSessions((int) $user->id);
        }

        return back()->with('success', $user->aktif
            ? "Akun '{$user->nama_lengkap}' diaktifkan kembali."
            : "Akun '{$user->nama_lengkap}' dinonaktifkan dan sesinya dicabut.");
    }

    private function resolveDatabaseSizeLabel(): string
    {
        try {
            $driver = DB::getDriverName();
            if ($driver === 'pgsql') {
                $bytes = (int) DB::selectOne('select pg_database_size(current_database()) as size')->size;

                return round($bytes / 1048576, 1).' MB';
            }
            if ($driver === 'sqlite') {
                $p = config('database.connections.sqlite.database');
                if ($p && $p !== ':memory:' && is_file($p)) {
                    return round(filesize($p) / 1048576, 2).' MB';
                }

                return 'In-Memory';
            }
        } catch (\Throwable $e) {
            ThrottledFailureLogger::report(
                'Gagal memeriksa ukuran cache/penyimpanan pada halaman sistem platform.',
                'platform_system_check_fail:',
                'cache_size_check',
                $e,
            );
        }

        return 'Aktif';
    }
}
