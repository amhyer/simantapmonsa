<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Semester extends Model
{
    use BelongsToTenant;

    protected $table = 'semesters';

    protected $fillable = [
        'tenant_id',
        'semester_id',
        'tahun_ajaran',
        'nama_semester',
        'dikunci_at',
        'dikunci_oleh',
        'alasan_buka_kunci',
    ];

    protected function casts(): array
    {
        return [
            'dikunci_at' => 'datetime',
        ];
    }

    public function dikunciOleh()
    {
        return $this->belongsTo(User::class, 'dikunci_oleh');
    }

    public function isTerkunci(): bool
    {
        return $this->dikunci_at !== null;
    }

    public function siswa()
    {
        return $this->hasMany(Siswa::class);
    }

    public function ptk()
    {
        return $this->hasMany(Ptk::class);
    }

    public function rombel()
    {
        return $this->hasMany(Rombel::class);
    }

    public function jadwalPelajaran()
    {
        return $this->hasMany(JadwalPelajaran::class);
    }

    public function getLabelAttribute(): string
    {
        return "{$this->tahun_ajaran} {$this->nama_semester}";
    }
}
