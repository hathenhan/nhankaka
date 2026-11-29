<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Customers register on the storefront; sales may (de)activate them, nobody creates or deletes them here.
 */
class CustomerPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Sales, UserRole::Manager];

    protected const MANAGE = [];

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user): bool
    {
        return false;
    }
}
