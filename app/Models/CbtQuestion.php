<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CbtQuestion extends Model
{
    protected $table = 'cbt_questions';

    protected $fillable = ['id', 'bank_id', 'prompt', 'options', 'correct_answer'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    protected $hidden = ['correct_answer'];

    /**
     * @return BelongsTo<CbtQuestionBank, $this>
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(CbtQuestionBank::class, 'bank_id');
    }
}
