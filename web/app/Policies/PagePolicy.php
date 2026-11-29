<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * CMS pages: the content role edits, managers manage.
 */
class PagePolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
