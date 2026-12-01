<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan key-value terisolasi per tenant/scope (`single` atau `t{tenant_id}`).
 *
 * Kolom `value` menyimpan representasi JSON agar tipe skalar (int, bool, string,
 * null) maupun array tetap utuh di PostgreSQL 16 dan SQLite.
 */
class TenantSetting extends Model
{
    protected $table = 'tenant_settings';

    protected $fillable = [
        'tenant_id',
        'scope',
        'key',
        'value',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
    ];
}
