<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Orders: sales and managers work them; they are created by the storefront and never deleted from the UI.
 */
class OrderPolicy extends RolePolicy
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
