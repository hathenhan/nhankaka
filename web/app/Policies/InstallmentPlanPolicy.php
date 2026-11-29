<?php

namespace App\Policies;

use App\Enums\UserRole;

/**
 * Instalment conversion table: sales read it, managers manage it.
 */
class InstallmentPlanPolicy extends RolePolicy
{
    protected const VIEW = [UserRole::Sales];

    protected const EDIT = [];

    protected const MANAGE = [UserRole::Manager];
}
