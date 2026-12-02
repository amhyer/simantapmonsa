<?php

namespace Tests\Unit;

use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Rules\ExistsInTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class ExistsInTenantRuleTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_make_menolak_id_tenant_lain_saat_multi_tenant_aktif(): void
    {
        $this->setUpTwoTenants();
        TenantContext::set($this->tenantA['tenant']->id);

        $validOwn = Validator::make(
            ['siswa_id' => $this->tenantA['siswa']->id],
            ['siswa_id' => ['required', ExistsInTenant::make('siswa')]],
        );
        $this->assertTrue($validOwn->passes());

        $invalidCrossTenant = Validator::make(
            ['siswa_id' => $this->tenantB['siswa']->id],
            ['siswa_id' => ['required', ExistsInTenant::make('siswa')]],
        );
        $this->assertTrue($invalidCrossTenant->fails());
    }

    public function test_make_bekerja_seperti_exists_biasa_pada_mode_satu_sekolah(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $siswa = Siswa::create([
            'tenant_id' => null,
            'nis' => 'SINGLE001',
            'nama_peserta_didik' => 'Siswa Satu Sekolah',
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        $valid = Validator::make(
            ['siswa_id' => $siswa->id],
            ['siswa_id' => ['required', ExistsInTenant::make('siswa')]],
        );
        $this->assertTrue($valid->passes());

        $missing = Validator::make(
            ['siswa_id' => 999999],
            ['siswa_id' => ['required', ExistsInTenant::make('siswa')]],
        );
        $this->assertTrue($missing->fails());
    }

    public function test_via_relation_menolak_id_tenant_lain_dan_aman_di_mode_satu_sekolah(): void
    {
        $this->setUpTwoTenants();

        $category = Category::create([
            'uuid' => (string) Str::uuid(),
            'nama_kategori' => 'TKA Unit',
            'jenis' => 'akademik',
            'aktif' => true,
        ]);

        $createTree = function (array $fixture, string $suffix) use ($category): array {
            TenantContext::set($fixture['tenant']->id);
            $package = Package::create([
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $fixture['tenant']->id,
                'category_id' => $category->id,
                'kode_paket' => "PKT-UNIT-{$suffix}",
                'nama_paket' => "Paket Unit {$suffix}",
                'jenjang' => 'SD',
                'tahun_paket' => 2026,
                'jumlah_mapel' => 1,
                'durasi_total_menit' => 60,
                'passing_grade' => 70,
                'aktif' => true,
            ]);
            $subject = Subject::create([
                'uuid' => (string) Str::uuid(),
                'package_id' => $package->id,
                'mata_pelajaran_id' => $fixture['mapel']->id,
                'urutan' => 1,
                'bobot' => 100,
                'jumlah_soal' => 1,
                'durasi_menit' => 60,
                'passing_grade_mapel' => 70,
            ]);
            $question = TryoutQuestion::create([
                'uuid' => (string) Str::uuid(),
                'tryout_subject_id' => $subject->id,
                'urutan' => 1,
                'tipe_soal' => 'pilihan_ganda',
                'pertanyaan' => "Soal Unit {$suffix}",
                'poin' => 10,
                'aktif' => true,
            ]);

            return [$subject, $question];
        };

        [$subjectA, $questionA] = $createTree($this->tenantA, 'A');
        [$subjectB, $questionB] = $createTree($this->tenantB, 'B');

        // Multi-tenant aktif (konteks Tenant A)
        TenantContext::set($this->tenantA['tenant']->id);

        $rules = [
            'subject_id' => ['required', ExistsInTenant::viaRelation(Subject::class, 'package')],
            'question_id' => ['required', ExistsInTenant::viaRelation(TryoutQuestion::class, 'subject.package')],
        ];

        $this->assertTrue(Validator::make([
            'subject_id' => $subjectA->id,
            'question_id' => $questionA->id,
        ], $rules)->passes());

        $this->assertTrue(Validator::make([
            'subject_id' => $subjectB->id,
            'question_id' => $questionB->id,
        ], $rules)->fails());

        // Mode satu sekolah (tanpa TenantContext aktif): berperilaku seperti exists biasa
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $this->assertTrue(Validator::make([
            'subject_id' => $subjectB->id,
            'question_id' => $questionB->id,
        ], $rules)->passes());

        $this->assertTrue(Validator::make([
            'subject_id' => 999999,
            'question_id' => 999999,
        ], $rules)->fails());
    }
}
