<?php

namespace App\Modules\Tenant\Models;

use App\Http\Middleware\TrustHosts;
use App\Models\User;
use App\Modules\Tenant\Support\TenantExistenceCache;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Tenant extends Model
{
    protected $table = 'tenants';

    protected $fillable = [
        'uuid',
        'npsn',
        'nama_sekolah',
        'wilayah',
        'subdomain',
        'domain_kustom',
        'paket',
        'kuota_siswa',
        'kuota_storage_mb',
        'tgl_kedaluwarsa',
        'catatan_langganan',
        'aktif',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'meta' => 'array',
            'kuota_siswa' => 'integer',
            'kuota_storage_mb' => 'integer',
            'tgl_kedaluwarsa' => 'date',
        ];
    }

    public function isExpired(): bool
    {
        return ! empty($this->tgl_kedaluwarsa) && $this->tgl_kedaluwarsa->startOfDay()->lt(now()->startOfDay());
    }

    public function isInGracePeriod(?int $graceDays = null): bool
    {
        if (! $this->isExpired()) {
            return false;
        }

        $days = $graceDays ?? PlatformSettingService::subscriptionGraceDays();
        if ($days <= 0) {
            return false;
        }

        return now()->startOfDay()->lte($this->tgl_kedaluwarsa->copy()->startOfDay()->addDays($days));
    }

    public function sisaHariGrace(?int $graceDays = null): int
    {
        if (! $this->isInGracePeriod($graceDays)) {
            return 0;
        }

        $days = $graceDays ?? PlatformSettingService::subscriptionGraceDays();
        $deadline = $this->tgl_kedaluwarsa->copy()->startOfDay()->addDays($days);

        return max(0, (int) now()->startOfDay()->diffInDays($deadline, false));
    }

    public function isHardExpired(?int $graceDays = null): bool
    {
        if (! $this->isExpired()) {
            return false;
        }

        return ! $this->isInGracePeriod($graceDays);
    }

    public function sisaHariLangganan(): ?int
    {
        if (empty($this->tgl_kedaluwarsa)) {
            return null; // Unlimited / Tanpa Batas Waktu
        }

        return (int) now()->startOfDay()->diffInDays($this->tgl_kedaluwarsa->startOfDay(), false);
    }

    public function labelPaket(): string
    {
        return match (strtolower($this->paket ?? 'standar')) {
            'pro' => 'Pro (Custom Domain)',
            'enterprise' => 'Enterprise (Dedicated Server/DB)',
            default => 'Standar (Shared Cloud)',
        };
    }

    public function approvalStatus(): string
    {
        $meta = is_array($this->meta) ? $this->meta : [];
        if (! empty($meta['approval_status'])) {
            return (string) $meta['approval_status'];
        }

        return $this->aktif ? 'approved' : 'inactive';
    }

    public function isPendingApproval(): bool
    {
        return $this->approvalStatus() === 'pending';
    }

    public function isRejectedApproval(): bool
    {
        return $this->approvalStatus() === 'rejected';
    }

    public function isEmailVerified(): bool
    {
        $meta = is_array($this->meta) ? $this->meta : [];

        return ! empty($meta['email_verified_at']);
    }

    public function isNpsnVerified(): bool
    {
        $meta = is_array($this->meta) ? $this->meta : [];

        return ! empty($meta['npsn_verified']) || preg_match('/^(?!(\d)\1{7}$)[1-9]\d{7}$/', (string) $this->npsn) === 1;
    }

    public function hasFeature(string $feature): bool
    {
        $features = is_array($this->meta['features'] ?? null) ? $this->meta['features'] : [];
        if (! array_key_exists($feature, $features)) {
            return true;
        }

        return (bool) $features[$feature];
    }

    public function hasVerifiedCustomDomain(): bool
    {
        $domain = strtolower(trim((string) ($this->domain_kustom ?? '')));
        if ($domain === '') {
            return false;
        }

        $meta = is_array($this->meta) ? $this->meta : [];
        if (empty($meta['domain_kustom_verified_at'])) {
            return false;
        }

        $verifiedDomain = strtolower(trim((string) ($meta['domain_kustom_dns_domain'] ?? $domain)));

        return $verifiedDomain === $domain;
    }

    /**
     * Bangun URL portal sekolah berdasarkan domain kustom atau subdomain pada mode multi-sekolah.
     * Jatuh kembali ke URL aplikasi utama jika mode single-school atau APP_URL masih localhost/IP.
     */
    public function portalUrl(string $path = '/login'): string
    {
        $normalizedPath = '/'.ltrim($path, '/');
        $appUrl = (string) config('app.url', '');
        $scheme = strtolower((string) (parse_url($appUrl, PHP_URL_SCHEME) ?: 'https'));
        $rawHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        $baseHost = preg_replace('/^(www|app)\./', '', $rawHost) ?: '';

        $isCentralDomain = $baseHost !== ''
            && ! in_array($baseHost, ['localhost', '127.0.0.1', '::1'], true)
            && ! filter_var($baseHost, FILTER_VALIDATE_IP);

        if (config('simantap.multi_tenant_enabled', false) && $isCentralDomain) {
            $customDomain = strtolower(trim((string) ($this->domain_kustom ?? '')));
            if ($customDomain !== '' && $this->hasVerifiedCustomDomain()) {
                return "{$scheme}://{$customDomain}{$normalizedPath}";
            }

            $subdomain = strtolower(trim((string) ($this->subdomain ?? '')));
            if ($subdomain !== '') {
                return "{$scheme}://{$subdomain}.{$baseHost}{$normalizedPath}";
            }
        }

        return url($normalizedPath);
    }

    /**
     * Apakah cookie sesi dikonfigurasi berbagi lintas subdomain (.domainutama.tld)
     * sehingga redirect langsung ke subdomain sekolah menjaga sesi login aktif.
     */
    public function supportsCrossSubdomainSession(): bool
    {
        if (! config('simantap.multi_tenant_enabled', false)) {
            return false;
        }

        $subdomain = strtolower(trim((string) ($this->subdomain ?? '')));
        if ($subdomain === '' || trim((string) ($this->domain_kustom ?? '')) !== '') {
            return false;
        }

        $rawHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
        $baseHost = preg_replace('/^(www|app)\./', '', $rawHost) ?: '';
        if ($baseHost === '' || in_array($baseHost, ['localhost', '127.0.0.1', '::1'], true) || filter_var($baseHost, FILTER_VALIDATE_IP)) {
            return false;
        }

        $sessionDomain = strtolower(ltrim(trim((string) config('session.domain', '')), '.'));

        return $sessionDomain !== '' && $sessionDomain === $baseHost;
    }

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant): void {
            if (empty($tenant->uuid)) {
                $tenant->uuid = (string) Str::uuid();
            }
        });

        static::saved(function (Tenant $tenant): void {
            static::forgetExistsCache();
            Cache::forget(TrustHosts::CUSTOM_DOMAINS_CACHE_KEY);
            Cache::forget("tenant:subdomain:{$tenant->subdomain}");
            $originalSubdomain = $tenant->getOriginal('subdomain');
            if (! empty($originalSubdomain) && $originalSubdomain !== $tenant->subdomain) {
                Cache::forget("tenant:subdomain:{$originalSubdomain}");
            }
            if (! empty($tenant->domain_kustom)) {
                Cache::forget("tenant:domain:{$tenant->domain_kustom}");
            }
            $originalDomain = $tenant->getOriginal('domain_kustom');
            if (! empty($originalDomain) && $originalDomain !== $tenant->domain_kustom) {
                Cache::forget("tenant:domain:{$originalDomain}");
            }
            Cache::forget("tenant:id:{$tenant->id}");
            Cache::forget("tenant:features:{$tenant->id}");
        });

        static::deleted(function (Tenant $tenant): void {
            static::forgetExistsCache();
            Cache::forget(TrustHosts::CUSTOM_DOMAINS_CACHE_KEY);
            Cache::forget("tenant:subdomain:{$tenant->subdomain}");
            if (! empty($tenant->domain_kustom)) {
                Cache::forget("tenant:domain:{$tenant->domain_kustom}");
            }
            Cache::forget("tenant:id:{$tenant->id}");
            Cache::forget("tenant:features:{$tenant->id}");
        });
    }

    public static function hasAnyTenant(): bool
    {
        return app(TenantExistenceCache::class)->hasAny();
    }

    public static function forgetExistsCache(): void
    {
        app(TenantExistenceCache::class)->forget();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === 'uuid' && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
