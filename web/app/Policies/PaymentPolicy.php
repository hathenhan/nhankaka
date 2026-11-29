<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Payments are a ledger: staff read them, nobody edits or deletes them from the UI.
 */
class PaymentPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales, UserRole::Manager];

    protected const EDIT = [];

    protected const MANAGE = [];

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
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
