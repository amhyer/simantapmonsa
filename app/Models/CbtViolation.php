<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CbtViolation extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = ['result_id' => 'cbt_results'];

    protected $table = 'cbt_violations';

    protected $fillable = ['id', 'result_id', 'type'];

    protected function casts(): array
    {
        return [];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    public function result()
    {
        return $this->belongsTo(CbtResult::class, 'result_id');
    }
}
