<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Blog: the content role writes, managers manage.
 */
class PostPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
