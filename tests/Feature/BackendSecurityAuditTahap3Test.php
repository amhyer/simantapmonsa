<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\NilaiErapotAudit;
use App\Models\Siswa;
use App\Models\TenantInvoice;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Auth\TotpService;
use App\Services\Backup\EraporXspArchive;
use App\Services\Dapodik\DapodikClient;
use App\Services\Elearning\ElearningFileService;
use App\Services\NilaiErapotAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use ZipArchive;

class BackendSecurityAuditTahap3Test extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_1_dapodik_client_disables_http_redirects_to_prevent_ssrf_bypass(): void
    {
        $client = new DapodikClient('12345678', 'secret-token', '8.8.8.8', 5774, 'http');

        $method = new ReflectionMethod(DapodikClient::class, 'pinnedRequest');
        $pending = $method->invoke($client);

        $options = $pending->getOptions();
        $this->assertArrayHasKey('allow_redirects', $options);
        $this->assertFalse($options['allow_redirects']);

        Http::fake([
            'http://8.8.8.8:5774/*' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
            'http://169.254.169.254/*' => Http::response('metadata-secret', 200),
        ]);

        try {
            $client->getSekolah();
        } catch (RuntimeException) {
            // Expected failure on 302 non-2xx response
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '169.254.169.254'));
    }

    public function test_2_mfa_challenge_consumes_totp_and_recovery_atomically_without_replay(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $recovery = $totp->generateRecoveryCodes(4);

        $superAdmin = User::factory()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'super.mfa.atomic',
            'peran' => 'super_admin',
            'aktif' => true,
            'kata_sandi' => Hash::make('SandiSuper123!'),
        ]);
        $superAdmin->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => $recovery['hashes'],
            'mfa_confirmed_at' => now(),
        ])->save();

        // Recovery code berhasil pertama kali
        $this->withSession([
            'mfa_pending_user_id' => $superAdmin->id,
            'mfa_pending_expires_at' => now()->addMinutes(5)->timestamp,
        ])->post(route('mfa.challenge.verify'), [
            'code' => $recovery['plain'][0],
        ])->assertRedirect(route('superadmin.dashboard'));

        $this->assertCount(3, (array) $superAdmin->fresh()->mfa_recovery_codes);

        // Logout lalu coba replay recovery code yang sama -> harus ditolak
        $this->post(route('logout'));
        $this->withSession([
            'mfa_pending_user_id' => $superAdmin->id,
            'mfa_pending_expires_at' => now()->addMinutes(5)->timestamp,
        ])->post(route('mfa.challenge.verify'), [
            'code' => $recovery['plain'][0],
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_3_billing_verify_prevents_double_extension_and_invalid_state_transitions(): void
    {
        Storage::fake('local');
        config(['simantap.multi_tenant_enabled' => true]);

        $totp = app(TotpService::class);
        $superAdmin = User::factory()->create([
            'tenant_id' => null,
            'peran' => 'super_admin',
            'aktif' => true,
        ]);
        $superAdmin->forceFill([
            'mfa_secret' => $totp->generateSecret(),
            'mfa_confirmed_at' => now(),
        ])->save();

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40351001',
            'nama_sekolah' => 'SDN Billing Test',
            'subdomain' => 'sdnbilling',
            'aktif' => true,
            'tgl_kedaluwarsa' => now()->startOfDay()->addDays(10)->toDateString(),
        ]);

        $admin = User::factory()->admin()->create([
            'tenant_id' => $tenant->id,
            'aktif' => true,
        ]);

        $invoice = TenantInvoice::forceCreate([
            'tenant_id' => $tenant->id,
            'nomor_invoice' => 'INV-TEST-001',
            'judul' => 'Perpanjangan 6 Bulan',
            'paket' => 'pro',
            'durasi_bulan' => 6,
            'nominal' => 1800000,
            'status' => 'unpaid',
            'tgl_terbit' => now()->toDateString(),
            'tgl_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'created_by' => $superAdmin->id,
        ]);

        // Unggah bukti pertama & kedua -> bukti pertama harus terhapus
        TenantContext::set($tenant->id);
        $this->actingAs($admin)->post(route('admin.tagihan.upload-proof', $invoice->uuid), [
            'metode_bayar' => 'Transfer Bank',
            'pengirim_nama' => 'Bendahara BOS',
            'bukti_bayar' => UploadedFile::fake()->create('bukti1.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('success');

        $firstPath = (string) $invoice->fresh()->bukti_bayar_path;
        Storage::disk('local')->assertExists($firstPath);

        $this->actingAs($admin)->post(route('admin.tagihan.upload-proof', $invoice->uuid), [
            'metode_bayar' => 'Transfer Bank',
            'pengirim_nama' => 'Bendahara BOS',
            'bukti_bayar' => UploadedFile::fake()->create('bukti2.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('success');

        $secondPath = (string) $invoice->fresh()->bukti_bayar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);
        TenantContext::clear();

        // downloadProof wajib attachment + nosniff
        $download = $this->actingAs($superAdmin)->get(route('superadmin.billing.proof', $invoice->uuid));
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));

        // downloadProof menolak path di luar prefix private/bukti-bayar-tenant/
        $invoice->update(['bukti_bayar_path' => '../.env']);
        $this->actingAs($superAdmin)->get(route('superadmin.billing.proof', $invoice->uuid))
            ->assertNotFound();
        $invoice->update(['bukti_bayar_path' => $secondPath]);

        // Approve pertama -> memperpanjang +6 bulan
        $expectedExpiry = now()->startOfDay()->addDays(10)->addMonths(6)->toDateString();
        $this->actingAs($superAdmin)->post(route('superadmin.billing.verify', $invoice->uuid), [
            'keputusan' => 'approve',
        ])->assertSessionHas('success');

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame($expectedExpiry, $tenant->fresh()->tgl_kedaluwarsa?->toDateString());

        // Approve kedua -> idempotent, tgl_kedaluwarsa tidak bertambah dua kali
        $this->actingAs($superAdmin)->post(route('superadmin.billing.verify', $invoice->uuid), [
            'keputusan' => 'approve',
        ])->assertSessionHas('info');
        $this->assertSame($expectedExpiry, $tenant->fresh()->tgl_kedaluwarsa?->toDateString());

        // Reject / cancel pada invoice yang sudah paid harus ditolak
        $this->actingAs($superAdmin)->post(route('superadmin.billing.verify', $invoice->uuid), [
            'keputusan' => 'reject',
        ])->assertSessionHas('error');
        $this->assertSame('paid', $invoice->fresh()->status);

        $this->actingAs($superAdmin)->post(route('superadmin.billing.verify', $invoice->uuid), [
            'keputusan' => 'cancel',
        ])->assertSessionHas('error');
        $this->assertSame('paid', $invoice->fresh()->status);

        // Invoice cancelled tidak boleh diunggah bukti atau di-approve
        $cancelledInvoice = TenantInvoice::forceCreate([
            'tenant_id' => $tenant->id,
            'nomor_invoice' => 'INV-TEST-002',
            'judul' => 'Tagihan Batal',
            'paket' => 'standar',
            'durasi_bulan' => 1,
            'nominal' => 150000,
            'status' => 'cancelled',
            'tgl_terbit' => now()->toDateString(),
            'tgl_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'created_by' => $superAdmin->id,
        ]);

        TenantContext::set($tenant->id);
        $this->actingAs($admin)->post(route('admin.tagihan.upload-proof', $cancelledInvoice->uuid), [
            'metode_bayar' => 'Transfer Bank',
            'pengirim_nama' => 'Bendahara BOS',
            'bukti_bayar' => UploadedFile::fake()->create('bukti3.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('error');
        $this->assertSame('cancelled', $cancelledInvoice->fresh()->status);
        TenantContext::clear();

        $this->actingAs($superAdmin)->post(route('superadmin.billing.verify', $cancelledInvoice->uuid), [
            'keputusan' => 'approve',
        ])->assertSessionHas('error');
        $this->assertSame('cancelled', $cancelledInvoice->fresh()->status);
    }

    public function test_4_login_does_not_leak_pending_admin_from_another_tenant(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'app.url' => 'https://simantap.sch.id',
        ]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40352001',
            'nama_sekolah' => 'SDN Alpha',
            'subdomain' => 'alpha',
            'aktif' => true,
        ]);

        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40352002',
            'nama_sekolah' => 'SDN Rahasia Beta',
            'subdomain' => 'beta',
            'aktif' => false,
        ]);

        User::factory()->admin()->create([
            'tenant_id' => $tenantB->id,
            'nama_pengguna' => 'admin.pending.beta',
            'aktif' => false,
            'kata_sandi' => Hash::make('RahasiaBeta123!'),
        ]);

        // Login dari subdomain Tenant A memakai kredensial pending admin Tenant B -> tidak boleh bocor nama sekolah / UUID
        $responseCross = $this->post('https://alpha.simantap.sch.id/login', [
            'nama_pengguna' => 'admin.pending.beta',
            'kata_sandi' => 'RahasiaBeta123!',
        ]);
        $responseCross->assertSessionMissing('pending_tenant_uuid');
        $responseCross->assertSessionMissing('pending_school_name');
        $responseCross->assertSessionHasErrors('nama_pengguna');
        $this->assertStringNotContainsString(
            'SDN Rahasia Beta',
            (string) session('errors')->first('nama_pengguna')
        );

        // Di domain pusat (tanpa konteks tenant sekolah lain), pesan status pending tetap bekerja bagi operator pendaftar
        TenantContext::clear();
        $responseCentral = $this->post('https://simantap.sch.id/login', [
            'nama_pengguna' => 'admin.pending.beta',
            'kata_sandi' => 'RahasiaBeta123!',
        ]);
        $responseCentral->assertSessionHas('pending_tenant_uuid', $tenantB->uuid);
        $responseCentral->assertSessionHas('pending_school_name', 'SDN Rahasia Beta');
    }

    public function test_5_admin_dapodik_import_rejects_oversized_siswa_array(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create([
            'tenant_id' => null,
            'aktif' => true,
        ]);

        $oversizedSiswa = array_fill(0, 2001, [
            'nama' => 'Siswa Uji',
            'nisn' => '0012345678',
            'jenis_kelamin' => 'L',
            'kelas' => '1.A',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.dapodik.import'), [
                'sekolah' => [
                    'npsn' => '40353001',
                    'nama' => 'SDN Uji',
                ],
                'siswa' => $oversizedSiswa,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        Queue::assertNothingPushed();
    }

    public function test_6_erapor_xsp_archive_blocks_aggregate_zip_bomb_total_size(): void
    {
        $archive = app(EraporXspArchive::class);
        $key = $archive->keyBinary();

        $tmpZip = tempnam(sys_get_temp_dir(), 'xsp_agg_test_');
        $this->assertNotFalse($tmpZip);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

            for ($i = 1; $i <= 3; $i++) {
                $payload = json_encode([[
                    'tabel' => "tabel_uji_{$i}",
                    'data' => [['padding' => str_repeat('A', 200)]],
                ]], JSON_THROW_ON_ERROR);
                $zip->addFromString("bcke_uji_{$i}.enc", $archive->encryptEntry($payload, $key));
            }
            $zip->close();

            // Dengan batas normal, ekstraksi sukses
            $tables = $archive->extractTablesFromXsp($tmpZip, $key);
            $this->assertCount(3, $tables);

            // Dengan batas agregat kecil (di bawah total gabungan 3 entri), wajib ditolak
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('batas aman agregat');
            $archive->extractTablesFromXsp($tmpZip, $key, 300);
        } finally {
            if (is_file($tmpZip)) {
                @unlink($tmpZip);
            }
        }
    }

    public function test_7_nilai_erapor_audit_uses_keyed_hmac_and_rejects_plain_sha256_forgery(): void
    {
        config(['simantap.audit_accept_legacy_sha256' => false]);

        $guru = User::factory()->guru()->create(['aktif' => true]);
        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'HMAC-'.$guru->id,
            'nama_peserta_didik' => 'Siswa HMAC',
            'kelas' => '6.A',
            'jenis_kelamin' => 'L',
        ]);

        $nilai = NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2025/2026',
            'nilai_akhir' => 82,
            'predikat' => 'B',
        ]);

        $audit = NilaiErapotAudit::firstOrFail();
        $this->assertSame(64, strlen($audit->hash));

        // Simulasi pihak dengan akses tulis DB langsung yang memalsukan snapshot & menghitung ulang plain SHA-256 tanpa kunci
        $forgedSnapshot = $audit->snapshot;
        $forgedSnapshot['nilai_akhir'] = '99.00';

        $forgedPayload = [
            'aksi' => $audit->aksi,
            'dicatat_at' => $audit->created_at?->format('Y-m-d H:i:s'),
            'guru_id' => $audit->guru_id,
            'nilai_erapor_id' => $audit->nilai_erapor_id,
            'prev_hash' => $audit->prev_hash,
            'siswa_id' => $audit->siswa_id,
            'snapshot' => $forgedSnapshot,
            'status_baru' => $audit->status_baru,
            'status_lama' => $audit->status_lama,
        ];
        ksort($forgedPayload['snapshot']);
        ksort($forgedPayload);

        $plainSha256 = hash('sha256', json_encode(
            $forgedPayload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        ));

        $this->assertNotSame($plainSha256, $audit->hash);

        DB::table('nilai_erapor_audit_logs')->where('id', $audit->id)->update([
            'snapshot' => json_encode($forgedSnapshot, JSON_UNESCAPED_UNICODE),
            'hash' => $plainSha256,
        ]);

        $service = app(NilaiErapotAuditService::class);

        // Mode default (ketat HMAC): pemalsuan plain SHA-256 wajib terdeteksi
        $strict = $service->verifikasi($nilai->id);
        $this->assertFalse($strict['ok']);
        $this->assertSame('hash_tidak_cocok', $strict['masalah'][0]['jenis']);

        // Mode opt-in eksplisit untuk arsip pra-upgrade: tetap dapat diverifikasi bila diminta
        $legacy = $service->verifikasi($nilai->id, null, true);
        $this->assertTrue($legacy['ok']);
    }

    public function test_8_guru_materi_rejects_non_http_url_schemes_and_oversized_text(): void
    {
        $guru = User::factory()->guru()->create(['aktif' => true]);

        // Skema non-HTTP (ftp://) ditolak
        $this->actingAs($guru)->post(route('guru.materi.store'), [
            'judul' => 'Materi Uji',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.A',
            'tanggal' => now()->toDateString(),
            'tujuan' => 'Tujuan belajar',
            'konten' => 'Isi materi belajar',
            'tautan' => 'ftp://example.com/file.pdf',
        ])->assertSessionHasErrors('tautan');

        // Tujuan terlalu panjang (> 5000 karakter) ditolak
        $this->actingAs($guru)->post(route('guru.materi.store'), [
            'judul' => 'Materi Uji Panjang',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.A',
            'tanggal' => now()->toDateString(),
            'tujuan' => str_repeat('a', 5001),
            'konten' => 'Isi materi belajar',
            'tautan' => 'https://belajar.id/materi',
        ])->assertSessionHasErrors('tujuan');

        // URL https valid & panjang wajar berhasil
        $this->actingAs($guru)->post(route('guru.materi.store'), [
            'judul' => 'Materi Uji Valid',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.A',
            'tanggal' => now()->toDateString(),
            'tujuan' => 'Memahami pecahan desimal',
            'konten' => 'Materi lengkap pecahan desimal',
            'tautan' => 'https://belajar.id/materi',
        ])->assertRedirect(route('guru.materi.index'));
    }

    public function test_9_elearning_file_service_blocks_paths_outside_elearning_prefix(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/rahasia.txt', 'secret');
        Storage::disk('local')->put('elearning/tenant-1/materi/2026/12/ok.txt', 'materi');

        $service = app(ElearningFileService::class);

        // Path valid di bawah elearning/ dapat diunduh
        $response = $service->download('elearning/tenant-1/materi/2026/12/ok.txt', 'ok.txt');
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        // deleteQuietly tidak boleh menghapus file di luar prefix elearning/
        $service->deleteQuietly('private/rahasia.txt');
        $service->deleteQuietly('elearning/../private/rahasia.txt');
        Storage::disk('local')->assertExists('private/rahasia.txt');

        // download wajib menolak path traversal / di luar prefix elearning/ dengan 404
        try {
            $service->download('private/rahasia.txt');
            $this->fail('Seharusnya memicu 404 untuk path di luar prefix elearning/.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }

        try {
            $service->download('elearning/../private/rahasia.txt');
            $this->fail('Seharusnya memicu 404 untuk path traversal.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }
    }

    public function test_10_dompdf_config_is_explicitly_hardened(): void
    {
        $this->assertFileExists(config_path('dompdf.php'));
        $this->assertFalse(config('dompdf.options.enable_php'));
        $this->assertFalse(config('dompdf.options.enable_javascript'));
        $this->assertFalse(config('dompdf.options.enable_remote'));

        $protocols = array_keys((array) config('dompdf.options.allowed_protocols', []));
        $this->assertNotContains('http://', $protocols);
        $this->assertNotContains('https://', $protocols);
    }

    public function test_11_guru_catatan_does_not_leak_cross_tenant_siswa_id_existence(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40354001',
            'nama_sekolah' => 'SDN Catatan A',
            'subdomain' => 'catatana',
            'aktif' => true,
        ]);

        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40354002',
            'nama_sekolah' => 'SDN Catatan B',
            'subdomain' => 'catatanb',
            'aktif' => true,
        ]);

        $guruA = User::factory()->guru()->create([
            'tenant_id' => $tenantA->id,
            'aktif' => true,
        ]);

        $guruB = User::factory()->guru()->create([
            'tenant_id' => $tenantB->id,
            'aktif' => true,
        ]);

        TenantContext::set($tenantB->id);
        $siswaB = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantB->id,
            'guru_id' => $guruB->id,
            'nama_guru' => $guruB->nama_lengkap,
            'nis' => 'CTN-B-1',
            'nama_peserta_didik' => 'Siswa Sekolah B',
            'kelas' => '5.A',
            'jenis_kelamin' => 'P',
        ]);

        // Dari Tenant A, ID siswa Tenant B dan ID yang tidak ada sama sekali harus menghasilkan pesan error identik
        TenantContext::set($tenantA->id);

        $this->actingAs($guruA)->post(route('guru.catatan.store'), [
            'siswa_id' => $siswaB->id,
            'tanggal' => now()->toDateString(),
            'jenis' => 'umum',
            'catatan' => 'Catatan lintas sekolah',
        ])->assertSessionHasErrors('siswa_id');
        $errorCrossTenant = (string) session('errors')->first('siswa_id');

        $this->actingAs($guruA)->post(route('guru.catatan.store'), [
            'siswa_id' => 99999999,
            'tanggal' => now()->toDateString(),
            'jenis' => 'umum',
            'catatan' => 'Catatan ID acak',
        ])->assertSessionHasErrors('siswa_id');
        $errorNonExistent = (string) session('errors')->first('siswa_id');

        $this->assertSame($errorNonExistent, $errorCrossTenant);
        $this->assertSame('Siswa aktif tidak ditemukan.', $errorCrossTenant);
    }
}
