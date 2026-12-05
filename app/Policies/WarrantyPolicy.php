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

    public function view(User $user, Warranty $warranty): bool
    {
        return $user->hasModuleAccess('Warranty');
    }

    /**
     * Cashier & Administrator register warranty claims and look up original repair records.
     */
    public function create(User $user): bool
    {
        return ($user->isCashier() || $user->isAdministrator())
            && $user->hasModuleAccess('Warranty');
    }

    /**
     * Technician & Administrator inspect devices, decide technical eligibility, perform warranty repairs,
     * consume replacement parts, and conduct quality checking.
     */
    public function inspect(User $user): bool
    {
        return ($user->isTechnician() || $user->isAdministrator())
            && $user->hasModuleAccess('Warranty');
    }

    /**
     * Shop Manager & Administrator handle disputes, expired warranty exceptions, and special approvals.
     */
    public function managerReview(User $user): bool
    {
        return ($user->isManager() || $user->isAdministrator())
            && $user->hasModuleAccess('Warranty');
    }

    /**
     * Cashier & Administrator release warranty devices, close claims, and convert rejected claims to paid orders.
     */
    public function release(User $user): bool
    {
        return ($user->isCashier() || $user->isAdministrator())
            && $user->hasModuleAccess('Warranty');
    }

    public function update(User $user, Warranty $warranty): bool
    {
        return $user->isAdministrator() && $user->hasModuleAccess('Warranty');
    }
}
