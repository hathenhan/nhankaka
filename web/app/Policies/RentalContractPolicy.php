<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Rental contracts are created from orders; sales operate them, nobody deletes them from the UI.
 */
class RentalContractPolicy extends RolePolicy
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
