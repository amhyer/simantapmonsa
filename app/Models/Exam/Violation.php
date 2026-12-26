<?php

namespace App\Models\Exam;

use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Violation extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = ['attempt_id' => 'exam_attempts'];

    protected $table = 'exam_violations';

    protected $fillable = ['attempt_id', 'tipe', 'sumber_tabel', 'sumber_id'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'attempt_id');
    }
}
