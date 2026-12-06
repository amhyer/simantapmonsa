<?php

namespace App\Models;

use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformNotificationReceipt extends Model
{
    use BelongsToTenant;

    protected $table = 'platform_notification_receipts';

    protected $fillable = [
        'notification_id',
        'tenant_id',
        'read_by_user_id',
        'read_at',
        'acknowledged_at',
        'tanggapan_sekolah',
        'replied_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(PlatformNotification::class, 'notification_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by_user_id');
    }
}
