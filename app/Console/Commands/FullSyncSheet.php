<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenants;
use App\Models\Aktivitas;
use App\Models\Catatan;
use App\Models\Dimensi;
use App\Models\HasilKuis;
use App\Models\Kebiasaan;
use App\Models\Kehadiran;
use App\Models\Kuis;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\PengaturanGuru;
use App\Models\RingkasanGuru;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\GoogleSheetsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FullSyncSheet extends Command
{
    use RunsForTenants;

    /**
     * Allowlist key `sekolah_settings.pengaturan` yang aman diekspor ke tab
     * SEKOLAH. Jangan menambah key token/secret/password/api_key/encrypted ke
     * daftar ini; `app_settings` sengaja tidak diekspor karena merupakan bag
     * key-value bebas yang dapat memuat konfigurasi sensitif di kemudian hari.
     *
     * @var list<string>
     */
    private const PENGATURAN_EKSPOR = [
        'forum_pengumuman',
        'gemini_daily_quota',
        'gemini_model',
        'jabatan_guru',
        'jabatan_kepala_sekolah',
        'jabatan_operator',
        'kunci_input_rapor_global',
        'logo_pemda',
        'logo_sekolah',
        'modul',
        'nama_operator',
        'nip_guru',
        'nip_kepala_sekolah',
        'nip_kepsek',
        'pm_mode_kolaboratif',
        'presensi_mesin_auto_akun',
        'presensi_mesin_default_peran',
        'presensi_mesin_engine',
        'rapor',
        'tampilan_rapor',
        'teknik_penilaian',
        'transkrip',
    ];

    protected $signature = 'sheets:full-sync
                            {--tenant= : ID sekolah yang akan disinkronkan}
                            {--all-tenants : Proses semua sekolah aktif (wajib di mode multi-sekolah bila --tenant tidak diisi)}
                            {--force : Lewati konfirmasi sebelum menghapus dan menulis ulang tab}';

    protected $description = 'Full sync semua data SIMANTAP ke Google Sheets (14 tabel sesuai GAS v4.2)';

    public function handle(GoogleSheetsService $service): int
    {
        $tenantOption = $this->option('tenant');
        $allTenants = (bool) $this->option('all-tenants');

        if ($tenantOption !== null && $allTenants) {
            $this->error('Pilih salah satu: --tenant=<id> atau --all-tenants.');

            return self::FAILURE;
        }

        $tenantId = null;
        if ($tenantOption !== null) {
            $nilai = trim((string) $tenantOption);
            if ($nilai === '' || ! ctype_digit($nilai) || (int) $nilai < 1) {
                $this->error('Opsi --tenant harus berupa ID sekolah numerik yang valid.');

                return self::FAILURE;
            }
            $tenantId = (int) $nilai;
        }

        $multiTenant = (bool) config('simantap.multi_tenant_enabled', false)
            || (Schema::hasTable('tenants') && Tenant::hasAnyTenant());

        if ($multiTenant && $tenantId === null && ! $allTenants) {
            $this->error('Mode multi-sekolah: tentukan --tenant=<id> atau --all-tenants secara eksplisit.');

            return self::FAILURE;
        }

        if ($tenantId !== null) {
            $tenantAktif = Schema::hasTable('tenants')
                && Tenant::query()->whereKey($tenantId)->where('aktif', true)->exists();

            if (! $tenantAktif) {
                $this->error("Sekolah #{$tenantId} tidak ditemukan atau tidak aktif.");

                return self::FAILURE;
            }
        }

        return $this->runForTenants(
            fn (?int $targetTenantId): bool => $this->sinkronkanSekolah($service, $targetTenantId),
            $tenantId,
        );
    }

    private function sinkronkanSekolah(GoogleSheetsService $service, ?int $tenantId): bool
    {
        if (TenantContext::id() !== $tenantId) {
            $this->error('Konteks sekolah aktif tidak sesuai dengan target sinkronisasi.');

            return false;
        }

        $settings = SekolahSettings::first();
        if (! $settings) {
            $this->error('Pengaturan sekolah belum ada.');

            return false;
        }

        $settingsTenantId = $settings->tenant_id !== null ? (int) $settings->tenant_id : null;
        if ($settingsTenantId !== $tenantId) {
            $this->error('Pengaturan sekolah tidak cocok dengan sekolah yang sedang diproses.');

            return false;
        }

        $googleSheet = is_array($settings->pengaturan) ? ($settings->pengaturan['google_sheet'] ?? null) : null;
        if (! is_array($googleSheet) || empty($googleSheet['terhubung']) || empty($googleSheet['spreadsheet_id'])) {
            $this->error('Google Sheets belum terhubung.');

            return false;
        }

        $spreadsheetId = trim((string) $googleSheet['spreadsheet_id']);
        if ($spreadsheetId === '' || preg_match('/^[A-Za-z0-9_-]+$/', $spreadsheetId) !== 1) {
            $this->error('Spreadsheet ID Google Sheets tidak valid.');

            return false;
        }

        $labelSekolah = $tenantId !== null ? "Sekolah #{$tenantId}" : 'Sekolah tunggal';
        $namaSekolah = trim((string) ($settings->nama_sekolah ?? '')) ?: 'tanpa nama';

        $this->info("Target sinkronisasi: {$labelSekolah} — {$namaSekolah}");
        $this->info("Spreadsheet ID: {$spreadsheetId}");
        $this->warn('Isi tab data mulai baris 2 akan dihapus lalu ditulis ulang.');

        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->error('Konfirmasi diperlukan pada mode non-interaktif. Jalankan ulang dengan --force setelah memverifikasi target.');

                return false;
            }

            if (! $this->confirm("Lanjutkan full sync ke spreadsheet {$spreadsheetId}?", false)) {
                $this->warn('Full sync dibatalkan.');

                return true;
            }
        }

        Log::info('Full sync Google Sheets dimulai', [
            'tenant_id' => $tenantId,
            'spreadsheet_id' => $spreadsheetId,
        ]);

        $this->info('Memulai full sync ke Google Sheets (14 tabel)...');
        $this->newLine();

        $guruScope = fn ($query) => $query->forSchool();
        $totalRecords = 0;

        // 1. PENGGUNA
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'pengguna', fn () => User::forSchool()->get());

        // 2. SISWA
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'siswa', fn () => Siswa::with(['guru' => $guruScope])->get());

        // 3. NILAI
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'nilai', fn () => Nilai::with(['siswa', 'guru' => $guruScope])->get());

        // 4. KEHADIRAN
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'kehadiran', fn () => Kehadiran::with(['siswa', 'guru' => $guruScope])->get());

        // 5. MATERI
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'materi', fn () => Materi::with(['guru' => $guruScope])->get());

        // 6. KUIS
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'kuis', fn () => Kuis::with(['guru' => $guruScope])->get());

        // 7. HASIL KUIS
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'hasil_kuis', fn () => HasilKuis::with(['siswa', 'kuis', 'guru' => $guruScope])->get());

        // 8. CATATAN
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'catatan', fn () => Catatan::with(['siswa', 'guru' => $guruScope])->get());

        // 9. DIMENSI
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'dimensi', fn () => Dimensi::with(['siswa', 'guru' => $guruScope])->get());

        // 10. 7 KEBIASAAN
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'kebiasaan', fn () => Kebiasaan::with('siswa')->get());

        // 11. PENGATURAN GURU
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'pengaturan', fn () => PengaturanGuru::forSchool()->with(['guru' => $guruScope])->get());

        // 12. SEKOLAH (key-value store)
        $totalRecords += $this->syncSekolah($service, $spreadsheetId, $settings);

        // 13. RINGKASAN GURU
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'ringkasan', fn () => RingkasanGuru::with(['guru' => $guruScope])->get());

        // 14. AKTIVITAS
        $totalRecords += $this->syncTable($service, $spreadsheetId, 'aktivitas', fn () => Aktivitas::with(['guru' => $guruScope])->get());

        $this->newLine();
        Log::info('Full sync Google Sheets selesai', [
            'tenant_id' => $tenantId,
            'spreadsheet_id' => $spreadsheetId,
            'total_records' => $totalRecords,
        ]);
        $this->info("Full sync selesai! Total: {$totalRecords} data ke 14 sheet.");

        return true;
    }

    protected function syncTable(GoogleSheetsService $service, string $spreadsheetId, string $type, callable $query): int
    {
        $tabName = config("google.sheet_tabs.{$type}");
        $headers = config("google.headers.{$type}");

        if (! is_string($tabName) || $tabName === '' || ! is_array($headers)) {
            throw new \RuntimeException("Konfigurasi tab Google Sheets untuk tipe {$type} tidak valid.");
        }

        // Bangun seluruh baris lebih dulu agar kegagalan buildRow tidak
        // pernah terjadi setelah tab dikosongkan.
        $data = $query();
        $rows = $data->map(fn ($model) => $service->buildRow($type, $model))->values()->all();

        $this->info("Syncing {$tabName} (".count($rows).' records)...');

        $service->replaceSheetRows($spreadsheetId, $tabName, $headers, $rows);

        $this->info("  ✓ {$tabName}: ".count($rows).' data ter-sync');

        return count($rows);
    }

    protected function syncSekolah(GoogleSheetsService $service, string $spreadsheetId, SekolahSettings $settings): int
    {
        $tabName = config('google.sheet_tabs.sekolah');
        $headers = config('google.headers.sekolah');

        if (! is_string($tabName) || $tabName === '' || ! is_array($headers)) {
            throw new \RuntimeException('Konfigurasi tab Google Sheets untuk tipe sekolah tidak valid.');
        }

        $this->info("Syncing {$tabName}...");

        $rows = $this->barisSekolah($settings);
        $service->replaceSheetRows($spreadsheetId, $tabName, $headers, $rows);

        $this->info("  ✓ {$tabName}: ".count($rows).' data ter-sync');

        return count($rows);
    }

    /**
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function barisSekolah(SekolahSettings $settings): array
    {
        $rows = [];

        $fields = [
            'nama_sekolah' => 'Nama Sekolah',
            'npsn' => 'NPSN',
            'alamat' => 'Alamat',
            'kecamatan' => 'Kecamatan',
            'kota' => 'Kota/Kabupaten',
            'provinsi' => 'Provinsi',
            'kode_pos' => 'Kode Pos',
            'telepon' => 'Telepon',
            'email' => 'Email',
            'website' => 'Website',
            'kepala_sekolah' => 'Kepala Sekolah',
            'status' => 'Status',
            'jenis_sekolah' => 'Jenis Sekolah',
            'jenjang' => 'Jenjang',
            'akreditasi' => 'Akreditasi',
        ];

        foreach ($fields as $dbField => $label) {
            $rows[] = ['Pengaturan', $label, $settings->$dbField ?? ''];
        }

        $pengaturan = is_array($settings->pengaturan) ? $settings->pengaturan : [];

        foreach (self::PENGATURAN_EKSPOR as $key) {
            if (! array_key_exists($key, $pengaturan)) {
                continue;
            }

            $nilai = $this->nilaiPengaturanAman($key, $pengaturan[$key]);
            if ($nilai === null) {
                continue;
            }

            $rows[] = [
                'Pengaturan',
                $key,
                is_array($nilai) ? json_encode($nilai, JSON_UNESCAPED_UNICODE) : $nilai,
            ];
        }

        return $rows;
    }

    private function nilaiPengaturanAman(string $key, mixed $value): mixed
    {
        if ($this->kunciPengaturanSensitif($key)) {
            return null;
        }

        if (is_array($value)) {
            $bersih = [];
            foreach ($value as $subKey => $subValue) {
                $subKeyString = (string) $subKey;
                if ($this->kunciPengaturanSensitif($subKeyString)) {
                    continue;
                }
                $subNilai = $this->nilaiPengaturanAman($subKeyString, $subValue);
                if ($subNilai !== null) {
                    $bersih[$subKey] = $subNilai;
                }
            }

            return $bersih;
        }

        if (is_string($value) && $this->terlihatTerenkripsi($value)) {
            return null;
        }

        return $value;
    }

    private function kunciPengaturanSensitif(string $key): bool
    {
        return preg_match(
            '/(^|_)(token|secret|rahasia|password|sandi|api_?key|apikey|private_?key|credential|authorization|cookie|session|mfa|otp|recovery|encrypted|enkripsi)(_|$)/i',
            $key
        ) === 1;
    }

    private function terlihatTerenkripsi(string $value): bool
    {
        $trimmed = trim($value);
        if (strlen($trimmed) < 40 || preg_match('/^[A-Za-z0-9+\/=]+$/', $trimmed) !== 1) {
            return false;
        }

        $decoded = base64_decode($trimmed, true);
        if ($decoded === false) {
            return false;
        }

        $payload = json_decode($decoded, true);

        return is_array($payload) && isset($payload['iv'], $payload['value'], $payload['mac']);
    }
}
