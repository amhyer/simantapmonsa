<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\Tka\AdaptiveSimulation;
use App\Models\Tka\AssessmentItem;
use App\Models\Tka\Dimension;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Tka\DayaSerap\TkaOfficialPredikat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TkaDayaSerapBenchmarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_predikat_4_kategori_resmi_dan_daya_serap_lintas_peran_sd_dan_smp(): void
    {
        // Verifikasi klasifikasi resmi Nilai >= 95 = Istimewa
        $this->assertSame('istimewa', TkaOfficialPredikat::classify(96.5)['key']);
        $this->assertSame('baik', TkaOfficialPredikat::classify(78.0)['key']);
        $this->assertSame('memadai', TkaOfficialPredikat::classify(58.0)['key']);
        $this->assertSame('kurang', TkaOfficialPredikat::classify(35.0)['key']);

        $sekolahSd = Tenant::create([
            'npsn' => '40307777',
            'nama_sekolah' => 'SDN Unggulan Daya Serap',
            'subdomain' => 'sdn-daya-serap',
            'paket' => 'pro',
            'aktif' => true,
        ]);
        $sekolahSmp = Tenant::create([
            'npsn' => '40308888',
            'nama_sekolah' => 'SMPN 1 Daya Serap Makassar',
            'subdomain' => 'smpn1-daya-serap',
            'paket' => 'pro',
            'aktif' => true,
        ]);

        $adminSd = User::factory()->admin()->create(['tenant_id' => $sekolahSd->id]);
        $kepsekSd = User::factory()->kepsek()->create(['tenant_id' => $sekolahSd->id]);
        $guruSd = User::factory()->guru()->create(['tenant_id' => $sekolahSd->id]);
        $adminSmp = User::factory()->admin()->create(['tenant_id' => $sekolahSmp->id]);

        TenantContext::run($sekolahSmp->id, function () use ($sekolahSmp, $adminSmp) {
            SekolahSettings::create([
                'tenant_id' => $sekolahSmp->id,
                'guru_id' => $adminSmp->id,
                'nama_sekolah' => $sekolahSmp->nama_sekolah,
                'npsn' => $sekolahSmp->npsn,
                'jenjang' => 'SMP',
            ]);
        });

        $siswaSd = TenantContext::run($sekolahSd->id, function () use ($sekolahSd, $guruSd) {
            $s = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $sekolahSd->id,
                'guru_id' => $guruSd->id,
                'nama_guru' => $guruSd->nama_lengkap,
                'nis' => 'SD601',
                'nama_peserta_didik' => 'Budi Juara Literasi',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            AdaptiveSimulation::create([
                'tenant_id' => $sekolahSd->id,
                'siswa_id' => $s->id,
                'paket_kode' => 'TKA-LIT-01',
                'paket_judul' => 'Simulasi TKA Literasi Bahasa Indonesia',
                'mode_simulasi' => 'adaptif',
                'tingkat_awal' => 'sedang',
                'tingkat_akhir' => 'sulit',
                'target_soal' => 10,
                'total_soal' => 10,
                'benar' => 10,
                'skor_akhir' => 96.0,
                'level_capaian' => 'Mahir',
                'durasi_detik' => 600,
                'status' => 'selesai',
                'submitted_at' => now(),
            ]);

            NilaiErapot::create([
                'tenant_id' => $sekolahSd->id,
                'siswa_id' => $s->id,
                'guru_id' => $guruSd->id,
                'mata_pelajaran' => 'Matematika',
                'kelas' => '6A',
                'semester' => 'Ganjil',
                'tahun_ajaran' => '2025/2026',
                'nilai_akhir' => 82.0,
            ]);

            return $s;
        });

        $siswaUser = User::factory()->siswa()->create([
            'tenant_id' => $sekolahSd->id,
            'nama_pengguna' => 'SD601',
        ]);
        $ortuUser = User::factory()->ortu()->create([
            'tenant_id' => $sekolahSd->id,
            'terhubung_dengan' => [$siswaSd->id],
        ]);

        // 1. Admin, Kepsek & Guru SD melihat Daya Serap 4 batang & benchmark asli Kota Makassar (60.89% B.Indo, 42.83% Matematika)
        $this->actingAs($adminSd)
            ->get(route('admin.tka.daya-serap.index'))
            ->assertOk()
            ->assertSee('Pemahaman Tekstual')
            ->assertSee('60,89%');

        $this->actingAs($adminSd)
            ->get(route('admin.tka.daya-serap.index', ['mapel' => 'matematika', 'tab' => 'statistik']))
            ->assertOk()
            ->assertSee('43,61')
            ->assertSee('Kategori Baik');

        $this->actingAs($kepsekSd)
            ->get(route('kepsek.tka-daya-serap.index', ['mapel' => 'matematika']))
            ->assertOk()
            ->assertSee('Geometri dan Pengukuran')
            ->assertSee('42,22%');

        $this->actingAs($guruSd)
            ->get(route('guru.tka.daya-serap.index'))
            ->assertOk()
            ->assertSee('Evaluasi dan Apresiasi');

        // Ekspor CSV berjalan mulus
        $this->actingAs($adminSd)
            ->get(route('admin.tka.daya-serap.export', ['mapel' => 'matematika']))
            ->assertOk();

        // 2. Admin SMP otomatis mendeteksi jenjang SMP (0 siswa terukur di SMP -> tidak bocor dari SD!)
        $this->actingAs($adminSmp)
            ->get(route('admin.tka.daya-serap.index'))
            ->assertOk()
            ->assertSee('63,50%')
            ->assertSee('Belum uji');

        // 3. Siswa & Orang Tua melihat 4 Kategori Resmi Kemendikdasmen (Istimewa >= 95 untuk B.Indo 96.0 & Baik untuk MTK 82.0)
        $this->actingAs($siswaUser)
            ->get(route('siswa.tka-simulasi.kognitif'))
            ->assertOk()
            ->assertSee('Profil Capaian Standar TKA Kemendikdasmen 2026')
            ->assertSee('Kategori Istimewa')
            ->assertSee('Kategori Baik');

        $this->actingAs($ortuUser)
            ->get(route('ortu.tka-riwayat.index'))
            ->assertOk()
            ->assertSee('Profil Capaian Standar TKA Kemendikdasmen 2026')
            ->assertSee('Kategori Istimewa');
    }

    public function test_distribusi_kerangka_60_indikator_tka_pusat_oleh_super_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolahSd = Tenant::create([
            'npsn' => '40309991',
            'nama_sekolah' => 'SDN Referensi TKA',
            'subdomain' => 'sdn-ref-tka',
            'aktif' => true,
        ]);
        $sekolahSmp = Tenant::create([
            'npsn' => '40309992',
            'nama_sekolah' => 'SMPN Referensi TKA',
            'subdomain' => 'smpn-ref-tka',
            'aktif' => true,
            'meta' => ['jenjang' => 'SMP'],
        ]);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.references.push-tka'), [
                'target_scope' => 'all',
                'jenjang_mode' => 'auto',
            ])
            ->assertRedirect();

        // SD mendapat 6 dimensi (3 B.Indo + 3 Matematika) & 60 indikator resmi
        $this->assertSame(6, Dimension::withoutGlobalScopes()->where('tenant_id', $sekolahSd->id)->count());
        $this->assertSame(60, AssessmentItem::withoutGlobalScopes()->where('tenant_id', $sekolahSd->id)->count());

        // SMP mendapat 7 dimensi (3 B.Indo + 4 Matematika Fase D) & 45 indikator resmi
        $this->assertSame(7, Dimension::withoutGlobalScopes()->where('tenant_id', $sekolahSmp->id)->count());
        $this->assertSame(45, AssessmentItem::withoutGlobalScopes()->where('tenant_id', $sekolahSmp->id)->count());
    }
}
