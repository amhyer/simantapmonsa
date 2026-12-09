<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class CbtQuestionBank extends Model
{
    use BelongsToTenant;

    protected $table = 'cbt_question_banks';

    protected $fillable = ['id', 'tenant_id', 'guru_id', 'title', 'subject'];

    protected function casts(): array
    {
        return [];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** @return BelongsTo<User, $this> */
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    /** @return HasMany<CbtQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(CbtQuestion::class, 'bank_id');
    }

    /** @return HasMany<CbtTestSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(CbtTestSession::class, 'bank_id');
    }
}
