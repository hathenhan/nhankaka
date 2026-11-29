<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Banners: the content role edits, managers manage.
 */
class BannerPolicy extends RolePolicy
{
    protected const VIEW = [];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
