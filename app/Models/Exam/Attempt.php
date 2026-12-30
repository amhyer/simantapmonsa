<?php

namespace App\Models\Exam;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $mulai_at
 * @property-read ?Session $session
 * @property-read ?Siswa $siswa
 * @property-read ?Result $result
 */
class Attempt extends Model
{
    use BelongsToTenant;

    public const STATUS_BERJALAN = 'berjalan';

    public const STATUS_DIKUMPULKAN = 'dikumpulkan';

    public const STATUS_DINILAI = 'dinilai';

    protected $table = 'exam_attempts';

    protected $fillable = [
        'tenant_id', 'session_id', 'siswa_id', 'user_id', 'attempt_number', 'mulai_at', 'deadline_at',
        'selesai_at', 'status', 'nilai_total', 'nilai_maksimal', 'sumber_tabel', 'sumber_id', 'meta',
    ];

    protected $casts = [
        'mulai_at' => 'datetime',
        'deadline_at' => 'datetime',
        'selesai_at' => 'datetime',
        'attempt_number' => 'integer',
        'nilai_total' => 'float',
        'nilai_maksimal' => 'float',
        'meta' => 'array',
    ];

    /** @return BelongsTo<Session, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<Answer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class, 'attempt_id');
    }

    /** @return HasOne<Result, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(Result::class, 'attempt_id');
    }

    public function violations(): HasMany
    {
        return $this->hasMany(Violation::class, 'attempt_id');
    }
}
