<?php

namespace App\Services\Tenant;

use Closure;

/**
 * Memverifikasi record DNS domain kustom sekolah terhadap host utama platform.
 *
 * Menggunakan resolver yang dapat di-override pada pengujian agar tidak melakukan
 * query jaringan nyata di PHPUnit.
 */
class CustomDomainDnsVerifier
{
    /** @var ?Closure(string, int): array<int, array<string, mixed>> */
    private ?Closure $resolver;

    /**
     * @param  ?Closure(string, int): array<int, array<string, mixed>>  $resolver
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver;
    }

    /**
     * @return array{ok: bool, status: string, message: string, expected_host: string, records: array<int, array{type: string, target: string}>}
     */
    public function verify(string $domain): array
    {
        $cleanDomain = rtrim(strtolower(trim($domain)), '.');
        $expectedHost = $this->expectedCentralHost();

        if ($cleanDomain === '' || ! str_contains($cleanDomain, '.') || filter_var($cleanDomain, FILTER_VALIDATE_IP)) {
            return [
                'ok' => false,
                'status' => 'invalid_domain',
                'message' => 'Format domain kustom tidak valid (harus berupa nama host seperti portal.sekolah.sch.id).',
                'expected_host' => $expectedHost,
                'records' => [],
            ];
        }

        $cnameRecords = $this->queryRecords($cleanDomain, DNS_CNAME);
        $aRecords = $this->queryRecords($cleanDomain, DNS_A);
        $aaaaRecords = $this->queryRecords($cleanDomain, DNS_AAAA);

        $normalizedRecords = [];
        $cnameTargets = [];
        foreach ($cnameRecords as $rec) {
            $target = rtrim(strtolower((string) ($rec['target'] ?? '')), '.');
            if ($target !== '') {
                $normalizedRecords[] = ['type' => 'CNAME', 'target' => $target];
                $cnameTargets[] = $target;
            }
        }

        $domainIps = [];
        foreach ($aRecords as $rec) {
            $ip = trim((string) ($rec['ip'] ?? ''));
            if ($ip !== '') {
                $normalizedRecords[] = ['type' => 'A', 'target' => $ip];
                $domainIps[] = $ip;
            }
        }
        foreach ($aaaaRecords as $rec) {
            $ip = trim((string) ($rec['ipv6'] ?? ''));
            if ($ip !== '') {
                $normalizedRecords[] = ['type' => 'AAAA', 'target' => $ip];
                $domainIps[] = $ip;
            }
        }

        if ($normalizedRecords === []) {
            return [
                'ok' => false,
                'status' => 'not_found',
                'message' => "Belum ditemukan record DNS (CNAME/A/AAAA) untuk {$cleanDomain}. Pastikan record sudah dibuat dan propagasi DNS selesai.",
                'expected_host' => $expectedHost,
                'records' => [],
            ];
        }

        if ($expectedHost === '' || in_array($expectedHost, ['localhost', '127.0.0.1', '::1'], true)) {
            return [
                'ok' => true,
                'status' => 'resolved',
                'message' => "DNS untuk {$cleanDomain} terbaca (".count($normalizedRecords).' record). Atur APP_URL produksi untuk membandingkan target host secara otomatis.',
                'expected_host' => $expectedHost,
                'records' => $normalizedRecords,
            ];
        }

        foreach ($cnameTargets as $target) {
            if ($target === $expectedHost || str_ends_with($target, '.'.$expectedHost)) {
                return [
                    'ok' => true,
                    'status' => 'verified',
                    'message' => "CNAME {$cleanDomain} sudah mengarah ke {$target} (cocok dengan host platform {$expectedHost}).",
                    'expected_host' => $expectedHost,
                    'records' => $normalizedRecords,
                ];
            }
        }

        $expectedIps = [];
        foreach ($this->queryRecords($expectedHost, DNS_A) as $rec) {
            if (! empty($rec['ip'])) {
                $expectedIps[] = (string) $rec['ip'];
            }
        }
        foreach ($this->queryRecords($expectedHost, DNS_AAAA) as $rec) {
            if (! empty($rec['ipv6'])) {
                $expectedIps[] = (string) $rec['ipv6'];
            }
        }

        $matchedIps = array_values(array_intersect($domainIps, $expectedIps));
        if ($matchedIps !== []) {
            return [
                'ok' => true,
                'status' => 'verified',
                'message' => "Record A/AAAA {$cleanDomain} cocok dengan IP server platform (".implode(', ', $matchedIps).').',
                'expected_host' => $expectedHost,
                'records' => $normalizedRecords,
            ];
        }

        $foundSummary = implode(', ', array_map(fn (array $r): string => "{$r['type']}→{$r['target']}", array_slice($normalizedRecords, 0, 4)));

        return [
            'ok' => false,
            'status' => 'mismatch',
            'message' => "DNS {$cleanDomain} mengarah ke [{$foundSummary}], belum cocok dengan host platform ({$expectedHost}).",
            'expected_host' => $expectedHost,
            'records' => $normalizedRecords,
        ];
    }

    public function expectedCentralHost(): string
    {
        $raw = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));

        return preg_replace('/^(www|app)\./', '', $raw) ?: '';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function queryRecords(string $host, int $type): array
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($host, $type);
        }

        try {
            $res = @dns_get_record($host, $type);

            return is_array($res) ? $res : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
