<?php

namespace Tests\Feature;

use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLanjutanSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_id_tidak_bisa_mass_assignment_pada_model_cbt(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40392001',
            'nama_sekolah' => 'SDN Uji A',
            'subdomain' => 'sdn-uji-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40392002',
            'nama_sekolah' => 'SDN Uji B',
            'subdomain' => 'sdn-uji-b',
            'aktif' => true,
        ]);

        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $userSiswaA = User::factory()->siswa()->create(['tenant_id' => $tenantA->id]);
        $siswaA = TenantContext::run($tenantA->id, fn () => Siswa::create([
            'guru_id' => $guruA->id,
            'nama_guru' => $guruA->nama_lengkap,
            'nis' => '99001',
            'nama_peserta_didik' => 'Siswa Uji A',
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]));

        TenantContext::run($tenantA->id, function () use ($tenantA, $tenantB, $guruA, $siswaA, $userSiswaA): void {
            // Upaya menyuntikkan tenant_id milik sekolah B melalui mass-assignment harus diabaikan
            $bank = CbtQuestionBank::create([
                'tenant_id' => $tenantB->id,
                'guru_id' => $guruA->id,
                'title' => 'Bank Aman',
                'subject' => 'Matematika',
            ]);
            $this->assertSame($tenantA->id, (int) $bank->tenant_id);

            $bank->update(['tenant_id' => $tenantB->id, 'title' => 'Bank Aman Diubah']);
            $this->assertSame($tenantA->id, (int) $bank->fresh()->tenant_id);

            $session = CbtTestSession::create([
                'tenant_id' => $tenantB->id,
                'guru_id' => $guruA->id,
                'bank_id' => $bank->id,
                'title' => 'Sesi Aman',
                'kelas' => '6A',
                'opens_at' => now()->subMinute(),
                'closes_at' => now()->addHour(),
                'duration_minutes' => 30,
                'status' => 'draft',
            ]);
            $this->assertSame($tenantA->id, (int) $session->tenant_id);

            $result = CbtResult::create([
                'tenant_id' => $tenantB->id,
                'session_id' => $session->id,
                'siswa_id' => $siswaA->id,
                'user_id' => $userSiswaA->id,
                'started_at' => now(),
                'deadline_at' => now()->addMinutes(30),
                'answers' => [],
                'correct_count' => 0,
                'score' => 0,
            ]);
            $this->assertSame($tenantA->id, (int) $result->tenant_id);
        });
    }

    public function test_tamu_pada_route_cbt_tryout_tka_diarahkan_ke_login_sebelum_cek_fitur_modul(): void
    {
        config(['simantap.cbt_enabled' => false]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40392003',
            'nama_sekolah' => 'SDN Uji Nonaktif',
            'subdomain' => 'sdn-uji-nonaktif',
            'aktif' => true,
            'meta' => ['features' => ['cbt' => false]],
        ]);

        TenantContext::run($tenant->id, function (): void {
            $routes = [
                route('admin.cbt.banks.index'),
                route('admin.tryout.statistics'),
                route('admin.tka.dashboard'),
                route('tryout.packages.index'),
                route('tryout.student.index'),
                route('tka.assessments.index'),
                route('tka.parent.index'),
            ];

            foreach ($routes as $url) {
                $this->get($url)->assertRedirect(route('login'));
            }
        });
    }
}
