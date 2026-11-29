<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Showrooms and dealers: the content role edits, managers manage.
 */
class StorePolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
