<?php

namespace App\Console\Commands;

use App\Modules\Tenant\Models\Tenant;
use App\Services\Tenant\TenantIntegrityAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Audit integritas lintas-tenant (READ-ONLY — hanya SELECT, tanpa UPDATE/DELETE).
 *
 * Memeriksa apakah ada baris data sekolah yang relasi FK-nya menunjuk ke record
 * milik tenant_id yang berbeda (mis. akibat bug rekonsiliasi atau migrasi lama).
 */
class TenantAuditIntegrityCommand extends Command
{
    protected $signature = 'tenant:audit-integrity
                            {--tenant= : Batasi pemeriksaan ke ID atau subdomain tenant tertentu}
                            {--json : Keluarkan hasil sebagai JSON}';

    protected $description = 'Audit integritas relasi lintas-tenant (READ-ONLY, hanya SELECT)';

    public function handle(TenantIntegrityAuditService $auditService): int
    {
        $tenantFilterId = null;
        $tenantOption = $this->option('tenant');
        if ($tenantOption !== null && trim((string) $tenantOption) !== '') {
            $tenant = $this->resolveTenant(trim((string) $tenantOption));
            if (! $tenant) {
                $this->error("Tenant '{$tenantOption}' tidak ditemukan.");

                return self::FAILURE;
            }
            $tenantFilterId = (int) $tenant->id;
        }

        $tenants = Schema::hasTable('tenants')
            ? Tenant::query()
                ->when($tenantFilterId !== null, fn ($q) => $q->where('id', $tenantFilterId))
                ->orderBy('id')
                ->get(['id', 'nama_sekolah', 'subdomain'])
            : collect();

        $reportByTenant = [];
        $totalAnomalies = 0;

        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;
            $findings = $auditService->scanTenant($tenantId, true);
            $count = array_sum(array_column($findings, 'mismatch_count'));
            $totalAnomalies += $count;

            $reportByTenant[] = [
                'tenant_id' => $tenantId,
                'nama_sekolah' => $tenant->nama_sekolah,
                'subdomain' => $tenant->subdomain,
                'total_mismatches' => $count,
                'relations' => $findings,
            ];
        }

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'read_only' => true,
                'total_tenants_checked' => count($reportByTenant),
                'total_mismatches' => $totalAnomalies,
                'by_tenant' => $reportByTenant,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $totalAnomalies === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->info('Audit Integritas Lintas-Tenant (READ-ONLY)');
        foreach ($reportByTenant as $entry) {
            $this->line("- Tenant #{$entry['tenant_id']} ({$entry['nama_sekolah']}): {$entry['total_mismatches']} anomali");
            foreach ($entry['relations'] as $rel) {
                if ($rel['mismatch_count'] > 0) {
                    $ids = implode(', ', $rel['sample_child_ids']);
                    $this->warn("  [MISMATCH] {$rel['relation']}: {$rel['mismatch_count']} baris (contoh ID: {$ids})");
                }
            }
        }

        if ($totalAnomalies === 0) {
            $this->info('Tidak ditemukan tautan lintas-tenant.');

            return self::SUCCESS;
        }

        $this->error("Total ditemukan {$totalAnomalies} tautan lintas-tenant.");

        return self::FAILURE;
    }

    private function resolveTenant(string $identifier): ?Tenant
    {
        if (ctype_digit($identifier)) {
            return Tenant::query()->find((int) $identifier);
        }

        return Tenant::query()->where('subdomain', strtolower($identifier))->first();
    }
}
