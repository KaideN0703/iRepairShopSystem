<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['module', 'role', 'is_allowed'])]
class RolePermission extends Model
{
    public const DEFAULT_MATRIX = [
        'Dashboard' => [true, true, true, true, true],
        'Inquiries' => [true, true, true, false, true],
        'Customers' => [true, true, true, false, false],
        'Repairs' => [true, true, true, false, false],
        'Parts inventory' => [true, true, true, true, false],
        'Suppliers' => [true, true, false, true, false],
        'Job orders and invoices' => [true, true, false, false, true],
        'Warranty' => [true, true, true, false, true],
        'Technicians' => [true, true, false, false, false],
        'Reports' => [true, true, false, false, false],
        'Services' => [true, false, false, false, false],
        'Customer reviews' => [true, true, false, false, false],
        'Users and roles' => [true, false, false, false, false],
        'Audit trail' => [true, true, false, false, false],
        'Backup and restore' => [true, false, false, false, false],
        'Settings' => [true, false, false, false, false],
    ];

    public const LOCKED_ROLES = ['Administrator'];

    public const LOCKED_MODULES = ['Dashboard'];

    /**
     * Modules that control other staff access. Granting them would let a role raise its own permissions.
     */
    public const ADMINISTRATOR_ONLY_MODULES = ['Users and roles'];

    /**
     * @var array<string, array<string, bool>>|null
     */
    private static ?array $cache = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_allowed' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static fn () => self::clearCache());
        static::deleted(static fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    public static function isLocked(string $module, string $role): bool
    {
        $normalizedRole = str_starts_with($role, 'Cashier') ? 'Cashier' : $role;

        return in_array($normalizedRole, self::LOCKED_ROLES, true)
            || in_array($module, self::LOCKED_MODULES, true)
            || in_array($module, self::ADMINISTRATOR_ONLY_MODULES, true);
    }

    public static function isAllowed(string $module, string $role): bool
    {
        $normalizedRole = str_starts_with($role, 'Cashier') ? 'Cashier' : $role;

        if ($normalizedRole === 'Administrator' || $module === 'Dashboard') {
            return true;
        }

        if (in_array($module, self::ADMINISTRATOR_ONLY_MODULES, true)) {
            return false;
        }

        if (self::$cache === null) {
            self::$cache = [];
            foreach (static::query()->get(['module', 'role', 'is_allowed']) as $row) {
                self::$cache[$row->module][$row->role] = (bool) $row->is_allowed;
            }
        }

        if (isset(self::$cache[$module][$normalizedRole])) {
            return self::$cache[$module][$normalizedRole];
        }

        $roleIndex = array_search($normalizedRole, User::ROLES, true);
        if ($roleIndex === false || ! isset(self::DEFAULT_MATRIX[$module][$roleIndex])) {
            return false;
        }

        return self::DEFAULT_MATRIX[$module][$roleIndex];
    }
}
