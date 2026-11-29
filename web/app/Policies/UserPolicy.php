<?php

namespace App\Policies;

use App\Models\User;

/**
 * Back-office users: administrators only (RolePolicy lets no other role in).
 * Nobody deletes a user from the UI (deactivate instead): that keeps the order history
 * and quote assignments attributable.
 */
class UserPolicy extends RolePolicy
{
    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
