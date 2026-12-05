<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Schema;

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
     * @return BelongsToMany<User, $this>
     */
    public function readByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'notification_reads', 'system_notification_id', 'user_id')
            ->withPivot('read_at');
    }

    public function isReadBy(?User $user): bool
    {
        if ($user === null) {
            return (bool) $this->is_read;
        }

        if ($this->relationLoaded('readByUsers')) {
            return $this->readByUsers->contains('id', $user->id) || (bool) $this->is_read;
        }

        if (! Schema::hasTable('notification_reads')) {
            return (bool) $this->is_read;
        }

        return (bool) $this->is_read || $this->readByUsers()->where('user_id', $user->id)->exists();
    }

    /**
     * Scope notifications that have not been read by the given user.
     *
     * @param  Builder<SystemNotification>  $query
     * @return Builder<SystemNotification>
     */
    public function scopeUnreadFor(Builder $query, User $user): Builder
    {
        if (! Schema::hasTable('notification_reads')) {
            return $query->where('is_read', false);
        }

        return $query
            ->where('is_read', false)
            ->whereDoesntHave('readByUsers', static fn (Builder $q) => $q->where('users.id', $user->id));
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
            $types = [
                'Ready-for-pickup alert',
                'Warranty Ready',
                'Warranty Rejected',
            ];
            if ($user->hasModuleAccess('Inquiries')) {
                $types[] = 'Customer Inquiry';
                $types[] = 'Inquiry Reply';
            }

            return $query->whereIn('type', $types);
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
                    $sub->orWhereIn('type', ['Customer Inquiry', 'Inquiry Reply']);
                }
                if ($user->hasModuleAccess('Warranty')) {
                    $sub->orWhere('type', 'Warranty Claim');
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
