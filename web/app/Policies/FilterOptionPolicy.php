<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Listing filters: read for everyone, managed by managers.
 */
class FilterOptionPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales, UserRole::Content];

    protected const EDIT = [];

    protected const MANAGE = [UserRole::Manager];
}
