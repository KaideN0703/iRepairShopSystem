<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasModuleAccess('Users and roles');
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasModuleAccess('Users and roles');
    }

    public function create(User $user): bool
    {
        return $user->hasModuleAccess('Users and roles');
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasModuleAccess('Users and roles');
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return false;
        }

        return $user->hasModuleAccess('Users and roles');
    }

    public function manageBackups(User $user): bool
    {
        return $user->hasModuleAccess('Backup and restore');
    }
}
