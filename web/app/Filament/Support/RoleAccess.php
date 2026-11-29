<?php

namespace App\Filament\Support;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * Role checks for the places a model policy does not reach: custom pages and
 * field-level locks. Administrators pass every check. See app/Policies/README.md.
 */
final class RoleAccess
{
    public static function user(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->is_active ? $user : null;
    }

    public static function has(UserRole ...$roles): bool
    {
        $user = self::user();

        return $user !== null && ($user->isAdmin() || $user->hasRole(...$roles));
    }

    public static function isAdmin(): bool
    {
        return self::user()?->isAdmin() ?? false;
    }
}
