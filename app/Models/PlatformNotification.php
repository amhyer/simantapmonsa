<?php

namespace App\Models;

use App\Modules\Tenant\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PlatformNotification extends Model
{
    protected $table = 'platform_notifications';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'sender_id',
        'judul',
        'pesan',
        'tingkat',
        'tautan_aksi',
        'label_aksi',
        'wajib_tindak_lanjut',
        'batas_waktu',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'wajib_tindak_lanjut' => 'boolean',
            'aktif' => 'boolean',
            'batas_waktu' => 'date',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function (self $model): void {
            if (! $model->uuid) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PlatformNotificationReceipt::class, 'notification_id');
    }

    public function scopeForSchool(Builder $query, ?int $tenantId): Builder
    {
        return $query->where('aktif', true)->where(function (Builder $q) use ($tenantId): void {
            $q->whereNull('tenant_id');
            if ($tenantId !== null) {
                $q->orWhere('tenant_id', $tenantId);
            }
        });
    }

    public function labelTingkat(): string
    {
        return match ($this->tingkat) {
            'critical' => 'Mendesak / Wajib Tindak Lanjut',
            'warning' => 'Peringatan Penting',
            default => 'Informasi Resmi',
        };
    }
}
