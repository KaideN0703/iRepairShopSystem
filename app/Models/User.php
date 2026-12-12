<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'contact_number',
    'specialty',
    'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLES = [
        'Administrator',
        'Shop Manager',
        'Technician',
        'Inventory Staff',
        'Cashier',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RepairTicket, $this>
     */
    public function assignedRepairs(): HasMany
    {
        return $this->hasMany(RepairTicket::class, 'technician_id');
    }

    /**
     * @return HasMany<RepairTicket, $this>
     */
    public function receivedRepairs(): HasMany
    {
        return $this->hasMany(RepairTicket::class, 'received_by_user_id');
    }

    /**
     * @return HasMany<RepairTicket, $this>
     */
    public function diagnosedRepairs(): HasMany
    {
        return $this->hasMany(RepairTicket::class, 'diagnosed_by_user_id');
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = array_map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($parts, 0, 2));

        return implode('', $letters) ?: 'ST';
    }

    public function isAdministrator(): bool
    {
        return $this->role === 'Administrator';
    }

    public function isManager(): bool
    {
        return $this->role === 'Shop Manager';
    }

    public function isCashier(): bool
    {
        return str_starts_with($this->role, 'Cashier');
    }

    public function isTechnician(): bool
    {
        return $this->role === 'Technician';
    }

    public function isInventoryStaff(): bool
    {
        return $this->role === 'Inventory Staff';
    }

    public function hasModuleAccess(string $module): bool
    {
        if ($this->isAdministrator()) {
            return true;
        }

        return RolePermission::isAllowed($module, $this->role);
    }

    /**
     * Save pending changes and end every signed-in session of this user, including remember-me cookies.
     */
    public function signOutEverywhere(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();

        $sessionsTable = (string) config('session.table', 'sessions');
        if (Schema::hasTable($sessionsTable)) {
            DB::table($sessionsTable)->where('user_id', $this->getKey())->delete();
        }
    }
}
