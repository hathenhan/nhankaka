<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Leads come from the storefront; sales work them, managers may delete spam.
 */
class LeadPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Sales];

    protected const MANAGE = [UserRole::Manager];

    public function create(User $user): bool
    {
        return false;
    }
}
