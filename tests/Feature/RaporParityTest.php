<?php

namespace Tests\Feature;

use App\Models\CatatanWali;
use App\Models\JadwalPelajaran;
use App\Models\KegiatanKokurikuler;
use App\Models\NilaiErapot;
use App\Models\P5Projek;
use App\Models\P5TargetCapaian;
use App\Models\Semester;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Models\StatusNilai;
use App\Models\TemaKokurikuler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaporParityTest extends TestCase
{
    use RefreshDatabase;

    private function siapkanData(): array
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'P001',
            'nisn' => '0011223344',
            'nama_peserta_didik' => 'Dewi Parity',
            'kelas' => '4.A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        return [$admin, $guru, $siswa];
    }

    public function test_admin_dan_wali_kelas_dapat_mengisi_catatan_dan_sikap(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        $this->actingAs($admin)->get(route('admin.rapor.catatan-sikap'))
            ->assertOk()
            ->assertSee('Catatan Wali Kelas & Sikap Siswa');

        $this->actingAs($guru)->get(route('guru.walas.catatan-sikap'))
            ->assertOk()
            ->assertSee('Dewi Parity');

        $payload = [
            'kelas' => '4.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'catatan' => [
                $siswa->id => 'Menunjukkan kemajuan belajar yang konsisten.',
            ],
            'sikap' => [
                $siswa->id => [
                    'spiritual_predikat' => 'Sangat Baik',
                    'spiritual_deskripsi' => 'Rajin berdoa sebelum belajar.',
                    'sosial_predikat' => 'Baik',
                    'sosial_deskripsi' => 'Menghargai pendapat teman.',
                ],
            ],
        ];

        $this->actingAs($guru)->post(route('guru.walas.catatan-sikap.simpan'), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('catatan_wali', [
            'siswa_id' => $siswa->id,
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]);
        $this->assertDatabaseHas('sikap_siswa', [
            'siswa_id' => $siswa->id,
            'spiritual_predikat' => 'Sangat Baik',
            'sosial_predikat' => 'Baik',
        ]);

        $this->assertSame('Menunjukkan kemajuan belajar yang konsisten.', CatatanWali::first()->catatan);
        $this->assertSame('Rajin berdoa sebelum belajar.', SikapSiswa::first()->spiritual_deskripsi);

        // Admin juga dapat memperbarui catatan yang sama.
        $payload['catatan'][$siswa->id] = 'Diperbarui oleh admin.';
        $this->actingAs($admin)->post(route('admin.rapor.catatan-sikap.simpan'), $payload)
            ->assertRedirect();

        $this->assertSame('Diperbarui oleh admin.', CatatanWali::first()->catatan);
    }

    public function test_guru_mengirim_nilai_dan_admin_dapat_membuka_kembali(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'kelas' => '4.A',
            'mata_pelajaran' => 'Matematika',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_formatif' => 80,
            'nilai_sumatif' => 85,
            'nilai_sumatif_akhir' => 90,
            'nilai_akhir' => 86.5,
            'predikat' => 'B',
        ]);

        $this->actingAs($guru)->get(route('guru.status-nilai.index'))
            ->assertOk()
            ->assertSee('Matematika');

        $this->actingAs($guru)->post(route('guru.status-nilai.kirim'), [
            'kelas' => '4.A',
            'mapel' => 'Matematika',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ])->assertRedirect();

        $status = StatusNilai::first();
        $this->assertNotNull($status);
        $this->assertSame('terkirim', $status->status);
        $this->assertNotNull($status->terkirim_at);

        $this->actingAs($admin)->get(route('admin.penilaian.status-nilai'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Sudah terkirim');

        $this->actingAs($admin)->post(route('admin.penilaian.status-nilai.batal', $status))
            ->assertRedirect();

        $this->assertSame('draft', $status->fresh()->status);
        $this->assertNull($status->fresh()->terkirim_at);
    }

    public function test_kirim_nilai_ditolak_jika_masih_ada_siswa_tanpa_nilai(): void
    {
        [, $guru, $siswa] = $this->siapkanData();

        Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'P002',
            'nama_peserta_didik' => 'Siswa Belum Dinilai',
            'kelas' => '4.A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'kelas' => '4.A',
            'mata_pelajaran' => 'Matematika',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 80,
            'predikat' => 'B',
        ]);

        $this->actingAs($guru)->post(route('guru.status-nilai.kirim'), [
            'kelas' => '4.A',
            'mapel' => 'Matematika',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('status_nilai', 0);
    }

    public function test_admin_mengelola_target_projek_dan_nilai_p5_per_subelemen(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        $this->actingAs($admin)->get(route('admin.rapor.p5.target'))
            ->assertOk()
            ->assertSee('Target Capaian');

        $this->actingAs($admin)->post(route('admin.rapor.p5.target.store'), [
            'dimensi' => 'Mandiri',
            'elemen' => 'Regulasi diri',
            'sub_elemen' => 'Menetapkan tujuan belajar',
            'fase' => 'B',
            'capaian' => 'Menetapkan tujuan belajar sederhana dan memantau kemajuannya.',
        ])->assertRedirect();

        $target = P5TargetCapaian::firstOrFail();

        $this->actingAs($admin)->post(route('admin.rapor.p5.projek.store'), [
            'nomor' => 1,
            'nama' => 'Projek Gaya Hidup Berkelanjutan',
            'tema' => 'Gaya Hidup Berkelanjutan',
            'fase' => 'B',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-09-30',
            'kelas' => '4.A',
            'koordinator_id' => $guru->id,
            'target_capaian_ids' => [$target->id],
        ])->assertRedirect();

        $projek = P5Projek::firstOrFail();
        $this->assertDatabaseHas('p5_projek_capaian', [
            'projek_id' => $projek->id,
            'target_capaian_id' => $target->id,
        ]);

        $this->actingAs($admin)->get(route('admin.rapor.p5.projek.show', $projek))
            ->assertOk()
            ->assertSee('Dewi Parity')
            ->assertSee('Regulasi diri');

        $this->actingAs($admin)->post(route('admin.rapor.p5.projek.nilai', $projek), [
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai' => [
                $target->id => [
                    $siswa->id => [
                        'predikat' => 'SB',
                        'deskripsi' => 'Menetapkan tujuan dengan sangat mandiri.',
                    ],
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('p5_nilai_subelemen', [
            'projek_id' => $projek->id,
            'siswa_id' => $siswa->id,
            'target_capaian_id' => $target->id,
            'predikat' => 'SB',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->actingAs($admin)->get(route('admin.rapor.p5.projek.template', [
            'projek' => $projek,
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]))->assertOk();

        $csv = "nisn,dimensi,elemen,sub_elemen,predikat,deskripsi\n"
            ."0011223344,Mandiri,Regulasi diri,Menetapkan tujuan belajar,MB,Hasil import P5.\n";
        $this->actingAs($admin)->post(route('admin.rapor.p5.projek.import', $projek), [
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'file' => UploadedFile::fake()->createWithContent('nilai-p5.csv', $csv),
        ])->assertRedirect();

        $this->assertDatabaseHas('p5_nilai_subelemen', [
            'projek_id' => $projek->id,
            'siswa_id' => $siswa->id,
            'target_capaian_id' => $target->id,
            'predikat' => 'MB',
            'deskripsi' => 'Hasil import P5.',
        ]);
    }

    public function test_kegiatan_kokurikuler_menyimpan_dpl_dan_nilai_siswa(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        $tema = TemaKokurikuler::create([
            'nama' => 'Kearifan Lokal',
            'deskripsi' => 'Tema kokurikuler',
            'aktif' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.kokurikuler.kegiatan.store'), [
            'tema_id' => $tema->id,
            'nama' => 'Pasar Tradisional',
            'kelas' => '4.A',
            'koordinator' => $guru->nama_lengkap,
            'deskripsi' => 'Tujuan akhir: mengenal kearifan lokal. DPL: Mandiri dan Bergotong Royong.',
        ])->assertRedirect();

        $kegiatan = KegiatanKokurikuler::firstOrFail();
        $this->assertSame(
            'Tujuan akhir: mengenal kearifan lokal. DPL: Mandiri dan Bergotong Royong.',
            $kegiatan->deskripsi,
        );

        $this->actingAs($admin)->get(route('admin.kokurikuler.nilai', [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => '4.A',
        ]))->assertOk()->assertSee('Dewi Parity');

        $this->actingAs($admin)->post(route('admin.kokurikuler.nilai.simpan'), [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => '4.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai' => [
                $siswa->id => [
                    'predikat' => 'BSH',
                    'deskripsi' => 'Aktif berpartisipasi dalam kegiatan pasar tradisional.',
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('nilai_kokurikuler', [
            'kegiatan_id' => $kegiatan->id,
            'siswa_id' => $siswa->id,
            'predikat' => 'BSH',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->actingAs($admin)->get(route('admin.kokurikuler.nilai.template', [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => '4.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]))->assertOk();

        $csv = "nisn,predikat,deskripsi\n"
            ."0011223344,SB,Hasil import kokurikuler.\n";
        $this->actingAs($admin)->post(route('admin.kokurikuler.nilai.import'), [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => '4.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'file' => UploadedFile::fake()->createWithContent('nilai-kokurikuler.csv', $csv),
        ])->assertRedirect();

        $this->assertDatabaseHas('nilai_kokurikuler', [
            'kegiatan_id' => $kegiatan->id,
            'siswa_id' => $siswa->id,
            'predikat' => 'SB',
            'deskripsi' => 'Hasil import kokurikuler.',
        ]);
    }

    public function test_sub_pembelajaran_tersimpan_dengan_induk_yang_sama(): void
    {
        [$admin, $guru] = $this->siapkanData();

        $this->actingAs($admin)->post(route('admin.referensi.pembelajaran.store'), [
            'hari' => 'Senin',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4.A',
            'guru_id' => $guru->id,
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:30',
        ])->assertRedirect();

        $induk = JadwalPelajaran::firstOrFail();

        $this->actingAs($admin)->post(route('admin.referensi.pembelajaran.store'), [
            'hari' => 'Senin',
            'mata_pelajaran' => 'Matematika Lanjutan',
            'kelas' => '4.A',
            'guru_id' => $guru->id,
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:30',
            'parent_id' => $induk->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('jadwal_pelajaran', [
            'mata_pelajaran' => 'Matematika Lanjutan',
            'parent_id' => $induk->id,
        ]);

        $this->actingAs($admin)->get(route('admin.referensi.pembelajaran'))
            ->assertOk()
            ->assertSee('Sub dari Pembelajaran');
    }

    public function test_halaman_statistik_p3_dan_rekap_tp_cp_admin_dapat_dibuka(): void
    {
        [$admin] = $this->siapkanData();

        $this->actingAs($admin)->get(route('admin.penilaian.sikap'))
            ->assertOk()
            ->assertSee('Statistik P3');

        $this->actingAs($admin)->get(route('admin.pm.cp-lengkap'))
            ->assertOk()
            ->assertSee('Data CP Lengkap');

        $this->actingAs($admin)->get(route('admin.pm.tp-lengkap'))
            ->assertOk()
            ->assertSee('Data TP Lengkap');
    }

    public function test_kelulusan_skl_dan_buku_induk_massal_dapat_dipakai(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        $this->actingAs($admin)->get(route('admin.rapor.kelulusan', ['tahun_ajaran' => '2026/2027']))
            ->assertOk()
            ->assertSee('Kelulusan &amp; Surat Keterangan Lulus', false)
            ->assertSee('Dewi Parity');

        $this->actingAs($admin)->post(route('admin.rapor.kelulusan.simpan'), [
            'tahun_ajaran' => '2026/2027',
            'lulus' => [$siswa->id => '1'],
            'nomor_skl' => [$siswa->id => '421.2/001/SKL/2027'],
            'tanggal_skl' => [$siswa->id => '2027-06-10'],
            'catatan' => [$siswa->id => 'Lulus dengan predikat sangat baik.'],
        ])->assertRedirect();

        $this->assertDatabaseHas('kelulusan', [
            'siswa_id' => $siswa->id,
            'tahun_ajaran' => '2026/2027',
            'lulus' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.rapor.kelulusan.skl', [
            'siswa' => $siswa,
            'tahun_ajaran' => '2026/2027',
        ]))->assertOk()
            ->assertSee('SURAT KETERANGAN LULUS')
            ->assertSee('421.2/001/SKL/2027');

        $this->actingAs($admin)->get(route('admin.rapor.kelulusan.skl-kelas', [
            'tahun_ajaran' => '2026/2027',
            'kelas' => '4.A',
        ]))->assertOk()->assertSee('Dewi Parity');

        $this->actingAs($admin)->get(route('admin.cetak.buku-induk', ['kelas' => '4.A']))
            ->assertOk()
            ->assertSee('Buku Induk Massal');

        $this->actingAs($admin)->get(route('admin.cetak.buku-induk.kelas', [
            'kelas' => '4.A',
            'ukuran' => 'a4',
            'margin' => 'normal',
        ]))->assertOk()->assertSee('BUKU INDUK PESERTA DIDIK');
    }

    public function test_tema_tampilan_dan_riwayat_deskripsi_siswa(): void
    {
        [$admin, $guru, $siswa] = $this->siapkanData();

        $this->actingAs($admin)->put(route('account.profile.theme'), [
            'tema' => 'gelap',
            'warna_header' => '#112233',
            'warna_menu' => '#223344',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'tema' => 'gelap',
            'warna_header' => '#112233',
            'warna_menu' => '#223344',
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 88,
            'predikat' => 'B',
            'deskripsi_capaian' => 'Mampu menyelesaikan soal perkalian dengan tepat.',
        ]);

        $this->actingAs($admin)->get(route('admin.rapor.riwayat-deskripsi', ['kelas' => '4.A']))
            ->assertOk()
            ->assertSee('Riwayat Deskripsi Capaian')
            ->assertSee('Dewi Parity');

        $this->actingAs($admin)->get(route('admin.rapor.riwayat-deskripsi.show', $siswa))
            ->assertOk()
            ->assertSee('Mampu menyelesaikan soal perkalian dengan tepat.')
            ->assertSee('Matematika');
    }
}
