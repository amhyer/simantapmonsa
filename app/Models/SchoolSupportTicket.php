<?php

namespace App\Models;

use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SchoolSupportTicket extends Model
{
    use BelongsToTenant;

    protected $table = 'school_support_tickets';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'user_id',
        'kategori',
        'subjek',
        'pesan',
        'status',
        'balasan_pusat',
        'replied_by_id',
        'replied_at',
    ];

    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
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
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by_id');
    }

    public function labelKategori(): string
    {
        return match ($this->kategori) {
            'kuota' => 'Tambah Kuota Siswa / Storage',
            'langganan' => 'Perpanjangan Masa Aktif',
            'sinkronisasi' => 'Kendala Dapodik / Restore .xsp',
            'keamanan' => 'Bantuan Akun / MFA',
            default => 'Pertanyaan & Bantuan Umum',
        };
    }
}
