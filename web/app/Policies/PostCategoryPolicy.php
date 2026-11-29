<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Blog categories: the content role edits, managers manage.
 */
class PostCategoryPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
