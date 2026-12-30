<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use App\Support\SchemaTableCache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Mengelola pengaturan global tingkat Platform (Super Admin).
 * Hanya menyimpan array skalar di Cache (sesuai aturan AGENTS.md).
 */
class PlatformSettingService
{
    public const CACHE_KEY = 'platform-global-settings:v1';

    /**
     * @return array<string, string>
     */
    public static function allPlain(): array
    {
        try {
            if (! SchemaTableCache::has('platform_settings')) {
                return [];
            }

            return SchemaTableCache::remember('platform_settings', 'all_plain', function (): array {
                $compute = function (): array {
                    $rows = PlatformSetting::query()
                        ->where('is_encrypted', false)
                        ->pluck('nilai', 'kunci')
                        ->all();

                    $out = [];
                    foreach ($rows as $k => $v) {
                        $out[(string) $k] = (string) ($v ?? '');
                    }

                    return $out;
                };

                return app()->runningUnitTests()
                    ? $compute()
                    : Cache::remember(self::CACHE_KEY, 300, $compute);
            });
        } catch (Throwable) {
            return [];
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::allPlain();

        return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function getEncrypted(string $key): string
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return '';
            }

            $row = PlatformSetting::query()->where('kunci', $key)->first();
            if (! $row || empty($row->nilai)) {
                return '';
            }

            if ($row->is_encrypted) {
                return trim((string) Crypt::decryptString((string) $row->nilai));
            }

            return trim((string) $row->nilai);
        } catch (DecryptException|Throwable) {
            return '';
        }
    }

    /**
     * @param  array<string, string|int|bool|null>  $pairs
     */
    public static function savePlainMany(array $pairs, ?int $userId = null): void
    {
        if (! Schema::hasTable('platform_settings')) {
            return;
        }

        foreach ($pairs as $kunci => $nilai) {
            PlatformSetting::query()->updateOrCreate(
                ['kunci' => (string) $kunci],
                [
                    'nilai' => $nilai === null ? '' : (string) $nilai,
                    'is_encrypted' => false,
                    'updated_by' => $userId,
                ]
            );
        }

        self::forgetCache();
    }

    public static function saveEncrypted(string $kunci, string $plainValue, ?int $userId = null): void
    {
        if (! Schema::hasTable('platform_settings')) {
            return;
        }

        $trimmed = trim($plainValue);
        PlatformSetting::query()->updateOrCreate(
            ['kunci' => $kunci],
            [
                'nilai' => $trimmed !== '' ? Crypt::encryptString($trimmed) : '',
                'is_encrypted' => $trimmed !== '',
                'updated_by' => $userId,
            ]
        );

        self::forgetCache();
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        SchemaTableCache::forget('platform_settings');
    }

    /**
     * @return array{active: bool, message: string, level: string}
     */
    public static function maintenanceBanner(): array
    {
        $all = self::allPlain();
        $active = ($all['maintenance_banner_active'] ?? '0') === '1';
        $message = trim($all['maintenance_banner_message'] ?? '');
        $level = $all['maintenance_banner_level'] ?? 'warning';

        return [
            'active' => $active && $message !== '',
            'message' => $message,
            'level' => in_array($level, ['info', 'warning', 'critical'], true) ? $level : 'warning',
        ];
    }

    /**
     * @return array{bank_nama: string, bank_rekening: string, bank_atas_nama: string, kontak_wa: string, instansi_pengelola: string, npwp_pengelola: string}
     */
    public static function billingInfo(): array
    {
        $all = self::allPlain();

        return [
            'instansi_pengelola' => $all['billing_instansi'] ?? 'Pengelola Layanan Platform SIMANTAP',
            'bank_nama' => $all['billing_bank_nama'] ?? 'Bank Sulselbar / Bank Mandiri',
            'bank_rekening' => $all['billing_bank_rekening'] ?? '130-001-889900-1',
            'bank_atas_nama' => $all['billing_bank_atas_nama'] ?? 'Pengelola Platform SIMANTAP',
            'kontak_wa' => $all['billing_kontak_wa'] ?? '0812-0000-0000',
            'npwp_pengelola' => $all['billing_npwp'] ?? '-',
        ];
    }

    /**
     * @return array{kuota_siswa: int, kuota_storage_mb: int, kuota_ai_harian: int, trial_days: int}
     */
    public static function defaultRegistrationConfig(): array
    {
        $all = self::allPlain();

        return [
            'kuota_siswa' => max(10, (int) ($all['default_kuota_siswa'] ?? 500)),
            'kuota_storage_mb' => max(100, (int) ($all['default_kuota_storage_mb'] ?? 2048)),
            'kuota_ai_harian' => max(10, (int) ($all['default_kuota_ai_harian'] ?? 60)),
            'trial_days' => max(0, (int) ($all['default_trial_days'] ?? 30)),
        ];
    }

    public static function subscriptionGraceDays(): int
    {
        $all = self::allPlain();
        if (array_key_exists('subscription_grace_days', $all) && $all['subscription_grace_days'] !== '') {
            return max(0, min(60, (int) $all['subscription_grace_days']));
        }

        return max(0, min(60, (int) config('simantap.subscription_grace_days', 0)));
    }

    public static function geminiSharedApiKey(): string
    {
        return self::getEncrypted('gemini_shared_api_key');
    }

    /**
     * Kontak bantuan resmi yang ditampilkan secara dinamis di footer publik & halaman legal.
     * Mengabaikan nilai kosong atau nomor placeholder bawaan agar tidak menampilkan tautan palsu.
     *
     * @return array{whatsapp_raw: string, whatsapp_url: string|null, email: string}
     */
    public static function supportContact(): array
    {
        $all = self::allPlain();
        $waRaw = trim((string) ($all['billing_kontak_wa'] ?? ''));
        $email = trim((string) ($all['support_email'] ?? ''));

        $digits = preg_replace('/\D+/', '', $waRaw) ?? '';
        $isPlaceholder = $digits === '' || $digits === '081200000000' || $digits === '6281200000000' || strlen($digits) < 9;

        $waUrl = null;
        if (! $isPlaceholder) {
            $normalized = str_starts_with($digits, '0')
                ? '62'.substr($digits, 1)
                : (str_starts_with($digits, '62') ? $digits : '62'.$digits);
            $waUrl = 'https://wa.me/'.$normalized;
        } else {
            $waRaw = '';
        }

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }

        return [
            'whatsapp_raw' => $waRaw,
            'whatsapp_url' => $waUrl,
            'email' => $email,
        ];
    }
}
