<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isTechnician() && $user->hasModuleAccess('Job orders and invoices');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if ($user->isTechnician() || ! $user->hasModuleAccess('Job orders and invoices')) {
            return false;
        }

        if ($user->isCashier()) {
            $invoice->loadMissing('repairTicket');

            return $invoice->isPaid() || ($invoice->repairTicket?->isEligibleForPayment() ?? false);
        }

        return true;
    }

    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return ($user->isCashier() || $user->isAdministrator())
            && $user->hasModuleAccess('Job orders and invoices');
    }

    public function releaseDevice(User $user, Invoice $invoice): bool
    {
        return ($user->isCashier() || $user->isAdministrator())
            && $user->hasModuleAccess('Job orders and invoices');
    }

    public function modifyItems(User $user, Invoice $invoice): bool
    {
        return $user->isAdministrator() && ! $invoice->isPaid() && $invoice->approved_quotation_id === null;
    }
}
