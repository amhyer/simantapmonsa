<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StatusNilai extends Model
{
    use BelongsToTenant;

    protected $table = 'status_nilai';

    protected $fillable = [
        'tenant_id', 'guru_id', 'mata_pelajaran', 'kelas',
        'semester', 'tahun_ajaran', 'status', 'terkirim_at', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'terkirim_at' => 'datetime',
        ];
    }

    public function guru()
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    public function terkirim(): bool
    {
        return $this->status === 'terkirim';
    }
}
