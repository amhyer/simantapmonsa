<?php

namespace App\Policies;

use App\Models\ApiKey;
use App\Models\User;

class ApiKeyPolicy
{
    public function manage(User $actor, ApiKey $apiKey): bool
    {
        if ($actor->peran !== 'admin') {
            return false;
        }

        $owner = $apiKey->relationLoaded('user') ? $apiKey->getRelation('user') : $apiKey->user()->withTrashed()->first();
        if (! $owner instanceof User || $owner->peran === 'super_admin') {
            return false;
        }

        $actorTenant = $actor->tenant_id !== null ? (int) $actor->tenant_id : null;
        $ownerTenant = $owner->tenant_id !== null ? (int) $owner->tenant_id : null;

        return $actorTenant === $ownerTenant;
    }
}
