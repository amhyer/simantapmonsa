<?php

namespace App\Policies;

use App\Models\Semester;
use App\Models\User;

class SemesterPolicy
{
    public function manage(User $actor, Semester $semester): bool
    {
        if ($actor->peran !== 'admin') {
            return false;
        }

        $actorTenant = $actor->tenant_id !== null ? (int) $actor->tenant_id : null;
        $semesterTenant = $semester->tenant_id !== null ? (int) $semester->tenant_id : null;

        return $actorTenant === $semesterTenant;
    }
}
