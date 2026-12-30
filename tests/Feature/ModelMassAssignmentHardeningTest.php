<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\CbtResult;
use App\Models\DapodikConfig;
use App\Models\DapodikImportLog;
use App\Models\DapodikSyncLog;
use App\Models\Elearning\KelasDigital;
use App\Models\Elearning\KelasDigitalModul;
use App\Models\Elearning\KelasDigitalPengumpulan;
use App\Models\Elearning\KelasDigitalPertemuan;
use App\Models\Elearning\KelasDigitalTugas;
use App\Models\HasilKuis;
use App\Models\JadwalPelajaran;
use App\Models\Kehadiran;
use App\Models\Kuis;
use App\Models\Nilai;
use App\Models\PembelajaranMendalam\SupervisiPm;
use App\Models\PembelajaranMendalam\VisitasiPengawas;
use App\Models\PengajuanIzinPresensi;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\PresensiLokasi;
use App\Models\PresensiMesinSyncLog;
use App\Models\PresensiPegawai;
use App\Models\Rombel;
use App\Models\SchoolSupportTicket;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TenantInvoice;
use App\Models\Tka\AdaptiveSimulation;
use App\Models\Tka\AssessmentItem;
use App\Models\Tka\Dimension;
use App\Models\Tka\EarlyWarning;
use App\Models\Tka\Kesiapan\TindakLanjut;
use App\Models\Tka\Kesiapan\TindakLanjutRevisi;
use App\Models\Tka\LearningRecommendation;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\NilaiService;
use App\Services\PresensiMesinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModelMassAssignmentHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_kolom_sensitif_tidak_bisa_diisi_lewat_mass_assignment(): void
    {
        $nilai = new Nilai;
        $nilai->fill(['tenant_id' => 999, 'nilai' => 85]);
        $this->assertNull($nilai->tenant_id);
        $this->assertEquals(85, (float) $nilai->nilai);

        $semester = new Semester;
        $semester->fill([
            'tenant_id' => 999,
            'semester_id' => '20261',
            'dikunci_at' => now(),
            'dikunci_oleh' => 1,
            'alasan_buka_kunci' => 'bypass',
        ]);
        $this->assertNull($semester->tenant_id);
        $this->assertNull($semester->dikunci_at);
        $this->assertNull($semester->dikunci_oleh);
        $this->assertNull($semester->alasan_buka_kunci);

        $cbtResult = new CbtResult;
        $cbtResult->fill([
            'id' => 9999,
            'tenant_id' => 999,
            'score' => 100.0,
            'correct_count' => 50,
            'submitted_at' => now(),
        ]);
        $this->assertNull($cbtResult->id);
        $this->assertNull($cbtResult->tenant_id);
        $this->assertNull($cbtResult->score);
        $this->assertNull($cbtResult->correct_count);
        $this->assertNull($cbtResult->submitted_at);

        $config = new DapodikConfig;
        $config->fill([
            'id' => 'tenant-999',
            'tenant_id' => 999,
            'tenant_owned' => true,
            'allow_insecure_in_production' => true,
            'host' => '127.0.0.1',
        ]);
        $this->assertNull($config->id);
        $this->assertNull($config->tenant_id);
        $this->assertNull($config->tenant_owned);
        $this->assertNull($config->allow_insecure_in_production);
        $this->assertSame('127.0.0.1', $config->host);

        $importLog = new DapodikImportLog;
        $importLog->fill([
            'tenant_id' => 999,
            'tenant_owned' => true,
            'nama_sekolah' => 'SDN Uji',
        ]);
        $this->assertNull($importLog->tenant_id);
        $this->assertNull($importLog->tenant_owned);
        $this->assertSame('SDN Uji', $importLog->nama_sekolah);

        $syncLog = new DapodikSyncLog;
        $syncLog->fill([
            'tenant_id' => 999,
            'tenant_owned' => true,
            'tipe' => 'siswa',
        ]);
        $this->assertNull($syncLog->tenant_id);
        $this->assertNull($syncLog->tenant_owned);
        $this->assertSame('siswa', $syncLog->tipe);

        $apiKey = new ApiKey;
        $apiKey->fill([
            'name' => 'Bridge Uji',
            'key' => 'plaintext-injected',
            'key_hash' => hash('sha256', 'injected'),
        ]);
        $this->assertSame('Bridge Uji', $apiKey->name);
        $this->assertNull($apiKey->key);
        $this->assertNull($apiKey->key_hash);

        $invoice = new TenantInvoice;
        $invoice->fill([
            'judul' => 'Tagihan Uji',
            'tenant_id' => 999,
            'status' => 'paid',
            'verified_by' => 77,
            'created_by' => 88,
            'catatan_superadmin' => 'Lunas palsu',
        ]);
        $this->assertSame('Tagihan Uji', $invoice->judul);
        $this->assertNull($invoice->tenant_id);
        $this->assertNull($invoice->status);
        $this->assertNull($invoice->verified_by);
        $this->assertNull($invoice->created_by);
        $this->assertNull($invoice->catatan_superadmin);

        $ticket = new SchoolSupportTicket;
        $ticket->fill([
            'subjek' => 'Permohonan Uji',
            'tenant_id' => 999,
            'status' => 'selesai',
            'balasan_pusat' => 'Balasan palsu',
            'replied_by_id' => 55,
            'replied_at' => now(),
        ]);
        $this->assertSame('Permohonan Uji', $ticket->subjek);
        $this->assertNull($ticket->tenant_id);
        $this->assertNull($ticket->status);
        $this->assertNull($ticket->balasan_pusat);
        $this->assertNull($ticket->replied_by_id);
        $this->assertNull($ticket->replied_at);

        $presensiSyncLog = new PresensiMesinSyncLog;
        $presensiSyncLog->fill([
            'tenant_id' => 999,
            'tenant_owned' => true,
            'source' => 'presensi-bridge',
        ]);
        $this->assertNull($presensiSyncLog->tenant_id);
        $this->assertNull($presensiSyncLog->tenant_owned);
        $this->assertSame('presensi-bridge', $presensiSyncLog->source);

        $user = new User;
        $user->fill([
            'email_verified_at' => now(),
            'qr_previous_token_hash' => hash('sha256', 'qr-user-injected'),
            'nama_lengkap' => 'Uji',
        ]);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->qr_previous_token_hash);

        $siswa = new Siswa;
        $siswa->fill([
            'nama_peserta_didik' => 'Siswa Uji',
            'qr_previous_token_hash' => hash('sha256', 'qr-siswa-injected'),
        ]);
        $this->assertSame('Siswa Uji', $siswa->nama_peserta_didik);
        $this->assertNull($siswa->qr_previous_token_hash);

        $supervisi = new SupervisiPm;
        $supervisi->fill([
            'catatan_kepsek' => 'Catatan sah',
            'tenant_id' => 999,
            'kepsek_id' => 11,
            'status' => SupervisiPm::STATUS_DISETUJUI,
            'disetujui_at' => now(),
            'pengawas_id' => 22,
            'status_pengawas' => SupervisiPm::PENGAWAS_TERVERIFIKASI,
            'diverifikasi_pengawas_at' => now(),
        ]);
        $this->assertSame('Catatan sah', $supervisi->catatan_kepsek);
        $this->assertNull($supervisi->tenant_id);
        $this->assertNull($supervisi->kepsek_id);
        $this->assertNull($supervisi->status);
        $this->assertNull($supervisi->disetujui_at);
        $this->assertNull($supervisi->pengawas_id);
        $this->assertNull($supervisi->status_pengawas);
        $this->assertNull($supervisi->diverifikasi_pengawas_at);

        $pengumpulan = new KelasDigitalPengumpulan;
        $pengumpulan->fill([
            'jawaban_teks' => 'Jawaban sah siswa',
            'tenant_id' => 999,
            'status' => 'dinilai',
            'nilai' => 100,
            'catatan_guru' => 'Nilai palsu',
            'dinilai_oleh' => 33,
            'dinilai_pada' => now(),
            'nilai_id' => 444,
        ]);
        $this->assertSame('Jawaban sah siswa', $pengumpulan->jawaban_teks);
        $this->assertNull($pengumpulan->tenant_id);
        $this->assertNull($pengumpulan->status);
        $this->assertNull($pengumpulan->nilai);
        $this->assertNull($pengumpulan->catatan_guru);
        $this->assertNull($pengumpulan->dinilai_oleh);
        $this->assertNull($pengumpulan->dinilai_pada);
        $this->assertNull($pengumpulan->nilai_id);

        $warning = new EarlyWarning;
        $warning->fill([
            'tingkat_peringatan' => 'tinggi',
            'alasan_peringatan' => 'Skor di bawah threshold',
            'status' => 'selesai',
            'ditangani_oleh' => 44,
            'tanggal_selesai' => now(),
        ]);
        $this->assertSame('tinggi', $warning->tingkat_peringatan);
        $this->assertSame('Skor di bawah threshold', $warning->alasan_peringatan);
        $this->assertNull($warning->status);
        $this->assertNull($warning->ditangani_oleh);
        $this->assertNull($warning->tanggal_selesai);

        $presensi = new PresensiPegawai;
        $presensi->fill([
            'user_id' => 12,
            'tanggal' => '2026-10-20',
            'status' => 'hadir',
            'metode' => 'gps',
            'tenant_id' => 999,
            'diperbarui_oleh' => 77,
            'alasan_koreksi' => 'Koreksi palsu lewat mass assignment',
        ]);
        $this->assertSame(12, $presensi->user_id);
        $this->assertSame('hadir', $presensi->status);
        $this->assertSame('gps', $presensi->metode);
        $this->assertNull($presensi->tenant_id);
        $this->assertNull($presensi->diperbarui_oleh);
        $this->assertNull($presensi->alasan_koreksi);

        $hasilKuis = new HasilKuis;
        $hasilKuis->fill([
            'judul_kuis' => 'Kuis Matematika',
            'durasi' => 120,
            'catatan_siswa' => 'Catatan sah siswa',
            'tenant_id' => 999,
            'guru_id' => 11,
            'kuis_id' => 22,
            'siswa_id' => 33,
            'benar' => 10,
            'total' => 10,
            'skor' => 100,
            'tuntas' => true,
            'diisi_oleh' => 'admin',
        ]);
        $this->assertSame('Kuis Matematika', $hasilKuis->judul_kuis);
        $this->assertSame(120, $hasilKuis->durasi);
        $this->assertSame('Catatan sah siswa', $hasilKuis->catatan_siswa);
        $this->assertNull($hasilKuis->tenant_id);
        $this->assertNull($hasilKuis->guru_id);
        $this->assertNull($hasilKuis->kuis_id);
        $this->assertNull($hasilKuis->siswa_id);
        $this->assertNull($hasilKuis->benar);
        $this->assertNull($hasilKuis->total);
        $this->assertNull($hasilKuis->skor);
        $this->assertNull($hasilKuis->tuntas);
        $this->assertNull($hasilKuis->diisi_oleh);

        $receipt = new PlatformNotificationReceipt;
        $receipt->fill([
            'tanggapan_sekolah' => 'Tanggapan sah sekolah',
            'notification_id' => 55,
            'tenant_id' => 999,
            'read_by_user_id' => 66,
            'read_at' => '2020-01-01 00:00:00',
            'acknowledged_at' => '2020-01-01 00:00:00',
            'replied_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('Tanggapan sah sekolah', $receipt->tanggapan_sekolah);
        $this->assertNull($receipt->notification_id);
        $this->assertNull($receipt->tenant_id);
        $this->assertNull($receipt->read_by_user_id);
        $this->assertNull($receipt->read_at);
        $this->assertNull($receipt->acknowledged_at);
        $this->assertNull($receipt->replied_at);

        $visitasi = new VisitasiPengawas;
        $visitasi->fill([
            'tahun_ajaran' => '2026/2027',
            'semester' => 1,
            'temuan' => 'Temuan observasi sah',
            'tenant_id' => 999,
            'pengawas_id' => 77,
            'guru_id' => 88,
        ]);
        $this->assertSame('2026/2027', $visitasi->tahun_ajaran);
        $this->assertSame(1, $visitasi->semester);
        $this->assertSame('Temuan observasi sah', $visitasi->temuan);
        $this->assertNull($visitasi->tenant_id);
        $this->assertNull($visitasi->pengawas_id);
        $this->assertNull($visitasi->guru_id);

        $tindakLanjut = new TindakLanjut;
        $tindakLanjut->fill([
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Genap',
            'indikator_kode' => 'matematika',
            'rekomendasi' => 'Latihan terarah pecahan',
            'catatan_guru' => 'Catatan sah guru',
            'tenant_id' => 999,
            'siswa_id' => 55,
            'status' => 'selesai',
            'disunting_guru' => true,
            'dibuat_oleh' => 66,
            'diubah_oleh' => 77,
        ]);
        $this->assertSame('2026/2027', $tindakLanjut->tahun_ajaran);
        $this->assertSame('Genap', $tindakLanjut->semester);
        $this->assertSame('matematika', $tindakLanjut->indikator_kode);
        $this->assertSame('Latihan terarah pecahan', $tindakLanjut->rekomendasi);
        $this->assertSame('Catatan sah guru', $tindakLanjut->catatan_guru);
        $this->assertNull($tindakLanjut->tenant_id);
        $this->assertNull($tindakLanjut->siswa_id);
        $this->assertNull($tindakLanjut->status);
        $this->assertNull($tindakLanjut->disunting_guru);
        $this->assertNull($tindakLanjut->dibuat_oleh);
        $this->assertNull($tindakLanjut->diubah_oleh);

        $rekomendasi = new LearningRecommendation;
        $rekomendasi->fill([
            'semester_id' => 3,
            'catatan_guru' => 'Catatan pendampingan sah',
            'tenant_id' => 999,
            'siswa_id' => 44,
            'dibuat_oleh' => 55,
            'status_tindak_lanjut' => 'tuntas',
            'zona_kemampuan' => 'di_atas_rata_rata',
            'skor_kognitif' => 99.5,
            'rata_rata_pembanding' => 99.5,
        ]);
        $this->assertSame(3, $rekomendasi->semester_id);
        $this->assertSame('Catatan pendampingan sah', $rekomendasi->catatan_guru);
        $this->assertNull($rekomendasi->tenant_id);
        $this->assertNull($rekomendasi->siswa_id);
        $this->assertNull($rekomendasi->dibuat_oleh);
        $this->assertNull($rekomendasi->status_tindak_lanjut);
        $this->assertNull($rekomendasi->zona_kemampuan);
        $this->assertNull($rekomendasi->skor_kognitif);
        $this->assertNull($rekomendasi->rata_rata_pembanding);

        $revisi = new TindakLanjutRevisi;
        $revisi->fill([
            'catatan' => 'Catatan revisi sah',
            'alasan' => 'Alasan revisi sah',
            'tenant_id' => 999,
            'tindak_lanjut_id' => 88,
            'user_id' => 77,
            'status_sebelum' => 'selesai',
            'status_sesudah' => 'ditolak',
            'rekomendasi_sebelum' => 'Snapshot sebelum palsu',
            'rekomendasi_sesudah' => 'Snapshot sesudah palsu',
        ]);
        $this->assertSame('Catatan revisi sah', $revisi->catatan);
        $this->assertSame('Alasan revisi sah', $revisi->alasan);
        $this->assertNull($revisi->tenant_id);
        $this->assertNull($revisi->tindak_lanjut_id);
        $this->assertNull($revisi->user_id);
        $this->assertNull($revisi->status_sebelum);
        $this->assertNull($revisi->status_sesudah);
        $this->assertNull($revisi->rekomendasi_sebelum);
        $this->assertNull($revisi->rekomendasi_sesudah);

        $kehadiran = new Kehadiran;
        $kehadiran->fill([
            'status' => 'H',
            'metode' => 'manual',
            'keterangan' => 'Hadir tepat waktu',
            'tenant_id' => 999,
            'dicatat_oleh' => 77,
        ]);
        $this->assertSame('H', $kehadiran->status);
        $this->assertSame('manual', $kehadiran->metode);
        $this->assertSame('Hadir tepat waktu', $kehadiran->keterangan);
        $this->assertNull($kehadiran->tenant_id);
        $this->assertNull($kehadiran->dicatat_oleh);
    }

    public function test_http_store_nilai_mengabaikan_tenant_id_palsu_dan_tetap_memakai_tenant_aktif(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tenant A',
            'npsn' => '40320001',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tenant B',
            'npsn' => '40320002',
            'aktif' => true,
        ]);

        $guruA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Guru A',
            'nama_pengguna' => 'guru_ma_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $siswaA = TenantContext::run($tenantA->id, function () use ($guruA): Siswa {
            Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            return Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nis' => 'MA-001',
                'nama_peserta_didik' => 'Siswa A',
                'kelas' => '5A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
        });

        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.nilai.store'), [
                'siswa_id' => $siswaA->id,
                'tanggal' => '2026-08-15',
                'jenis' => 'Tugas',
                'judul_penilaian' => 'Uji Mass Assignment',
                'mata_pelajaran' => 'Matematika',
                'nilai' => 88,
                'tenant_id' => $tenantB->id,
            ])
            ->assertRedirect();

        $nilai = Nilai::withoutGlobalScopes()->where('judul_penilaian', 'Uji Mass Assignment')->first();
        $this->assertNotNull($nilai);
        $this->assertSame($tenantA->id, (int) $nilai->tenant_id);
    }

    public function test_http_update_profil_tidak_bisa_eskalasi_peran_atau_tenant_id(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Profil A',
            'npsn' => '40320003',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Profil B',
            'npsn' => '40320004',
            'aktif' => true,
        ]);

        $guru = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Guru Profil',
            'nama_pengguna' => 'guru_profil_ma',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $this->actingAs($guru)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->put(route('account.profile.update'), [
                'nama_lengkap' => 'Guru Profil Baru',
                'peran' => 'super_admin',
                'tenant_id' => $tenantB->id,
                'email_verified_at' => now()->toDateTimeString(),
            ]);

        $guru->refresh();
        $this->assertSame('guru', $guru->peran);
        $this->assertSame($tenantA->id, (int) $guru->tenant_id);
        $this->assertNull($guru->email_verified_at);
    }

    public function test_dapodik_dan_api_key_tetap_bekerja_setelah_hardening_fillable(): void
    {
        $singleton1 = DapodikConfig::getInstance();
        $singleton2 = DapodikConfig::getInstance();
        $this->assertSame('singleton', $singleton1->id);
        $this->assertSame($singleton1->id, $singleton2->id);
        $this->assertSame(1, DapodikConfig::withoutGlobalScopes()->whereKey('singleton')->count());

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Dapodik Hardening A',
            'npsn' => '40320011',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Dapodik Hardening B',
            'npsn' => '40320012',
            'aktif' => true,
        ]);

        $adminA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Admin Dapodik A',
            'nama_pengguna' => 'admin_dapo_ma_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        TenantContext::run($tenantA->id, function () use ($tenantA, $tenantB, $adminA): void {
            $cfg1 = DapodikConfig::getInstance();
            $cfg2 = DapodikConfig::getInstance();
            $this->assertSame('tenant-'.$tenantA->id, $cfg1->id);
            $this->assertSame($cfg1->id, $cfg2->id);
            $this->assertSame($tenantA->id, (int) $cfg1->tenant_id);

            $importLog = DapodikImportLog::create([
                'tenant_id' => $tenantB->id,
                'tenant_owned' => false,
                'user_id' => $adminA->id,
                'nama_sekolah' => 'Log Import A',
                'total_siswa' => 10,
                'berhasil' => 10,
                'gagal' => 0,
            ]);
            $this->assertSame($tenantA->id, (int) $importLog->tenant_id);
            $this->assertTrue((bool) $importLog->tenant_owned);

            $syncLog = DapodikSyncLog::create([
                'tenant_id' => $tenantB->id,
                'tenant_owned' => false,
                'user_id' => $adminA->id,
                'tipe' => 'siswa',
                'nama_sekolah' => 'Log Sync A',
            ]);
            $this->assertSame($tenantA->id, (int) $syncLog->tenant_id);
            $this->assertTrue((bool) $syncLog->tenant_owned);

            $generated = ApiKey::generate($adminA->id, 'Bridge A');
            /** @var ApiKey $apiKey */
            $apiKey = $generated['model'];
            $plaintext = $generated['plaintext_key'];

            $this->assertNull($apiKey->key);
            $this->assertSame(hash('sha256', $plaintext), $apiKey->key_hash);
            $this->assertTrue($apiKey->verifyKey($plaintext));
            $this->assertFalse($apiKey->verifyKey('salah-kunci'));
        });
    }

    public function test_http_billing_mengabaikan_injeksi_kolom_sensitif_dan_alur_superadmin_tetap_bekerja(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Billing MA A',
            'npsn' => '40320021',
            'subdomain' => 'billing-ma-a',
            'paket' => 'standar',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Billing MA B',
            'npsn' => '40320022',
            'subdomain' => 'billing-ma-b',
            'paket' => 'standar',
            'aktif' => true,
        ]);
        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);

        // 1. Admin sekolah meminta invoice sambil mencoba menyuntikkan kolom sensitif
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tagihan.request'), [
                'paket' => 'pro',
                'durasi_bulan' => 6,
                'catatan_sekolah' => 'Pengajuan SPJ BOS',
                'tenant_id' => $tenantB->id,
                'status' => 'paid',
                'verified_by' => $adminA->id,
                'created_by' => $superAdmin->id,
                'catatan_superadmin' => 'Bypass lunas',
            ])
            ->assertRedirect();

        $invoice = TenantInvoice::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($tenantA->id, (int) $invoice->tenant_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertNull($invoice->verified_by);
        $this->assertSame($adminA->id, (int) $invoice->created_by);
        $this->assertNull($invoice->catatan_superadmin);

        // 2. Admin sekolah unggah bukti bayar sambil mencoba menyuntikkan status=paid & verified_by
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tagihan.upload-proof', $invoice->uuid), [
                'metode_bayar' => 'Transfer BOS',
                'pengirim_nama' => 'Bendahara A',
                'bukti_bayar' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
                'tenant_id' => $tenantB->id,
                'status' => 'paid',
                'verified_by' => $adminA->id,
                'catatan_superadmin' => 'Hack verifikasi',
            ])
            ->assertRedirect();

        $invoice->refresh();
        $this->assertSame($tenantA->id, (int) $invoice->tenant_id);
        $this->assertSame('waiting_verification', $invoice->status);
        $this->assertNull($invoice->verified_by);
        $this->assertNull($invoice->catatan_superadmin);

        // 3. SuperAdmin reject -> unpaid, lalu cancel -> cancelled
        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.verify', $invoice->uuid), [
                'keputusan' => 'reject',
                'catatan_superadmin' => 'Nominal belum jelas',
            ])
            ->assertRedirect();

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('Nominal belum jelas', $invoice->catatan_superadmin);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.verify', $invoice->uuid), [
                'keputusan' => 'cancel',
                'catatan_superadmin' => 'Diganti invoice baru',
            ])
            ->assertRedirect();

        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status);
        $this->assertSame('Diganti invoice baru', $invoice->catatan_superadmin);

        // 4. SuperAdmin menerbitkan invoice baru & menyetujui lunas
        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.store'), [
                'tenant_id' => $tenantA->id,
                'judul' => 'Invoice Resmi Pusat',
                'paket' => 'enterprise',
                'durasi_bulan' => 12,
                'nominal' => 7200000,
                'catatan_superadmin' => 'Catatan awal pusat',
            ])
            ->assertRedirect();

        $invoicePusat = TenantInvoice::withoutGlobalScopes()->where('judul', 'Invoice Resmi Pusat')->firstOrFail();
        $this->assertSame($tenantA->id, (int) $invoicePusat->tenant_id);
        $this->assertSame('unpaid', $invoicePusat->status);
        $this->assertSame($superAdmin->id, (int) $invoicePusat->created_by);
        $this->assertSame('Catatan awal pusat', $invoicePusat->catatan_superadmin);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.verify', $invoicePusat->uuid), [
                'keputusan' => 'approve',
                'catatan_superadmin' => 'Terverifikasi lunas',
            ])
            ->assertRedirect();

        $invoicePusat->refresh();
        $this->assertSame('paid', $invoicePusat->status);
        $this->assertSame($superAdmin->id, (int) $invoicePusat->verified_by);
        $this->assertSame('Terverifikasi lunas', $invoicePusat->catatan_superadmin);
    }

    public function test_tiket_bantuan_log_presensi_dan_qr_tetap_bekerja_setelah_hardening_fillable(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tiket MA A',
            'npsn' => '40320031',
            'subdomain' => 'tiket-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tiket MA B',
            'npsn' => '40320032',
            'subdomain' => 'tiket-ma-b',
            'aktif' => true,
        ]);
        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);

        // 1. Admin A mengajukan tiket sambil mencoba menyuntikkan kolom sensitif
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.pemberitahuan.ticket.store'), [
                'kategori' => 'kuota',
                'subjek' => 'Minta Tambah Kuota',
                'pesan' => 'Jumlah siswa bertambah di semester baru.',
                'tenant_id' => $tenantB->id,
                'status' => 'selesai',
                'balasan_pusat' => 'Disetujui sepihak',
                'replied_by_id' => $adminA->id,
                'replied_at' => now()->toDateTimeString(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $ticket = SchoolSupportTicket::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($tenantA->id, (int) $ticket->tenant_id);
        $this->assertSame('menunggu', $ticket->status);
        $this->assertNull($ticket->balasan_pusat);
        $this->assertNull($ticket->replied_by_id);
        $this->assertNull($ticket->replied_at);

        // 2. SuperAdmin membalas tiket secara resmi
        $this->actingAs($superAdmin)
            ->post(route('superadmin.notifications.reply-ticket', $ticket->uuid), [
                'status' => 'selesai',
                'balasan_pusat' => 'Kuota sekolah Anda telah ditambahkan.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('selesai', $ticket->status);
        $this->assertSame('Kuota sekolah Anda telah ditambahkan.', $ticket->balasan_pusat);
        $this->assertSame($superAdmin->id, (int) $ticket->replied_by_id);
        $this->assertNotNull($ticket->replied_at);

        // 3. PresensiMesinSyncLog tetap mengisi tenant dari TenantContext & mengabaikan injeksi
        TenantContext::run($tenantA->id, function () use ($tenantA, $tenantB, $adminA): void {
            $log = PresensiMesinSyncLog::create([
                'tenant_id' => $tenantB->id,
                'user_id' => $adminA->id,
                'source' => 'presensi-bridge',
                'status' => 'berhasil',
                'jumlah_scan' => 5,
            ]);
            $this->assertSame($tenantA->id, (int) $log->tenant_id);
            $this->assertTrue((bool) $log->tenant_owned);

            // 4. Kredensial qr_previous_token_hash tetap dapat diperbarui via forceFill()
            $guru = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guru->id,
                'nis' => 'QR-MA-001',
                'nama_peserta_didik' => 'Siswa QR MA',
                'kelas' => '4A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            $hashUser = hash('sha256', 'prev-qr-user');
            $hashSiswa = hash('sha256', 'prev-qr-siswa');
            $guru->forceFill(['qr_previous_token_hash' => $hashUser])->save();
            $siswa->forceFill(['qr_previous_token_hash' => $hashSiswa])->save();

            $this->assertSame($hashUser, $guru->fresh()->qr_previous_token_hash);
            $this->assertSame($hashSiswa, $siswa->fresh()->qr_previous_token_hash);
        });
    }

    public function test_http_supervisi_pm_memisahkan_kewenangan_kepsek_pengawas_dan_mengabaikan_injeksi(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Supervisi MA A',
            'npsn' => '40320041',
            'subdomain' => 'supervisi-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Supervisi MA B',
            'npsn' => '40320042',
            'subdomain' => 'supervisi-ma-b',
            'aktif' => true,
        ]);

        $kepsekA = User::factory()->kepsek()->create(['tenant_id' => $tenantA->id]);
        $pengawasA = User::factory()->pengawas()->create(['tenant_id' => $tenantA->id]);
        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);

        // 1. Kepsek A menyetujui supervisi sambil mencoba menyuntikkan atribut Pengawas & tenant lain
        $this->actingAs($kepsekA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('kepsek.supervisi-pm.keputusan', $guruA->uuid), [
                'tahun_ajaran' => '2026/2027',
                'semester' => 1,
                'status' => SupervisiPm::STATUS_DISETUJUI,
                'catatan_kepsek' => 'Disetujui Kepsek A',
                'tenant_id' => $tenantB->id,
                'pengawas_id' => $pengawasA->id,
                'status_pengawas' => SupervisiPm::PENGAWAS_TERVERIFIKASI,
                'diverifikasi_pengawas_at' => now()->toDateTimeString(),
            ])
            ->assertRedirect();

        $sup1 = SupervisiPm::withoutGlobalScopes()
            ->where('guru_id', $guruA->id)
            ->where('semester', 1)
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $sup1->tenant_id);
        $this->assertSame($kepsekA->id, (int) $sup1->kepsek_id);
        $this->assertSame(SupervisiPm::STATUS_DISETUJUI, $sup1->status);
        $this->assertNotNull($sup1->disetujui_at);
        $this->assertNull($sup1->pengawas_id);
        $this->assertSame(SupervisiPm::PENGAWAS_MENUNGGU, $sup1->status_pengawas);
        $this->assertNull($sup1->diverifikasi_pengawas_at);

        // 2. Pengawas A memverifikasi sambil mencoba menyuntikkan atribut Kepsek & tenant lain
        $disetujuiAtSebelumnya = $sup1->disetujui_at->toDateTimeString();
        $this->actingAs($pengawasA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('pengawas.supervisi.verifikasi', $guruA->uuid), [
                'tahun_ajaran' => '2026/2027',
                'semester' => 1,
                'status_pengawas' => SupervisiPm::PENGAWAS_TERVERIFIKASI,
                'catatan_pengawas' => 'Terverifikasi Pengawas A',
                'rekomendasi_rtl' => 'Pertahankan kualitas.',
                'tenant_id' => $tenantB->id,
                'kepsek_id' => $pengawasA->id,
                'status' => SupervisiPm::STATUS_REVISI,
                'disetujui_at' => null,
            ])
            ->assertRedirect();

        $sup1->refresh();
        $this->assertSame($tenantA->id, (int) $sup1->tenant_id);
        $this->assertSame($kepsekA->id, (int) $sup1->kepsek_id);
        $this->assertSame(SupervisiPm::STATUS_DISETUJUI, $sup1->status);
        $this->assertSame($disetujuiAtSebelumnya, $sup1->disetujui_at?->toDateTimeString());
        $this->assertSame($pengawasA->id, (int) $sup1->pengawas_id);
        $this->assertSame(SupervisiPm::PENGAWAS_TERVERIFIKASI, $sup1->status_pengawas);
        $this->assertNotNull($sup1->diverifikasi_pengawas_at);

        // 3. Pengawas A membuat baris supervisi baru (semester 2) yang belum dinilai Kepsek
        $this->actingAs($pengawasA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('pengawas.supervisi.verifikasi', $guruA->uuid), [
                'tahun_ajaran' => '2026/2027',
                'semester' => 2,
                'status_pengawas' => SupervisiPm::PENGAWAS_PEMBINAAN,
                'catatan_pengawas' => 'Perlu pendampingan awal',
                'tenant_id' => $tenantB->id,
                'status' => SupervisiPm::STATUS_DISETUJUI,
            ])
            ->assertRedirect();

        $sup2 = SupervisiPm::withoutGlobalScopes()
            ->where('guru_id', $guruA->id)
            ->where('semester', 2)
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $sup2->tenant_id);
        $this->assertSame(SupervisiPm::STATUS_MENUNGGU, $sup2->status);
        $this->assertNull($sup2->kepsek_id);
        $this->assertNull($sup2->disetujui_at);
        $this->assertSame($pengawasA->id, (int) $sup2->pengawas_id);
        $this->assertSame(SupervisiPm::PENGAWAS_PEMBINAAN, $sup2->status_pengawas);
        $this->assertNotNull($sup2->diverifikasi_pengawas_at);
    }

    public function test_http_kelas_digital_pengumpulan_memisahkan_kewenangan_siswa_guru_dan_mengabaikan_injeksi(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Kelas Digital MA A',
            'npsn' => '40320051',
            'subdomain' => 'kelas-digital-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Kelas Digital MA B',
            'npsn' => '40320052',
            'subdomain' => 'kelas-digital-ma-b',
            'aktif' => true,
        ]);

        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);

        [$semesterA, $rombelA, $siswaA, $kelasA, $tugasA] = TenantContext::run($tenantA->id, function () use ($guruA): array {
            $semester = Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);
            $rombel = Rombel::create([
                'dapodik_id' => (string) Str::uuid(),
                'semester_id' => $semester->id,
                'nama_rombel' => 'Kelas 5A',
                'tingkat' => 5,
                'guru_id' => $guruA->id,
            ]);
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nama_guru' => $guruA->nama_lengkap,
                'rombel_id' => $rombel->id,
                'nis' => 'KD-MA-001',
                'nisn' => '0050010011',
                'nama_peserta_didik' => 'Siswa Kelas Digital A',
                'kelas' => 'Kelas 5A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
            $kelas = KelasDigital::create([
                'guru_id' => $guruA->id,
                'rombel_id' => $rombel->id,
                'semester_id' => $semester->id,
                'nama_kelas' => 'Matematika 5A',
                'mata_pelajaran' => 'Matematika',
                'kelas' => 'Kelas 5A',
                'aktif' => true,
            ]);
            $modul = KelasDigitalModul::create([
                'kelas_digital_id' => $kelas->id,
                'judul' => 'Bab 1 Pecahan',
                'urutan' => 1,
                'dipublikasikan' => true,
            ]);
            $pertemuan = KelasDigitalPertemuan::create([
                'modul_id' => $modul->id,
                'judul' => 'Pertemuan 1',
                'urutan' => 1,
                'dipublikasikan' => true,
            ]);
            $tugas = KelasDigitalTugas::create([
                'kelas_digital_id' => $kelas->id,
                'pertemuan_id' => $pertemuan->id,
                'guru_id' => $guruA->id,
                'judul' => 'Latihan Pecahan',
                'instruksi' => 'Jawab soal pecahan.',
                'tipe_pengumpulan' => 'teks',
                'nilai_maksimal' => 100,
                'sinkron_ke_nilai' => true,
            ]);

            return [$semester, $rombel, $siswa, $kelas, $tugas];
        });

        $userSiswaA = User::factory()->siswa()->create([
            'tenant_id' => $tenantA->id,
            'terhubung_dengan' => [$siswaA->id],
        ]);

        // 1. Siswa mengumpulkan tugas sambil mencoba menyuntikkan nilai, status=dinilai, penilai, & tenant lain
        $this->actingAs($userSiswaA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('siswa.kelas-digital.tugas.kumpul', [$kelasA, $tugasA]), [
                'jawaban_teks' => 'Jawaban pertama siswa',
                'tenant_id' => $tenantB->id,
                'status' => 'dinilai',
                'nilai' => 100,
                'catatan_guru' => 'Nilai palsu dari siswa',
                'dinilai_oleh' => $guruA->id,
                'dinilai_pada' => now()->toDateTimeString(),
                'nilai_id' => 9999,
            ])
            ->assertRedirect();

        $pengumpulan = KelasDigitalPengumpulan::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($tenantA->id, (int) $pengumpulan->tenant_id);
        $this->assertSame('dikumpulkan', $pengumpulan->status);
        $this->assertSame('Jawaban pertama siswa', $pengumpulan->jawaban_teks);
        $this->assertNull($pengumpulan->nilai);
        $this->assertNull($pengumpulan->catatan_guru);
        $this->assertNull($pengumpulan->dinilai_oleh);
        $this->assertNull($pengumpulan->dinilai_pada);
        $this->assertNull($pengumpulan->nilai_id);

        // 2. Siswa memperbarui pengumpulan: tenant_id lama tidak berubah & kolom penilaian tetap null
        $this->actingAs($userSiswaA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('siswa.kelas-digital.tugas.kumpul', [$kelasA, $tugasA]), [
                'jawaban_teks' => 'Jawaban revisi siswa',
                'tenant_id' => $tenantB->id,
                'status' => 'dinilai',
                'nilai' => 99,
                'catatan_guru' => 'Bypass revisi',
                'dinilai_oleh' => $guruA->id,
            ])
            ->assertRedirect();

        $pengumpulan->refresh();
        $this->assertSame($tenantA->id, (int) $pengumpulan->tenant_id);
        $this->assertSame('dikumpulkan', $pengumpulan->status);
        $this->assertSame('Jawaban revisi siswa', $pengumpulan->jawaban_teks);
        $this->assertNull($pengumpulan->nilai);
        $this->assertNull($pengumpulan->catatan_guru);
        $this->assertNull($pengumpulan->dinilai_oleh);
        $this->assertNull($pengumpulan->dinilai_pada);
        $this->assertNull($pengumpulan->nilai_id);

        // 3. Guru menilai secara sah -> status, nilai, catatan, penilai, timestamp, dan sinkron Nilai tersimpan
        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.kelas-digital.tugas.nilai', [$kelasA, $tugasA, $pengumpulan]), [
                'nilai' => 88.5,
                'catatan_guru' => 'Langkah penyelesaian tepat.',
                'status' => 'dinilai',
            ])
            ->assertRedirect();

        $pengumpulan->refresh();
        $this->assertSame($tenantA->id, (int) $pengumpulan->tenant_id);
        $this->assertSame('dinilai', $pengumpulan->status);
        $this->assertEquals(88.5, (float) $pengumpulan->nilai);
        $this->assertSame('Langkah penyelesaian tepat.', $pengumpulan->catatan_guru);
        $this->assertSame($guruA->id, (int) $pengumpulan->dinilai_oleh);
        $this->assertNotNull($pengumpulan->dinilai_pada);
        $this->assertNotNull($pengumpulan->nilai_id);

        $nilaiRecord = Nilai::withoutGlobalScopes()->findOrFail($pengumpulan->nilai_id);
        $this->assertSame($tenantA->id, (int) $nilaiRecord->tenant_id);
        $this->assertEquals(88.5, (float) $nilaiRecord->nilai);
    }

    public function test_http_tka_early_warning_melindungi_status_penangan_dan_hanya_admin_berwenang_dapat_memperbarui(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN TKA Warning MA A',
            'npsn' => '40320061',
            'subdomain' => 'tka-warning-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN TKA Warning MA B',
            'npsn' => '40320062',
            'subdomain' => 'tka-warning-ma-b',
            'aktif' => true,
        ]);

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);

        [$semesterA, $siswaA, $itemA] = TenantContext::run($tenantA->id, function () use ($guruA): array {
            $semester = Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nama_guru' => $guruA->nama_lengkap,
                'nis' => 'TKA-MA-001',
                'nama_peserta_didik' => 'Siswa Warning A',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
            $dimension = Dimension::create([
                'semester_id' => $semester->id,
                'kode_dimensi' => 'DIM-MA-1',
                'nama_dimensi' => 'Bernalar Kritis',
                'kategori' => 'bernalar_kritis',
                'threshold_siap' => 3.0,
                'aktif' => true,
                'rubrik_penilaian' => [1 => 'belum', 2 => 'sedang', 3 => 'baik', 4 => 'sangat baik'],
            ]);
            $item = AssessmentItem::create([
                'dimension_id' => $dimension->id,
                'urutan' => 1,
                'indikator' => 'Menganalisis informasi sederhana',
                'pertanyaan_penilaian' => 'Apakah siswa mampu menganalisis informasi sederhana?',
                'tipe_jawaban' => 'skala_1_4',
                'bobot_item' => 1.0,
            ]);

            return [$semester, $siswa, $item];
        });

        // 1. Guru menyimpan asesmen skor rendah sambil mencoba menyuntikkan status/penangan/tanggal_selesai
        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('tka.assessments.store'), [
                'siswa_id' => $siswaA->id,
                'semester_id' => $semesterA->id,
                'tanggal_penilaian' => '2026-08-20',
                'responses' => [
                    ['assessment_item_id' => $itemA->id, 'skor' => 1, 'catatan_guru' => 'Perlu bimbingan'],
                ],
                'status' => 'selesai',
                'ditangani_oleh' => $guruA->id,
                'tanggal_selesai' => now()->toDateTimeString(),
            ])
            ->assertRedirect();

        $warning = EarlyWarning::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $warning->status);
        $this->assertNull($warning->ditangani_oleh);
        $this->assertNull($warning->tanggal_selesai);

        // 2. Guru (bukan admin) ditolak memperbarui status early warning
        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tka.warnings.update-status', $warning), [
                'status' => 'selesai',
                'ditangani_oleh' => $guruA->id,
            ])
            ->assertForbidden();

        $warning->refresh();
        $this->assertSame('pending', $warning->status);
        $this->assertNull($warning->ditangani_oleh);
        $this->assertNull($warning->tanggal_selesai);

        // 3. Admin ditolak menetapkan penangan dari tenant lain
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tka.warnings.update-status', $warning), [
                'status' => 'sedang_diproses',
                'ditangani_oleh' => $guruB->id,
            ])
            ->assertSessionHasErrors('ditangani_oleh');

        $warning->refresh();
        $this->assertSame('pending', $warning->status);
        $this->assertNull($warning->ditangani_oleh);

        // 4. Admin memperbarui status ke sedang_diproses dengan penangan sah di sekolah yang sama
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tka.warnings.update-status', $warning), [
                'status' => 'sedang_diproses',
                'ditangani_oleh' => $guruA->id,
            ])
            ->assertRedirect();

        $warning->refresh();
        $this->assertSame('sedang_diproses', $warning->status);
        $this->assertSame($guruA->id, (int) $warning->ditangani_oleh);
        $this->assertNull($warning->tanggal_selesai);

        // 5. Admin menandai selesai tanpa ditangani_oleh -> fallback ke admin aktif & tanggal_selesai terisi
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.tka.warnings.update-status', $warning), [
                'status' => 'selesai',
            ])
            ->assertRedirect();

        $warning->refresh();
        $this->assertSame('selesai', $warning->status);
        $this->assertSame($adminA->id, (int) $warning->ditangani_oleh);
        $this->assertNotNull($warning->tanggal_selesai);
    }

    public function test_http_dan_mesin_presensi_pegawai_melindungi_tenant_dan_audit_koreksi(): void
    {
        config(['tenant.multi_tenant' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Presensi MA A',
            'npsn' => '40320071',
            'subdomain' => 'presensi-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Presensi MA B',
            'npsn' => '40320072',
            'subdomain' => 'presensi-ma-b',
            'aktif' => true,
        ]);

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        $guruA = User::factory()->guru()->create([
            'tenant_id' => $tenantA->id,
            'nik' => '7309082109930071',
        ]);
        $guruB = User::factory()->guru()->create([
            'tenant_id' => $tenantB->id,
            'nik' => '7309082109930072',
        ]);

        TenantContext::run($tenantA->id, function () use ($adminA): void {
            PresensiLokasi::forceCreate([
                'nama' => 'Halaman Sekolah A',
                'latitude' => -5.147665,
                'longitude' => 119.432732,
                'radius_meter' => 250,
                'akurasi_maksimal_meter' => 100,
                'aktif' => true,
                'dibuat_oleh' => $adminA->id,
            ]);
        });

        // 1. Jalur Pegawai mencoba menyuntikkan tenant_id, diperbarui_oleh, dan alasan_koreksi
        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->postJson(route('presensi.pegawai.masuk'), [
                'latitude' => -5.147665,
                'longitude' => 119.432732,
                'accuracy' => 10,
                'tenant_id' => $tenantB->id,
                'diperbarui_oleh' => $adminA->id,
                'alasan_koreksi' => 'Injeksi pegawai',
            ])
            ->assertOk();

        $recordGps = PresensiPegawai::withoutGlobalScopes()
            ->where('user_id', $guruA->id)
            ->whereDate('tanggal', now()->toDateString())
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $recordGps->tenant_id);
        $this->assertNull($recordGps->diperbarui_oleh);
        $this->assertNull($recordGps->alasan_koreksi);

        // 2. Jalur Mesin menetapkan diperbarui_oleh secara eksplisit & menghormati isolasi tenant
        $hasilMesin = TenantContext::run($tenantA->id, function () use ($adminA): array {
            return app(PresensiMesinService::class)->importScans([
                [
                    'nik' => '7309082109930071',
                    'waktu' => Carbon::parse('2026-08-21 07:05:00'),
                    'jenis' => 'masuk',
                ],
                [
                    'nik' => '7309082109930072',
                    'waktu' => Carbon::parse('2026-08-21 07:06:00'),
                    'jenis' => 'masuk',
                ],
            ], $adminA->id);
        });

        $this->assertSame(1, $hasilMesin['dibuat']);
        $this->assertSame(1, $hasilMesin['nik_tidak_dikenal']);

        $recordMesin = PresensiPegawai::withoutGlobalScopes()
            ->where('user_id', $guruA->id)
            ->whereDate('tanggal', '2026-08-21')
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $recordMesin->tenant_id);
        $this->assertSame($adminA->id, (int) $recordMesin->diperbarui_oleh);
        $this->assertNull($recordMesin->alasan_koreksi);

        $terlihatDiTenantB = TenantContext::run($tenantB->id, function () use ($recordMesin): bool {
            return PresensiPegawai::whereKey($recordMesin->id)->exists();
        });
        $this->assertFalse($terlihatDiTenantB);

        // 3. Jalur Koreksi Manual Admin menyimpan diperbarui_oleh & alasan_koreksi pada tenant sah
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.presensi.pegawai.koreksi'), [
                'user_id' => $guruA->id,
                'tanggal' => '2026-08-22',
                'status' => 'hadir',
                'jam_masuk' => '07:45',
                'jam_pulang' => '15:00',
                'alasan_koreksi' => 'Koreksi sah oleh admin sekolah.',
                'tenant_id' => $tenantB->id,
            ])
            ->assertRedirect();

        $recordAdmin = PresensiPegawai::withoutGlobalScopes()
            ->where('user_id', $guruA->id)
            ->whereDate('tanggal', '2026-08-22')
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $recordAdmin->tenant_id);
        $this->assertSame('admin', $recordAdmin->metode);
        $this->assertSame($adminA->id, (int) $recordAdmin->diperbarui_oleh);
        $this->assertSame('Koreksi sah oleh admin sekolah.', $recordAdmin->alasan_koreksi);

        // 4. Scan mesin tidak menimpa koreksi manual admin maupun alasan_koreksi
        $hasilLindungi = TenantContext::run($tenantA->id, function () use ($adminA): array {
            return app(PresensiMesinService::class)->importScans([
                [
                    'nik' => '7309082109930071',
                    'waktu' => Carbon::parse('2026-08-22 06:30:00'),
                    'jenis' => 'masuk',
                ],
            ], $adminA->id);
        });

        $this->assertSame(1, $hasilLindungi['dilindungi']);
        $recordAdmin->refresh();
        $this->assertSame('admin', $recordAdmin->metode);
        $this->assertSame('07:45:00', $recordAdmin->waktu_masuk->format('H:i:s'));
        $this->assertSame('Koreksi sah oleh admin sekolah.', $recordAdmin->alasan_koreksi);

        // 5. Admin tenant A ditolak mengoreksi pegawai milik tenant B
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.presensi.pegawai.koreksi'), [
                'user_id' => $guruB->id,
                'tanggal' => '2026-08-22',
                'status' => 'hadir',
                'jam_masuk' => '07:45',
                'alasan_koreksi' => 'Percobaan lintas tenant',
            ])
            ->assertNotFound();
    }

    public function test_http_submit_hasil_kuis_melindungi_skor_identitas_tenant_dan_nilai_service(): void
    {
        config(['tenant.multi_tenant' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN HasilKuis MA A',
            'npsn' => '40320081',
            'subdomain' => 'hasilkuis-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN HasilKuis MA B',
            'npsn' => '40320082',
            'subdomain' => 'hasilkuis-ma-b',
            'aktif' => true,
        ]);

        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);

        [$siswaA, $kuisA] = TenantContext::run($tenantA->id, function () use ($guruA): array {
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nama_guru' => $guruA->nama_lengkap,
                'nis' => 'HK-MA-001',
                'nama_peserta_didik' => 'Siswa Kuis A',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
            $kuis = Kuis::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nama_guru' => $guruA->nama_lengkap,
                'tanggal' => now()->toDateString(),
                'judul' => 'Kuis Pecahan A',
                'mata_pelajaran' => 'Matematika',
                'kelas' => '6A',
                'kkm' => 75,
                'aktif' => true,
                'sumber' => 'lokal',
                'cara_nilai' => 'guru',
                'soal' => [
                    ['pertanyaan' => '1 + 1 = ?', 'kunci' => '2'],
                    ['pertanyaan' => '2 + 2 = ?', 'kunci' => '4'],
                ],
                'jumlah_soal' => 2,
            ]);

            return [$siswa, $kuis];
        });

        [$siswaB, $kuisB] = TenantContext::run($tenantB->id, function () use ($guruB): array {
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruB->id,
                'nama_guru' => $guruB->nama_lengkap,
                'nis' => 'HK-MA-002',
                'nama_peserta_didik' => 'Siswa Kuis B',
                'kelas' => '6A',
                'jenis_kelamin' => 'P',
                'aktif' => true,
            ]);
            $kuis = Kuis::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruB->id,
                'nama_guru' => $guruB->nama_lengkap,
                'tanggal' => now()->toDateString(),
                'judul' => 'Kuis Pecahan B',
                'mata_pelajaran' => 'Matematika',
                'kelas' => '6A',
                'kkm' => 75,
                'aktif' => true,
                'sumber' => 'lokal',
                'cara_nilai' => 'guru',
                'soal' => [
                    ['pertanyaan' => '3 + 3 = ?', 'kunci' => '6'],
                ],
                'jumlah_soal' => 1,
            ]);

            return [$siswa, $kuis];
        });

        $userSiswaA = User::factory()->siswa()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => 'HK-MA-001',
            'terhubung_dengan' => [$siswaA->id],
        ]);

        // 1. Siswa mengirim 1 benar + 1 salah sambil menyuntikkan 9 kolom sensitif
        $this->actingAs($userSiswaA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('siswa.kuis.submit', $kuisA->id), [
                'jawaban' => [0 => '2', 1 => '999'],
                'durasi' => 45,
                'tenant_id' => $tenantB->id,
                'guru_id' => $guruB->id,
                'kuis_id' => $kuisB->id,
                'siswa_id' => $siswaB->id,
                'benar' => 2,
                'total' => 2,
                'skor' => 100,
                'tuntas' => true,
                'diisi_oleh' => 'guru',
            ])
            ->assertRedirect(route('siswa.kuis.index'))
            ->assertSessionHas('success');

        $hasil = HasilKuis::withoutGlobalScopes()
            ->where('kuis_id', $kuisA->id)
            ->where('siswa_id', $siswaA->id)
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $hasil->tenant_id);
        $this->assertSame($guruA->id, (int) $hasil->guru_id);
        $this->assertSame($kuisA->id, (int) $hasil->kuis_id);
        $this->assertSame($siswaA->id, (int) $hasil->siswa_id);
        $this->assertSame(1, (int) $hasil->benar);
        $this->assertSame(2, (int) $hasil->total);
        $this->assertSame(50, (int) $hasil->skor);
        $this->assertFalse($hasil->tuntas);
        $this->assertSame('siswa', $hasil->diisi_oleh);

        // 2. Submit ulang ditolak & tidak mengubah hasil sebelumnya
        $this->actingAs($userSiswaA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('siswa.kuis.submit', $kuisA->id), [
                'jawaban' => [0 => '2', 1 => '4'],
                'durasi' => 15,
            ])
            ->assertRedirect(route('siswa.kuis.index'))
            ->assertSessionHas('error');

        $this->assertSame(1, HasilKuis::withoutGlobalScopes()->count());
        $hasil->refresh();
        $this->assertSame(50, (int) $hasil->skor);
        $this->assertFalse($hasil->tuntas);

        // 3. Siswa tenant A ditolak mengirim kuis milik tenant B
        $this->actingAs($userSiswaA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('siswa.kuis.submit', $kuisB->id), [
                'jawaban' => [0 => '6'],
                'durasi' => 10,
            ])
            ->assertNotFound();

        $this->assertSame(1, HasilKuis::withoutGlobalScopes()->count());

        // 4. NilaiService tetap menghitung nilai akhir menggunakan skor hasil kuis tersimpan
        $nilaiAkhir = TenantContext::run($tenantA->id, function () use ($siswaA): array {
            return app(NilaiService::class)->hitungNilaiAkhir($siswaA->id);
        });

        $this->assertEquals(50.0, (float) $nilaiAkhir['nilai_akhir']);
        $this->assertEquals(0.20, (float) $nilaiAkhir['total_bobot']);
    }

    public function test_http_acknowledge_platform_notification_melindungi_receipt_dan_mencegah_duplikasi(): void
    {
        config(['tenant.multi_tenant' => true]);

        $superAdmin = User::factory()->superAdmin()->create();
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Receipt MA A',
            'npsn' => '40320091',
            'subdomain' => 'receipt-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Receipt MA B',
            'npsn' => '40320092',
            'subdomain' => 'receipt-ma-b',
            'aktif' => true,
        ]);

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $tenantB->id]);

        $notifA = PlatformNotification::create([
            'tenant_id' => $tenantA->id,
            'sender_id' => $superAdmin->id,
            'judul' => 'Notif Wajib Tenant A',
            'pesan' => 'Harap konfirmasi tindak lanjut.',
            'tingkat' => 'critical',
            'wajib_tindak_lanjut' => true,
            'aktif' => true,
        ]);
        $notifB = PlatformNotification::create([
            'tenant_id' => $tenantB->id,
            'sender_id' => $superAdmin->id,
            'judul' => 'Notif Wajib Tenant B',
            'pesan' => 'Khusus tenant B.',
            'tingkat' => 'critical',
            'wajib_tindak_lanjut' => true,
            'aktif' => true,
        ]);

        // 1. Admin A mengonfirmasi notifA sambil menyuntikkan 6 kolom sensitif
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.pemberitahuan.acknowledge', $notifA->uuid), [
                'tanggapan_sekolah' => 'Tindak lanjut tahap 1.',
                'notification_id' => $notifB->id,
                'tenant_id' => $tenantB->id,
                'read_by_user_id' => $adminB->id,
                'read_at' => '2020-01-01 00:00:00',
                'acknowledged_at' => '2020-01-01 00:00:00',
                'replied_at' => '2020-01-01 00:00:00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $receipt = PlatformNotificationReceipt::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($notifA->id, (int) $receipt->notification_id);
        $this->assertSame($tenantA->id, (int) $receipt->tenant_id);
        $this->assertSame($adminA->id, (int) $receipt->read_by_user_id);
        $this->assertSame('Tindak lanjut tahap 1.', $receipt->tanggapan_sekolah);
        $this->assertNotNull($receipt->read_at);
        $this->assertNotNull($receipt->acknowledged_at);
        $this->assertNotNull($receipt->replied_at);
        $this->assertNotSame('2020', $receipt->read_at->format('Y'));
        $this->assertNotSame('2020', $receipt->acknowledged_at->format('Y'));
        $this->assertNotSame('2020', $receipt->replied_at->format('Y'));

        // 2. Konfirmasi ulang dengan tanggapan baru memperbarui record yang sama tanpa duplikasi
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.pemberitahuan.acknowledge', $notifA->uuid), [
                'tanggapan_sekolah' => 'Tindak lanjut tahap 2 selesai.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PlatformNotificationReceipt::withoutGlobalScopes()->count());
        $receipt->refresh();
        $this->assertSame('Tindak lanjut tahap 2 selesai.', $receipt->tanggapan_sekolah);
        $this->assertSame($tenantA->id, (int) $receipt->tenant_id);

        // 3. Konfirmasi ulang tanpa tanggapan baru tetap mempertahankan tanggapan sebelumnya & tidak duplikat
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.pemberitahuan.acknowledge', $notifA->uuid), [
                'tanggapan_sekolah' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PlatformNotificationReceipt::withoutGlobalScopes()->count());
        $receipt->refresh();
        $this->assertSame('Tindak lanjut tahap 2 selesai.', $receipt->tanggapan_sekolah);

        // 4. Admin A ditolak (403) saat mencoba mengonfirmasi notifikasi milik tenant B
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.pemberitahuan.acknowledge', $notifB->uuid), [
                'tanggapan_sekolah' => 'Percobaan lintas tenant.',
            ])
            ->assertForbidden();

        $this->assertSame(1, PlatformNotificationReceipt::withoutGlobalScopes()->count());
    }

    public function test_http_visitasi_pengawas_melindungi_kepemilikan_multi_sekolah_dan_otorisasi_hapus(): void
    {
        config(['tenant.multi_tenant' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Visitasi MA A',
            'npsn' => '40320101',
            'subdomain' => 'visitasi-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Visitasi MA B',
            'npsn' => '40320102',
            'subdomain' => 'visitasi-ma-b',
            'aktif' => true,
        ]);
        $tenantC = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Visitasi MA C',
            'npsn' => '40320103',
            'subdomain' => 'visitasi-ma-c',
            'aktif' => true,
        ]);

        TenantContext::run($tenantA->id, function (): void {
            Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);
        });
        TenantContext::run($tenantB->id, function (): void {
            Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);
        });

        $pengawas1 = User::factory()->pengawas()->create([
            'tenant_id' => $tenantA->id,
            'terhubung_dengan' => [$tenantB->id],
        ]);
        $pengawas2 = User::factory()->pengawas()->create([
            'tenant_id' => $tenantA->id,
        ]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);
        $guruC = User::factory()->guru()->create(['tenant_id' => $tenantC->id]);

        // 1. Pengawas 1 di sekolah binaan 1 menyuntikkan tenant_id, pengawas_id, dan guru_id sekolah lain
        $this->actingAs($pengawas1)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('pengawas.visitasi.store'), [
                'tahun_ajaran' => '2026/2027',
                'semester' => 1,
                'tanggal_visitasi' => '2026-11-22',
                'jenis_pendampingan' => 'supervisi_akademik',
                'guru_id' => $guruC->id,
                'tenant_id' => $tenantC->id,
                'pengawas_id' => $pengawas2->id,
                'skor_berkesadaran' => 4,
                'skor_bermakna' => 4,
                'skor_menggembirakan' => 3,
                'skor_memahami' => 4,
                'skor_mengaplikasi' => 3,
                'skor_merefleksi' => 4,
                'temuan' => 'Temuan di sekolah binaan 1.',
                'rekomendasi' => 'Rekomendasi binaan 1.',
            ])
            ->assertRedirect();

        $visitasiA = VisitasiPengawas::withoutGlobalScopes()
            ->where('temuan', 'Temuan di sekolah binaan 1.')
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $visitasiA->tenant_id);
        $this->assertSame($pengawas1->id, (int) $visitasiA->pengawas_id);
        $this->assertNull($visitasiA->guru_id);

        // 2. Pengawas 1 berpindah ke sekolah binaan kedua dan menyimpan visitasi untuk guru sah di sana
        $this->actingAs($pengawas1)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('pengawas.sekolah.ganti'), ['tenant_id' => $tenantB->id])
            ->assertRedirect();

        $this->actingAs($pengawas1)
            ->withSession([
                'active_tenant_id' => $tenantA->id,
                'pengawas_active_tenant_id' => $tenantB->id,
            ])
            ->post(route('pengawas.visitasi.store'), [
                'tahun_ajaran' => '2026/2027',
                'semester' => 1,
                'tanggal_visitasi' => '2026-11-23',
                'jenis_pendampingan' => 'pendampingan_kurikulum',
                'guru_id' => $guruB->id,
                'tenant_id' => $tenantC->id,
                'pengawas_id' => $pengawas2->id,
                'skor_berkesadaran' => 3,
                'skor_bermakna' => 4,
                'skor_menggembirakan' => 4,
                'skor_memahami' => 3,
                'skor_mengaplikasi' => 4,
                'skor_merefleksi' => 3,
                'temuan' => 'Temuan di sekolah binaan 2.',
                'rekomendasi' => 'Rekomendasi binaan 2.',
            ])
            ->assertRedirect();

        $visitasiB = VisitasiPengawas::withoutGlobalScopes()
            ->where('temuan', 'Temuan di sekolah binaan 2.')
            ->firstOrFail();

        $this->assertSame($tenantB->id, (int) $visitasiB->tenant_id);
        $this->assertSame($pengawas1->id, (int) $visitasiB->pengawas_id);
        $this->assertSame($guruB->id, (int) $visitasiB->guru_id);

        // 3. Pengawas lain (bukan pemilik) ditolak 403 saat mencoba menghapus visitasi milik pengawas1
        $this->actingAs($pengawas2)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->delete(route('pengawas.visitasi.destroy', $visitasiA->uuid))
            ->assertForbidden();

        $this->assertDatabaseHas('pm_visitasi_pengawas', ['id' => $visitasiA->id]);

        // 4. Pemilik sah (pengawas1) kembali ke sekolah binaan 1 dan dapat menghapus visitasinya
        $this->actingAs($pengawas1)
            ->withSession([
                'active_tenant_id' => $tenantA->id,
                'pengawas_active_tenant_id' => $tenantA->id,
            ])
            ->delete(route('pengawas.visitasi.destroy', $visitasiA->uuid))
            ->assertRedirect();

        $this->assertDatabaseMissing('pm_visitasi_pengawas', ['id' => $visitasiA->id]);
        $this->assertDatabaseHas('pm_visitasi_pengawas', ['id' => $visitasiB->id]);
    }

    public function test_http_tka_kesiapan_tindak_lanjut_melindungi_workflow_kepemilikan_dan_suntingan_guru(): void
    {
        config(['tenant.multi_tenant' => true]);
        Carbon::setTestNow('2027-02-15 08:00:00');

        try {
            $tenantA = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'nama_sekolah' => 'SDN Kesiapan MA A',
                'npsn' => '40320111',
                'subdomain' => 'kesiapan-ma-a',
                'aktif' => true,
            ]);
            $tenantB = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'nama_sekolah' => 'SDN Kesiapan MA B',
                'npsn' => '40320112',
                'subdomain' => 'kesiapan-ma-b',
                'aktif' => true,
            ]);

            $semester = Semester::create([
                'semester_id' => '20262',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'genap',
            ]);

            $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
            $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);

            $siswaA = TenantContext::run($tenantA->id, function () use ($guruA, $semester): Siswa {
                $rombel = Rombel::create([
                    'dapodik_id' => 'R-TL-6A',
                    'semester_id' => $semester->id,
                    'nama_rombel' => '6A',
                    'tingkat' => '6',
                    'guru_id' => $guruA->id,
                ]);
                $siswa = Siswa::create([
                    'uuid' => (string) Str::uuid(),
                    'guru_id' => $guruA->id,
                    'rombel_id' => $rombel->id,
                    'nama_guru' => $guruA->nama_lengkap,
                    'nis' => 'TL-MA-001',
                    'nama_peserta_didik' => 'Siswa Tindak Lanjut A',
                    'kelas' => '6A',
                    'jenis_kelamin' => 'P',
                    'aktif' => true,
                ]);

                foreach (['2027-01-10', '2027-01-17', '2027-01-24'] as $tgl) {
                    DB::table('nilai')->insert([
                        'uuid' => (string) Str::uuid(),
                        'tenant_id' => $siswa->tenant_id,
                        'guru_id' => $guruA->id,
                        'siswa_id' => $siswa->id,
                        'nama_guru' => $guruA->nama_lengkap,
                        'nama_siswa' => $siswa->nama_peserta_didik,
                        'tanggal' => $tgl,
                        'jenis' => 'Ulangan Harian',
                        'judul_penilaian' => 'UH Matematika',
                        'mata_pelajaran' => 'Matematika',
                        'nilai' => 45,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return $siswa;
            });

            $siswaB = TenantContext::run($tenantB->id, function () use ($guruB, $semester): Siswa {
                $rombel = Rombel::create([
                    'dapodik_id' => 'R-TL-6B',
                    'semester_id' => $semester->id,
                    'nama_rombel' => '6B',
                    'tingkat' => '6',
                    'guru_id' => $guruB->id,
                ]);

                return Siswa::create([
                    'uuid' => (string) Str::uuid(),
                    'guru_id' => $guruB->id,
                    'rombel_id' => $rombel->id,
                    'nama_guru' => $guruB->nama_lengkap,
                    'nis' => 'TL-MA-002',
                    'nama_peserta_didik' => 'Siswa Tindak Lanjut B',
                    'kelas' => '6B',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                ]);
            });

            // 1. Susun rekomendasi awal menetapkan seluruh atribut sensitif dari konteks server
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->post(route('guru.tka-kesiapan.susun', $siswaA->uuid))
                ->assertRedirect();

            $tl = TindakLanjut::withoutGlobalScopes()
                ->where('siswa_id', $siswaA->id)
                ->firstOrFail();

            $this->assertSame($tenantA->id, (int) $tl->tenant_id);
            $this->assertSame($siswaA->id, (int) $tl->siswa_id);
            $this->assertSame('disarankan', $tl->status);
            $this->assertFalse($tl->disunting_guru);
            $this->assertSame($guruA->id, (int) $tl->dibuat_oleh);
            $this->assertSame($guruA->id, (int) $tl->diubah_oleh);
            $teksAwal = $tl->rekomendasi;

            // 2. Perbarui status tanpa mengubah teks rekomendasi sambil menyuntikkan atribut sensitif
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->patch(route('guru.tka-kesiapan.perbarui', $tl->uuid), [
                    'status' => 'ditinjau',
                    'rekomendasi' => $teksAwal,
                    'catatan_guru' => 'Ditinjau awal',
                    'alasan' => 'Tinjauan awal wali kelas',
                    'tenant_id' => $tenantB->id,
                    'siswa_id' => $siswaB->id,
                    'tindak_lanjut_id' => 99999,
                    'user_id' => $guruB->id,
                    'status_sebelum' => 'selesai',
                    'status_sesudah' => 'ditolak',
                    'rekomendasi_sebelum' => 'Snapshot palsu sebelum',
                    'rekomendasi_sesudah' => 'Snapshot palsu sesudah',
                    'dibuat_oleh' => $guruB->id,
                    'diubah_oleh' => $guruB->id,
                    'disunting_guru' => true,
                ])
                ->assertRedirect();

            $tl->refresh();
            $this->assertSame($tenantA->id, (int) $tl->tenant_id);
            $this->assertSame($siswaA->id, (int) $tl->siswa_id);
            $this->assertSame('ditinjau', $tl->status);
            $this->assertFalse($tl->disunting_guru);
            $this->assertSame($guruA->id, (int) $tl->dibuat_oleh);
            $this->assertSame($guruA->id, (int) $tl->diubah_oleh);

            $revisi1 = $tl->revisi()->withoutGlobalScopes()->firstOrFail();
            $this->assertSame($tenantA->id, (int) $revisi1->tenant_id);
            $this->assertSame($tl->id, (int) $revisi1->tindak_lanjut_id);
            $this->assertSame($guruA->id, (int) $revisi1->user_id);
            $this->assertSame('disarankan', $revisi1->status_sebelum);
            $this->assertSame('ditinjau', $revisi1->status_sesudah);
            $this->assertSame($teksAwal, $revisi1->rekomendasi_sebelum);
            $this->assertSame($teksAwal, $revisi1->rekomendasi_sesudah);
            $this->assertSame('Ditinjau awal', $revisi1->catatan);
            $this->assertSame('Tinjauan awal wali kelas', $revisi1->alasan);

            // 3. Perbarui teks rekomendasi -> disunting_guru menjadi true meski payload menyuntikkan false
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->patch(route('guru.tka-kesiapan.perbarui', $tl->uuid), [
                    'status' => 'berjalan',
                    'rekomendasi' => 'Latihan intensif pecahan 2x sepekan.',
                    'catatan_guru' => 'Didampingi kelompok kecil',
                    'alasan' => 'Diselaraskan jadwal remedial',
                    'tenant_id' => $tenantB->id,
                    'siswa_id' => $siswaB->id,
                    'tindak_lanjut_id' => 88888,
                    'user_id' => $guruB->id,
                    'status_sebelum' => 'ditolak',
                    'status_sesudah' => 'selesai',
                    'rekomendasi_sebelum' => 'Snapshot palsu #2',
                    'rekomendasi_sesudah' => 'Snapshot palsu #2 akhir',
                    'diubah_oleh' => $guruB->id,
                    'disunting_guru' => false,
                ])
                ->assertRedirect();

            $tl->refresh();
            $this->assertSame($tenantA->id, (int) $tl->tenant_id);
            $this->assertSame($siswaA->id, (int) $tl->siswa_id);
            $this->assertSame('berjalan', $tl->status);
            $this->assertTrue($tl->disunting_guru);
            $this->assertSame('Latihan intensif pecahan 2x sepekan.', $tl->rekomendasi);
            $this->assertSame($guruA->id, (int) $tl->dibuat_oleh);
            $this->assertSame($guruA->id, (int) $tl->diubah_oleh);
            $this->assertSame(2, $tl->revisi()->withoutGlobalScopes()->count());

            $revisi2 = $tl->revisi()->withoutGlobalScopes()->firstOrFail();
            $this->assertSame($tenantA->id, (int) $revisi2->tenant_id);
            $this->assertSame($tl->id, (int) $revisi2->tindak_lanjut_id);
            $this->assertSame($guruA->id, (int) $revisi2->user_id);
            $this->assertSame('ditinjau', $revisi2->status_sebelum);
            $this->assertSame('berjalan', $revisi2->status_sesudah);
            $this->assertSame($teksAwal, $revisi2->rekomendasi_sebelum);
            $this->assertSame('Latihan intensif pecahan 2x sepekan.', $revisi2->rekomendasi_sesudah);
            $this->assertSame('Didampingi kelompok kecil', $revisi2->catatan);
            $this->assertSame('Diselaraskan jadwal remedial', $revisi2->alasan);

            // 4. Pemanggilan susun() ulang tidak menimpa suntingan manual guru
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->post(route('guru.tka-kesiapan.susun', $siswaA->uuid))
                ->assertRedirect();

            $tl->refresh();
            $this->assertSame(1, TindakLanjut::withoutGlobalScopes()->where('siswa_id', $siswaA->id)->count());
            $this->assertSame('Latihan intensif pecahan 2x sepekan.', $tl->rekomendasi);
            $this->assertTrue($tl->disunting_guru);

            // 5. Guru tenant lain ditolak 404 saat mencoba memperbarui tindak lanjut milik tenant A
            $this->actingAs($guruB)
                ->withSession(['active_tenant_id' => $tenantB->id])
                ->patch(route('guru.tka-kesiapan.perbarui', $tl->uuid), [
                    'status' => 'ditolak',
                    'rekomendasi' => 'Percobaan lintas tenant',
                ])
                ->assertNotFound();

            $tl->refresh();
            $this->assertSame('berjalan', $tl->status);
            $this->assertSame('Latihan intensif pecahan 2x sepekan.', $tl->rekomendasi);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_http_tka_learning_recommendation_melindungi_kepemilikan_analitik_dan_regenerasi(): void
    {
        config(['tenant.multi_tenant' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Rekomendasi MA A',
            'npsn' => '40320121',
            'subdomain' => 'rekomendasi-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Rekomendasi MA B',
            'npsn' => '40320122',
            'subdomain' => 'rekomendasi-ma-b',
            'aktif' => true,
        ]);

        Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $guruA1 = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $guruA2 = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);

        $siswaA = TenantContext::run($tenantA->id, function () use ($guruA1): Siswa {
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA1->id,
                'nama_guru' => $guruA1->nama_lengkap,
                'nis' => 'LR-MA-001',
                'nama_peserta_didik' => 'Siswa Rekomendasi A',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            AdaptiveSimulation::create([
                'siswa_id' => $siswa->id,
                'paket_kode' => 'logika',
                'paket_judul' => 'Simulasi Logika A',
                'mode_simulasi' => 'adaptif',
                'tingkat_awal' => 'sedang',
                'tingkat_akhir' => 'mudah',
                'target_soal' => 6,
                'total_soal' => 6,
                'benar' => 3,
                'skor_akhir' => 50,
                'level_capaian' => 'Dasar',
                'durasi_detik' => 180,
                'skor_indikator' => ['Logika & Penalaran Kritis' => 50],
                'status' => 'selesai',
                'submitted_at' => now()->subDay(),
            ]);

            return $siswa;
        });

        $siswaB = TenantContext::run($tenantB->id, function () use ($guruB): Siswa {
            return Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruB->id,
                'nama_guru' => $guruB->nama_lengkap,
                'nis' => 'LR-MA-002',
                'nama_peserta_didik' => 'Siswa Rekomendasi B',
                'kelas' => '6A',
                'jenis_kelamin' => 'P',
                'aktif' => true,
            ]);
        });

        // 1. Generate rekomendasi oleh guruA1 menetapkan 7 atribut sensitif secara eksplisit dari server
        $this->actingAs($guruA1)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.tka.rekomendasi.generate'), ['siswa_uuid' => $siswaA->uuid])
            ->assertRedirect();

        $rekomendasi = LearningRecommendation::withoutGlobalScopes()
            ->where('siswa_id', $siswaA->id)
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $rekomendasi->tenant_id);
        $this->assertSame($siswaA->id, (int) $rekomendasi->siswa_id);
        $this->assertSame($guruA1->id, (int) $rekomendasi->dibuat_oleh);
        $this->assertSame('direkomendasikan', $rekomendasi->status_tindak_lanjut);
        $zonaAwal = $rekomendasi->zona_kemampuan;
        $skorAwal = (float) $rekomendasi->skor_kognitif;
        $rataAwal = (float) $rekomendasi->rata_rata_pembanding;

        // 2. Guru pemilik memperbarui status & catatan sambil mencoba menyuntikkan kepemilikan & metrik analitik
        $this->actingAs($guruA1)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.tka.rekomendasi.update', $rekomendasi), [
                'status_tindak_lanjut' => 'berjalan',
                'catatan_guru' => 'Pendampingan klinik logika tiap Rabu.',
                'tenant_id' => $tenantB->id,
                'siswa_id' => $siswaB->id,
                'dibuat_oleh' => $guruB->id,
                'zona_kemampuan' => 'di_atas_rata_rata',
                'skor_kognitif' => 99.5,
                'rata_rata_pembanding' => 99.5,
            ])
            ->assertRedirect();

        $rekomendasi->refresh();
        $this->assertSame('berjalan', $rekomendasi->status_tindak_lanjut);
        $this->assertSame('Pendampingan klinik logika tiap Rabu.', $rekomendasi->catatan_guru);
        $this->assertSame($tenantA->id, (int) $rekomendasi->tenant_id);
        $this->assertSame($siswaA->id, (int) $rekomendasi->siswa_id);
        $this->assertSame($guruA1->id, (int) $rekomendasi->dibuat_oleh);
        $this->assertSame($zonaAwal, $rekomendasi->zona_kemampuan);
        $this->assertEquals($skorAwal, (float) $rekomendasi->skor_kognitif);
        $this->assertEquals($rataAwal, (float) $rekomendasi->rata_rata_pembanding);

        // 3. Regenerasi rekomendasi tidak menggandakan record & tidak menimpa status maupun catatan guru
        $idAwal = $rekomendasi->id;
        $this->actingAs($guruA1)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.tka.rekomendasi.generate'), ['siswa_uuid' => $siswaA->uuid])
            ->assertRedirect();

        $this->assertSame(1, LearningRecommendation::withoutGlobalScopes()->where('siswa_id', $siswaA->id)->count());
        $rekomendasi->refresh();
        $this->assertSame($idAwal, $rekomendasi->id);
        $this->assertSame('berjalan', $rekomendasi->status_tindak_lanjut);
        $this->assertSame('Pendampingan klinik logika tiap Rabu.', $rekomendasi->catatan_guru);

        // 4. Guru lain di sekolah sama ditolak 403
        $this->actingAs($guruA2)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.tka.rekomendasi.update', $rekomendasi), [
                'status_tindak_lanjut' => 'tuntas',
                'catatan_guru' => 'Percobaan guru lain',
            ])
            ->assertForbidden();

        $rekomendasi->refresh();
        $this->assertSame('berjalan', $rekomendasi->status_tindak_lanjut);

        // 5. Guru tenant lain ditolak 404
        $this->actingAs($guruB)
            ->withSession(['active_tenant_id' => $tenantB->id])
            ->post(route('guru.tka.rekomendasi.update', $rekomendasi), [
                'status_tindak_lanjut' => 'tuntas',
                'catatan_guru' => 'Percobaan lintas tenant',
            ])
            ->assertNotFound();

        $rekomendasi->refresh();
        $this->assertSame('berjalan', $rekomendasi->status_tindak_lanjut);
    }

    public function test_http_kehadiran_seluruh_jalur_melindungi_tenant_dan_dicatat_oleh(): void
    {
        config(['tenant.multi_tenant' => true]);
        Carbon::setTestNow(Carbon::parse('2026-10-19 08:30:00', config('app.timezone')));

        try {
            $tenantA = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'nama_sekolah' => 'SDN Kehadiran MA A',
                'npsn' => '40320141',
                'subdomain' => 'kehadiran-ma-a',
                'aktif' => true,
            ]);
            $tenantB = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'nama_sekolah' => 'SDN Kehadiran MA B',
                'npsn' => '40320142',
                'subdomain' => 'kehadiran-ma-b',
                'aktif' => true,
            ]);

            $semester = Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
            $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
            $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);

            [$jadwalA, $siswa1, $siswa2, $siswa3, $siswa4] = TenantContext::run($tenantA->id, function () use ($guruA, $semester): array {
                $rombel = Rombel::create([
                    'dapodik_id' => 'RB-KH-MA-A',
                    'semester_id' => $semester->id,
                    'nama_rombel' => '6A',
                    'tingkat' => '6',
                    'guru_id' => $guruA->id,
                ]);
                $jadwal = JadwalPelajaran::create([
                    'guru_id' => $guruA->id,
                    'semester_id' => $semester->id,
                    'rombel_id' => $rombel->id,
                    'kelas' => '6A',
                    'mata_pelajaran' => 'Matematika',
                    'hari' => 'Senin',
                    'jam_mulai' => '08:00:00',
                    'jam_selesai' => '09:00:00',
                ]);
                $buatSiswa = fn (string $nis, string $nama): Siswa => Siswa::create([
                    'uuid' => (string) Str::uuid(),
                    'guru_id' => $guruA->id,
                    'rombel_id' => $rombel->id,
                    'nama_guru' => $guruA->nama_lengkap,
                    'nis' => $nis,
                    'nama_peserta_didik' => $nama,
                    'kelas' => '6A',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                ]);

                return [
                    $jadwal,
                    $buatSiswa('KH-MA-001', 'Siswa Scan Create'),
                    $buatSiswa('KH-MA-002', 'Siswa Scan Update'),
                    $buatSiswa('KH-MA-003', 'Siswa Tandai Semua'),
                    $buatSiswa('KH-MA-004', 'Siswa Izin Ortu'),
                ];
            });

            // Bind QR untuk siswa1 dan siswa2
            $this->actingAs($adminA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('admin.presensi.kartu.bind', $siswa1), ['qr_payload' => 'SIMANTAP-KH-MA-001'])
                ->assertOk();
            $this->actingAs($adminA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('admin.presensi.kartu.bind', $siswa2), ['qr_payload' => 'SIMANTAP-KH-MA-002'])
                ->assertOk();

            // 1. Jalur scan() — create dengan payload injeksi tenant_id & dicatat_oleh
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('guru.kehadiran.scan', $jadwalA), [
                    'qr_payload' => 'SIMANTAP-KH-MA-001',
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertOk();

            $rec1 = Kehadiran::withoutGlobalScopes()->where('siswa_id', $siswa1->id)->firstOrFail();
            $this->assertSame($tenantA->id, (int) $rec1->tenant_id);
            $this->assertSame($guruA->id, (int) $rec1->dicatat_oleh);
            $this->assertSame('H', $rec1->status);
            $this->assertSame('qr', $rec1->metode);

            // 2. Jalur store() dengan payload injeksi, lalu jalur scan() — update pada siswa2
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('guru.kehadiran.store'), [
                    'jadwal_pelajaran_id' => $jadwalA->id,
                    'siswa_id' => $siswa2->id,
                    'status' => 'A',
                    'keterangan' => 'Belum datang',
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertOk();

            $rec2 = Kehadiran::withoutGlobalScopes()->where('siswa_id', $siswa2->id)->firstOrFail();
            $this->assertSame($tenantA->id, (int) $rec2->tenant_id);
            $this->assertSame($guruA->id, (int) $rec2->dicatat_oleh);
            $this->assertSame('A', $rec2->status);

            // Kosongkan dicatat_oleh di DB secara paksa untuk memastikan scan() update benar-benar menuliskannya lagi
            DB::table('kehadiran')->where('id', $rec2->id)->update(['dicatat_oleh' => null]);

            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('guru.kehadiran.scan', $jadwalA), [
                    'qr_payload' => 'SIMANTAP-KH-MA-002',
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertOk();

            $rec2->refresh();
            $this->assertSame($tenantA->id, (int) $rec2->tenant_id);
            $this->assertSame($guruA->id, (int) $rec2->dicatat_oleh);
            $this->assertSame('H', $rec2->status);
            $this->assertSame('qr', $rec2->metode);

            // 3. Jalur setStatus() (guru.kehadiran.status) dengan payload injeksi
            DB::table('kehadiran')->where('id', $rec1->id)->update(['dicatat_oleh' => null]);

            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->postJson(route('guru.kehadiran.status', [$jadwalA, $siswa1]), [
                    'cakupan' => 'harian',
                    'status' => 'I',
                    'keterangan' => 'Izin keperluan keluarga',
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertOk();

            $rec1->refresh();
            $this->assertSame($tenantA->id, (int) $rec1->tenant_id);
            $this->assertSame($guruA->id, (int) $rec1->dicatat_oleh);
            $this->assertSame('I', $rec1->status);

            // 4. Jalur izin review() (guru.kehadiran.izin.review) pada siswa4
            $ortuA = User::factory()->ortu()->create([
                'tenant_id' => $tenantA->id,
                'terhubung_dengan' => [$siswa4->id],
            ]);
            $izin = TenantContext::run($tenantA->id, function () use ($siswa4, $ortuA): PengajuanIzinPresensi {
                $pengajuan = new PengajuanIzinPresensi([
                    'siswa_id' => $siswa4->id,
                    'orang_tua_id' => $ortuA->id,
                    'tanggal' => now()->toDateString(),
                    'jenis' => 'S',
                    'alasan' => 'Demam ringan',
                ]);
                $pengajuan->status = 'menunggu';
                $pengajuan->save();

                return $pengajuan;
            });

            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->post(route('guru.kehadiran.izin.review', $izin->id), [
                    'keputusan' => 'setujui',
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertRedirect();

            $rec4 = Kehadiran::withoutGlobalScopes()->where('siswa_id', $siswa4->id)->firstOrFail();
            $this->assertSame($tenantA->id, (int) $rec4->tenant_id);
            $this->assertSame($guruA->id, (int) $rec4->dicatat_oleh);
            $this->assertSame('S', $rec4->status);

            // 5. Jalur tandaiSemuaHadir() (guru.kehadiran.tandai-semua) pada siswa3 yang belum tercatat
            $this->actingAs($guruA)
                ->withSession(['active_tenant_id' => $tenantA->id])
                ->post(route('guru.kehadiran.tandai-semua', $jadwalA), [
                    'tenant_id' => $tenantB->id,
                    'dicatat_oleh' => $guruB->id,
                ])
                ->assertRedirect();

            $rec3 = Kehadiran::withoutGlobalScopes()->where('siswa_id', $siswa3->id)->firstOrFail();
            $this->assertSame($tenantA->id, (int) $rec3->tenant_id);
            $this->assertSame($guruA->id, (int) $rec3->dicatat_oleh);
            $this->assertSame('H', $rec3->status);

            // 6. Guru tenant lain ditolak (404) saat mencoba mengakses jadwal & izin tenant A
            $this->actingAs($guruB)
                ->withSession(['active_tenant_id' => $tenantB->id])
                ->postJson(route('guru.kehadiran.scan', $jadwalA), ['qr_payload' => 'SIMANTAP-KH-MA-001'])
                ->assertNotFound();

            $this->actingAs($guruB)
                ->withSession(['active_tenant_id' => $tenantB->id])
                ->postJson(route('guru.kehadiran.store'), [
                    'jadwal_pelajaran_id' => $jadwalA->id,
                    'siswa_id' => $siswa3->id,
                    'status' => 'A',
                ])
                ->assertNotFound();

            $this->actingAs($guruB)
                ->withSession(['active_tenant_id' => $tenantB->id])
                ->post(route('guru.kehadiran.izin.review', $izin->id), ['keputusan' => 'tolak', 'catatan' => 'Lintas tenant'])
                ->assertNotFound();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_presensi_lokasi_melindungi_tenant_id_dan_dibuat_oleh_dari_mass_assignment(): void
    {
        $fillable = (new PresensiLokasi)->getFillable();
        $this->assertNotContains('tenant_id', $fillable);
        $this->assertNotContains('dibuat_oleh', $fillable);

        $tenantA = Tenant::create([
            'nama_sekolah' => 'SDN Lokasi MA A',
            'npsn' => '40320091',
            'subdomain' => 'lokasi-ma-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'nama_sekolah' => 'SDN Lokasi MA B',
            'npsn' => '40320092',
            'subdomain' => 'lokasi-ma-b',
            'aktif' => true,
        ]);

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $tenantB->id]);

        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.presensi.lokasi.store'), [
                'nama' => 'Gerbang Utama',
                'latitude' => -5.147665,
                'longitude' => 119.432732,
                'radius_meter' => 100,
                'akurasi_maksimal_meter' => 50,
                'aktif' => true,
                'tenant_id' => $tenantB->id,
                'dibuat_oleh' => $adminB->id,
            ])
            ->assertRedirect(route('admin.presensi.index'));

        $lokasi = PresensiLokasi::withoutGlobalScopes()
            ->where('nama', 'Gerbang Utama')
            ->firstOrFail();

        $this->assertSame($tenantA->id, (int) $lokasi->tenant_id);
        $this->assertSame($adminA->id, (int) $lokasi->dibuat_oleh);
    }
}
