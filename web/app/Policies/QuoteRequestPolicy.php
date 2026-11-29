<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Quote requests come from the storefront; sales work the pipeline, managers may delete spam.
 */
class QuoteRequestPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Sales];

    protected const MANAGE = [UserRole::Manager];

    public function create(User $user): bool
    {
        return false;
    }
}
