<?php

namespace App\Filament\Resources\System\Users;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Safety rules for changing a back-office account: nobody locks themselves out, and the panel
 * always keeps at least one active administrator.
 */
final class UserGuard
{
    /**
     * Error for changing $target to this role / active flag, or null when the change is fine.
     *
     * @param  User|null  $actor  the signed-in user
     */
    public static function check(?User $actor, User $target, UserRole $newRole, bool $newActive): ?string
    {
        $staysAdmin = $newRole === UserRole::Admin && $newActive;

        if ($staysAdmin || ! $target->exists || $target->role !== UserRole::Admin || ! $target->is_active) {
            return null;
        }

        if ($actor !== null && $actor->is($target)) {
            return 'Bạn không thể hạ quyền hoặc khoá chính tài khoản của mình.';
        }

        $others = User::query()->active()->where('role', UserRole::Admin->value)->whereKeyNot($target->getKey())->count();

        return $others === 0 ? 'Phải còn ít nhất một quản trị viên đang hoạt động.' : null;
    }
}
