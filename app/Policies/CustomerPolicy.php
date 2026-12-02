<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isCashier() && $user->hasModuleAccess('Customers');
    }

    public function view(User $user, Customer $customer): bool
    {
        return ! $user->isCashier() && $user->hasModuleAccess('Customers');
    }

    public function create(User $user): bool
    {
        return ($user->isTechnician() || $user->isAdministrator())
            && ($user->hasModuleAccess('Customers') || $user->hasModuleAccess('Repairs'));
    }

    public function update(User $user, Customer $customer): bool
    {
        return ($user->isTechnician() || $user->isAdministrator())
            && $user->hasModuleAccess('Customers');
    }
}
