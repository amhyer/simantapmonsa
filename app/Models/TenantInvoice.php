<?php

namespace App\Models;

use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TenantInvoice extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_invoices';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'nomor_invoice',
        'judul',
        'paket',
        'durasi_bulan',
        'nominal',
        'status',
        'tgl_terbit',
        'tgl_jatuh_tempo',
        'tgl_bayar',
        'metode_bayar',
        'pengirim_nama',
        'bukti_bayar_path',
        'catatan_sekolah',
        'catatan_superadmin',
        'created_by',
        'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'durasi_bulan' => 'integer',
            'nominal' => 'integer',
            'tgl_terbit' => 'date',
            'tgl_jatuh_tempo' => 'date',
            'tgl_bayar' => 'datetime',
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

    public function resolveRouteBinding($value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === 'uuid' && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function labelStatus(): string
    {
        return match ($this->status) {
            'paid' => 'Lunas (Siap SPJ)',
            'waiting_verification' => 'Menunggu Verifikasi Pusat',
            'cancelled' => 'Dibatalkan',
            default => 'Belum Dibayar',
        };
    }

    public static function generateNomorInvoice(int $tenantId): string
    {
        $ym = now()->format('Ym');
        $seq = str_pad((string) (static::whereYear('created_at', now()->year)->count() + 1), 4, '0', STR_PAD_LEFT);

        return "INV/SMTP/{$ym}/T{$tenantId}-{$seq}";
    }

    public function nominalFormatted(): string
    {
        return 'Rp '.number_format((int) $this->nominal, 0, ',', '.');
    }
}
