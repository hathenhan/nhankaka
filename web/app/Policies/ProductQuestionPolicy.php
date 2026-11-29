<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Moderation: sales read, content approve and answer, managers also delete.
 */
class ProductQuestionPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales];

    protected const EDIT = [UserRole::Content];

    protected const MANAGE = [UserRole::Manager];
}
