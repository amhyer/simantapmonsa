<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Semester extends Model
{
    use BelongsToTenant;

    protected $table = 'semesters';

    protected $fillable = [
        'semester_id',
        'tahun_ajaran',
        'nama_semester',
    ];

    protected function casts(): array
    {
        return [
            'dikunci_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            if (! empty($model->nama_semester)) {
                $norm = mb_strtolower(trim((string) $model->nama_semester));
                if (in_array($norm, ['ganjil', 'genap'], true)) {
                    $model->nama_semester = $norm;
                }
            }
        });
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
