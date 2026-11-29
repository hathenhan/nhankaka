<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Promotions: sales read, managers manage; hidden from the content role.
 */
class FlashSalePolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales];

    protected const EDIT = [];

    protected const MANAGE = [UserRole::Manager];
}
