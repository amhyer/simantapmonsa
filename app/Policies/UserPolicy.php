<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Admin sekolah hanya boleh mengelola akun di sekolah (tenant) yang sama
     * dan tidak pernah boleh menyentuh akun `super_admin`.
     */
    public function manage(User $actor, User $target): bool
    {
        if ($actor->peran !== 'admin') {
            return false;
        }

        if ($target->peran === 'super_admin') {
            return false;
        }

        $actorTenant = $actor->tenant_id !== null ? (int) $actor->tenant_id : null;
        $targetTenant = $target->tenant_id !== null ? (int) $target->tenant_id : null;

        return $actorTenant === $targetTenant;
    }
}
