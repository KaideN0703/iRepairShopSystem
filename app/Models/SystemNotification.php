<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'channel', 'message', 'repair_ticket_id', 'is_read'])]
class SystemNotification extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * Scope notifications to those relevant for the authenticated user's role.
     *
     * @param  Builder<SystemNotification>  $query
     * @return Builder<SystemNotification>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdministrator() || $user->isManager()) {
            return $query;
        }

        if ($user->isCashier()) {
            return $query->where('type', 'Ready-for-pickup alert');
        }

        if ($user->isInventoryStaff()) {
            return $query->where('type', 'Low inventory alert');
        }

        if ($user->isTechnician()) {
            return $query->where(static function (Builder $sub) use ($user): void {
                $sub->whereHas('repairTicket', static fn (Builder $t) => $t->where('technician_id', $user->id));
                if ($user->hasModuleAccess('Parts inventory')) {
                    $sub->orWhere('type', 'Low inventory alert');
                }
                if ($user->hasModuleAccess('Inquiries')) {
                    $sub->orWhere('type', 'Customer Inquiry');
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
