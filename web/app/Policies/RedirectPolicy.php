<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Redirects change routing for the whole site: managers only.
 */
class RedirectPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [];

    protected const MANAGE = [UserRole::Manager];
}
