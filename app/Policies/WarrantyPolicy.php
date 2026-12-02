<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warranty;

class WarrantyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasModuleAccess('Warranty');
    }

    public function create(User $user): bool
    {
        return ($user->isTechnician() || $user->isAdministrator())
            && $user->hasModuleAccess('Warranty');
    }

    public function update(User $user, Warranty $warranty): bool
    {
        return $user->isAdministrator() && $user->hasModuleAccess('Warranty');
    }
}
