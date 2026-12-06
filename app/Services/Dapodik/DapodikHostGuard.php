<?php

namespace App\Services\Dapodik;

use App\Modules\Tenant\Support\TenantMode;
use RuntimeException;

/**
 * Penjaga host Dapodik (anti-SSRF): validasi nama host/alamat IP,
 * penyaringan header CF-Access, dan peminjaman (pinning) hasil
 * resolusi DNS untuk CURLOPT_RESOLVE. Dipisah dari DapodikClient
 * agar kelas klien tetap ringkas; DapodikClient mendelegasikan
 * ke kelas ini melalui wrapper publiknya.
 */
class DapodikHostGuard
{
    public static function validateHostSafety(string $host, bool $multiSchool = false): ?string
    {
        $normalized = strtolower(trim($host));
        if ($normalized === '' || ! preg_match('/^[a-z0-9.-]+$/', $normalized)) {
            return 'Host Dapodik harus berupa nama host atau alamat IP yang valid.';
        }

        $metadataHosts = [
            'metadata.google.internal',
            'metadata.goog',
            'instance-data',
            '100.100.100.200',
        ];
        if (in_array($normalized, $metadataHosts, true)) {
            return 'Host metadata cloud tidak diizinkan.';
        }

        $ips = filter_var($normalized, FILTER_VALIDATE_IP) !== false
            ? [$normalized]
            : ((function () use ($normalized): array {
                if (app()->runningUnitTests()) {
                    return [];
                }
                $resolved = @gethostbynamel($normalized);

                return is_array($resolved) ? $resolved : [];
            })());

        foreach ($ips as $ip) {
            if (self::isLinkLocalOrUnspecifiedIp($ip)) {
                return 'Alamat IP link-local/metadata tidak diizinkan sebagai host Dapodik.';
            }
            if ($multiSchool && ! config('dapodik.allow_private_host', false)
                && (self::isLoopbackIp($ip) || self::isPrivateIp($ip))) {
                return 'Alamat loopback/IP privat tidak diizinkan sebagai host Dapodik pada mode multi-sekolah.';
            }
        }

        if ($multiSchool && ! config('dapodik.allow_private_host', false)) {
            if ($normalized === 'localhost' || str_ends_with($normalized, '.localhost') || $normalized === 'localhost.localdomain') {
                return 'Host localhost tidak diizinkan sebagai host Dapodik pada mode multi-sekolah.';
            }
        }

        return null;
    }

    private static function isLinkLocalOrUnspecifiedIp(string $ip): bool
    {
        $long = ip2long($ip);
        if ($long === false) {
            return false;
        }
        $unsigned = (int) sprintf('%u', $long);

        // 0.0.0.0/8 and 169.254.0.0/16 (cloud metadata)
        return ($unsigned & 0xFF000000) === 0x00000000
            || ($unsigned & 0xFFFF0000) === 0xA9FE0000;
    }

    private static function isLoopbackIp(string $ip): bool
    {
        $long = ip2long($ip);
        if ($long === false) {
            return $ip === '::1';
        }
        $unsigned = (int) sprintf('%u', $long);

        // 127.0.0.0/8
        return ($unsigned & 0xFF000000) === 0x7F000000;
    }

    /**
     * RFC1918 (10/8, 172.16/12, 192.168/16) dan IPv6 ULA/link-local.
     * Server SaaS tidak boleh diarahkan ke jaringan privat milik
     * penyewa (potensi SSRF ke layanan internal operator).
     */
    private static function isPrivateIp(string $ip): bool
    {
        if (str_contains($ip, ':')) {
            $lower = strtolower($ip);

            return $lower === '::1'
                || str_starts_with($lower, 'fe8') || str_starts_with($lower, 'fe9')
                || str_starts_with($lower, 'fea') || str_starts_with($lower, 'feb')
                || str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd');
        }

        $long = ip2long($ip);
        if ($long === false) {
            return false;
        }
        $unsigned = (int) sprintf('%u', $long);

        return (($unsigned & 0xFF000000) === 0x0A000000)       // 10.0.0.0/8
            || (($unsigned & 0xFFF00000) === 0xAC100000)       // 172.16.0.0/12
            || (($unsigned & 0xFFFF0000) === 0xC0A80000);      // 192.168.0.0/16
    }

    /**
     * Saring header CF Access dari konfigurasi: nama header harus token
     * HTTP yang valid dan tidak boleh menimpa header inti permintaan
     * (Authorization/Host/Content-*).
     *
     * @return array<string, string>
     */
    public static function sanitizeCfAccess(array $cfAccess): array
    {
        $blocked = ['authorization', 'host', 'content-type', 'content-length'];
        $clean = [];

        foreach ($cfAccess as $key => $value) {
            $key = trim((string) $key);
            if (! preg_match('/^[A-Za-z0-9-]+$/', $key)) {
                continue;
            }
            if (in_array(strtolower($key), $blocked, true)) {
                continue;
            }
            $clean[$key] = (string) $value;
        }

        return $clean;
    }

    /**
     * Resolusi DNS host SATU KALI untuk dipin ke koneksi (CURLOPT_RESOLVE).
     * Semua IP hasil resolusi divalidasi ulang terhadap aturan yang sama
     * dengan validateHostSafety(), sehingga serangan DNS-rebinding
     * (validasi lolos, koneksi mengarah ke IP lain) tidak dapat menembus.
     */
    public static function resolvePinnedIpFor(string $host): ?string
    {
        $host = strtolower(trim($host));

        if (filter_var($host, FILTER_VALIDATE_IP) !== false || app()->runningUnitTests()) {
            return null;
        }

        $ips = @gethostbynamel($host);
        if (! is_array($ips) || $ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            $error = self::validateHostSafety((string) $ip, TenantMode::isMultiSchool());
            if ($error !== null) {
                throw new RuntimeException($error);
            }
        }

        return (string) $ips[0];
    }
}
