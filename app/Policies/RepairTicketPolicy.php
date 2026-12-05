<?php

namespace App\Policies;

use App\Models\RepairTicket;
use App\Models\User;

class RepairTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isCashier() && $user->hasModuleAccess('Repairs');
    }

    public function view(User $user, RepairTicket $repairTicket): bool
    {
        if ($user->isCashier() || ! $user->hasModuleAccess('Repairs')) {
            return false;
        }

        if ($user->isTechnician()) {
            return $repairTicket->technician_id === null
                || $repairTicket->technician_id === $user->id
                || $repairTicket->received_by_user_id === $user->id
                || $repairTicket->diagnosed_by_user_id === $user->id;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return ($user->isTechnician() || $user->isAdministrator())
            && $user->hasModuleAccess('Repairs');
    }

    public function update(User $user, RepairTicket $repairTicket): bool
    {
        if ($user->isManager() || $user->isCashier() || ! $user->hasModuleAccess('Repairs')) {
            return false;
        }

        if ($repairTicket->isClosed()) {
            return false;
        }

        if ($user->isTechnician()) {
            return $repairTicket->technician_id !== null
                ? $repairTicket->technician_id === $user->id
                : true;
        }

        return $user->isAdministrator();
    }

    public function diagnose(User $user, RepairTicket $repairTicket): bool
    {
        if (! $this->update($user, $repairTicket)) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        // Before technician assignment, any active technician handles diagnosis & estimate for unassigned intake devices.
        if (! $repairTicket->hasApprovedQuotation()) {
            return $repairTicket->technician_id === null
                || $repairTicket->received_by_user_id === $user->id
                || $repairTicket->diagnosed_by_user_id === $user->id
                || $repairTicket->technician_id === $user->id;
        }

        // After approval/assignment, only the assigned repair technician can submit a revised diagnosis/estimate.
        return $repairTicket->technician_id === $user->id;
    }

    public function manageQuotation(User $user, RepairTicket $repairTicket): bool
    {
        return $this->diagnose($user, $repairTicket);
    }

    public function recordCustomerDecision(User $user, RepairTicket $repairTicket): bool
    {
        if ($repairTicket->status === RepairTicket::STATUS_RELEASED || $repairTicket->isCancelled()) {
            return false;
        }

        if ($user->isManager() || $user->isAdministrator()) {
            return true;
        }

        if ($user->isTechnician() && $user->hasModuleAccess('Repairs')) {
            return $this->update($user, $repairTicket);
        }

        return false;
    }

    public function performRepair(User $user, RepairTicket $repairTicket): bool
    {
        if ($user->isManager() || $user->isCashier() || ! $user->hasModuleAccess('Repairs')) {
            return false;
        }

        if ($repairTicket->isClosed()) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        // Only the Manager-assigned repair technician may perform repair actions and consume parts.
        return $user->isTechnician() && $repairTicket->technician_id === $user->id;
    }

    public function claim(User $user, RepairTicket $repairTicket): bool
    {
        return $user->isTechnician() && $user->is_active && $user->hasModuleAccess('Repairs')
            && $repairTicket->technician_id === null
            && $repairTicket->status === RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT
            && $repairTicket->hasApprovedQuotation()
            && ! $repairTicket->hasPendingRevision();
    }

    public function assignTechnician(User $user, RepairTicket $repairTicket): bool
    {
        if ($repairTicket->isClosed()) {
            return false;
        }

        return $user->isManager() || $user->isAdministrator();
    }

    public function cancel(User $user, RepairTicket $repairTicket): bool
    {
        if ($repairTicket->isClosed()) {
            return false;
        }

        return $user->isManager() || $user->isAdministrator();
    }

    public function release(User $user, RepairTicket $repairTicket): bool
    {
        return ($user->isCashier() || $user->isAdministrator())
            && $user->hasModuleAccess('Job orders and invoices');
    }

    public function delete(User $user, RepairTicket $repairTicket): bool
    {
        return false;
    }
}
