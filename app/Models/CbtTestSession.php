<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class CbtTestSession extends Model
{
    use BelongsToTenant;

    protected $table = 'cbt_test_sessions';

    protected $fillable = ['id', 'tenant_id', 'guru_id', 'bank_id', 'title', 'kelas', 'opens_at', 'closes_at', 'duration_minutes', 'status', 'question_snapshot', 'participant_ids'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'duration_minutes' => 'integer', 'question_snapshot' => 'array', 'participant_ids' => 'array'];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    protected $hidden = ['question_snapshot', 'participant_ids'];

    /** @return BelongsTo<User, $this> */
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    /** @return BelongsTo<CbtQuestionBank, $this> */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(CbtQuestionBank::class, 'bank_id');
    }

    /** @return HasMany<CbtResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(CbtResult::class, 'session_id');
    }
}
