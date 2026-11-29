<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Catalogue text: sales read, content edit text and SEO (the form locks commercial fields), managers manage.
 */
class CategoryPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
