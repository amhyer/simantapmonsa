<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class P5TargetCapaian extends Model
{
    use BelongsToTenant;

    protected $table = 'p5_target_capaian';

    protected $fillable = [
        'tenant_id', 'dimensi', 'elemen', 'sub_elemen', 'fase', 'capaian', 'updated_by',
    ];

    public static function dimensiList(): array
    {
        return [
            'Beriman, Bertakwa kepada Tuhan YME, dan Berakhlak Mulia',
            'Berkebinekaan Global',
            'Bergotong Royong',
            'Mandiri',
            'Bernalar Kritis',
            'Kreatif',
        ];
    }
}
