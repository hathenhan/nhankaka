<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Part of a product; edited through the product form.
 */
class ProductSpecPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales, UserRole::Content];

    protected const EDIT = [];

    protected const MANAGE = [UserRole::Manager];
}
