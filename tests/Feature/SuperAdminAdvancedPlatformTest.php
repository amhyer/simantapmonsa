<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\PembelajaranMendalam\HariLibur;
use App\Models\TanggalRapor;
use App\Models\TenantInvoice;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\PembelajaranMendalam\GeminiPembelajaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuperAdminAdvancedPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_alur_tagihan_spj_bos_dua_arah_dan_isolasi_antar_sekolah(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $sekolahA = Tenant::create([
            'npsn' => '40301111',
            'nama_sekolah' => 'SDN Percontohan A',
            'subdomain' => 'sdn-contoh-a',
            'paket' => 'standar',
            'tgl_kedaluwarsa' => now()->addDays(5)->toDateString(),
            'aktif' => true,
        ]);
        $sekolahB = Tenant::create([
            'npsn' => '40302222',
            'nama_sekolah' => 'SDN Percontohan B',
            'subdomain' => 'sdn-contoh-b',
            'paket' => 'standar',
            'aktif' => true,
        ]);

        $adminA = User::factory()->admin()->create(['tenant_id' => $sekolahA->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $sekolahB->id]);

        // 1. Super Admin menerbitkan invoice untuk Sekolah A
        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.store'), [
                'tenant_id' => $sekolahA->id,
                'judul' => 'Langganan Tahunan SPJ BOS 2026',
                'paket' => 'pro',
                'durasi_bulan' => 12,
                'nominal' => 3600000,
                'kirim_notifikasi' => '1',
            ])
            ->assertRedirect();

        $invoice = TenantInvoice::where('tenant_id', $sekolahA->id)->firstOrFail();
        $this->assertSame('unpaid', $invoice->status);

        // 2. Sekolah B dilarang mengakses PDF / unggah bukti milik Sekolah A (isolasi ketat).
        // TenantInvoice kini ter-scope BelongsToTenant: invoice sekolah lain
        // tidak terlihat sama sekali sehingga responsnya 404, bukan 403.
        $this->actingAs($adminB)
            ->get(route('admin.tagihan.pdf', $invoice->uuid))
            ->assertNotFound();

        // 3. Admin Sekolah A melihat tagihan, mengunduh PDF Invoice SPJ, & mengunggah bukti transfer
        $this->actingAs($adminA)
            ->get(route('admin.tagihan.index'))
            ->assertOk()
            ->assertSee($invoice->nomor_invoice);

        $pdfRes = $this->actingAs($adminA)
            ->get(route('admin.tagihan.pdf', $invoice->uuid))
            ->assertOk();
        $this->assertStringContainsString('pdf', strtolower((string) $pdfRes->headers->get('content-type')));

        $this->actingAs($adminA)
            ->post(route('admin.tagihan.upload-proof', $invoice->uuid), [
                'metode_bayar' => 'Transfer Bank Sulselbar BOS',
                'pengirim_nama' => 'Bendahara BOS SDN A',
                'bukti_bayar' => UploadedFile::fake()->create('bukti-bos.pdf', 120, 'application/pdf'),
                'catatan_sekolah' => 'Lunas Tahap 1',
            ])
            ->assertRedirect();

        $this->assertSame('waiting_verification', $invoice->fresh()->status);

        // 4. Super Admin memverifikasi LUNAS -> masa aktif sekolah otomatis bertambah +12 bulan & paket naik ke Pro
        $oldExpiry = $sekolahA->tgl_kedaluwarsa->copy();
        $this->actingAs($superAdmin)
            ->post(route('superadmin.billing.verify', $invoice->uuid), [
                'keputusan' => 'approve',
                'catatan_superadmin' => 'Dana BOS sudah masuk rekening pusat',
            ])
            ->assertRedirect();

        $invoice->refresh();
        $sekolahA->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('pro', $sekolahA->paket);
        $this->assertSame($oldExpiry->addMonths(12)->toDateString(), $sekolahA->tgl_kedaluwarsa->toDateString());
    }

    public function test_penegakan_feature_flags_distribusi_referensi_dan_pengaturan_global(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolah = Tenant::create([
            'npsn' => '40303333',
            'nama_sekolah' => 'SDN Uji Fitur',
            'subdomain' => 'sdn-uji-fitur',
            'paket' => 'standar',
            'aktif' => true,
        ]);
        $admin = User::factory()->admin()->create(['tenant_id' => $sekolah->id]);
        $guru = User::factory()->guru()->create(['tenant_id' => $sekolah->id]);

        // 1. Matikan modul presensi, erapor, dan ai pada sekolah ini
        $this->actingAs($superAdmin)
            ->put(route('superadmin.tenants.features.update', $sekolah->uuid), [
                'feat_cbt' => '1',
                // feat_erapor, feat_presensi, feat_ai tidak dicentang -> false
            ])
            ->assertRedirect();

        // Rute presensi dan erapor terkunci 403 bagi Admin Sekolah & Guru
        $this->actingAs($admin)->get(route('admin.presensi.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.penilaian.status'))->assertForbidden();
        $this->actingAs($guru)->get(route('presensi.pegawai.index'))->assertForbidden();

        // 2. Pengaturan Global Platform: Banner Maintenance + Rekening SPJ + Kunci AI Gemini Pusat Terenkripsi
        $this->actingAs($superAdmin)
            ->put(route('superadmin.settings.update'), [
                'maintenance_banner_active' => '1',
                'maintenance_banner_level' => 'warning',
                'maintenance_banner_message' => 'Pemeliharaan server malam ini pukul 22.00 WITA.',
                'billing_instansi' => 'UPT Layanan Digital Pendidikan',
                'billing_npwp' => '01.999.888.7-801.000',
                'billing_bank_nama' => 'Bank Sulselbar',
                'billing_bank_rekening' => '130-001-777888-9',
                'billing_bank_atas_nama' => 'Bendahara SIMANTAP',
                'billing_kontak_wa' => '0811444555',
                'default_kuota_siswa' => 750,
                'default_kuota_storage_mb' => 4096,
                'default_kuota_ai_harian' => 100,
                'default_trial_days' => 45,
                'gemini_shared_api_key' => 'AIzaSyTestSharedPlatformKey12345',
            ])
            ->assertRedirect();

        // Banner tampil di dasbor Admin Sekolah
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pemeliharaan server malam ini pukul 22.00 WITA.');

        // Saat feat_ai masih mati, GeminiService menolak (api_key dikosongkan); saat feat_ai dinyalakan, kunci pusat terbaca
        $gemini = app(GeminiPembelajaranService::class);
        $this->assertSame('', $gemini->resolveConfig($sekolah->id)['api_key']);

        $this->actingAs($superAdmin)
            ->put(route('superadmin.tenants.features.update', $sekolah->uuid), [
                'feat_erapor' => '1',
                'feat_cbt' => '1',
                'feat_ai' => '1',
                'feat_presensi' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('AIzaSyTestSharedPlatformKey12345', $gemini->resolveConfig($sekolah->id)['api_key']);

        // 3. Distribusi Referensi Pusat ke seluruh sekolah aktif
        $this->actingAs($superAdmin)
            ->post(route('superadmin.references.push-holiday'), [
                'target_scope' => 'all',
                'tahun_ajaran' => '2025/2026',
                'tanggal_mulai' => '2026-06-22',
                'tanggal_selesai' => '2026-07-04',
                'nama' => 'Libur Kenaikan Kelas Dinas',
                'jenis' => 'libur_semester',
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->post(route('superadmin.references.push-subjects'), [
                'target_scope' => 'all',
                'jenjang' => 'SD',
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->post(route('superadmin.references.push-rapor-date'), [
                'target_scope' => 'all',
                'tahun_ajaran' => '2025/2026',
                'semester' => 'genap',
                'tempat' => 'Makassar',
                'tanggal' => '2026-06-20',
            ])
            ->assertRedirect();

        $this->assertTrue(HariLibur::withoutGlobalScopes()->where('tenant_id', $sekolah->id)->where('nama', 'Libur Kenaikan Kelas Dinas')->exists());
        $this->assertGreaterThanOrEqual(9, MataPelajaran::withoutGlobalScopes()->where('tenant_id', $sekolah->id)->count());
        $this->assertTrue(TanggalRapor::withoutGlobalScopes()->where('tenant_id', $sekolah->id)->where('tempat', 'Makassar')->exists());
    }
}
