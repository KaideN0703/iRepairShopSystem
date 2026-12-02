<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;

class PartPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isCashier() && $user->hasModuleAccess('Parts inventory');
    }

    public function create(User $user): bool
    {
        return ($user->isInventoryStaff() || $user->isAdministrator())
            && $user->hasModuleAccess('Parts inventory');
    }

    public function update(User $user, Part $part): bool
    {
        return ($user->isInventoryStaff() || $user->isAdministrator())
            && $user->hasModuleAccess('Parts inventory');
    }

    public function delete(User $user, Part $part): bool
    {
        return ($user->isInventoryStaff() || $user->isAdministrator())
            && $user->hasModuleAccess('Parts inventory');
    }
}
