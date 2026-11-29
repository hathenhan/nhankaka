<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Role-based model policy for the admin panel. See app/Policies/README.md.
 *
 * A concrete policy only lists roles; administrators are always allowed:
 *
 *  - VIEW:   may open the list and a record (read-only).
 *  - EDIT:   may also update a record.
 *  - MANAGE: may also create, replicate, reorder and delete.
 *
 * The first parameter is typed App\Models\User, so the gate denies every ability
 * to a storefront customer (guard `customer`) without calling the policy.
 */
abstract class RolePolicy
{
    /** @var list<UserRole> */
    protected const VIEW = [];

    /** @var list<UserRole> */
    protected const EDIT = [];

    /** @var list<UserRole> */
    protected const MANAGE = [];

    public function viewAny(User $user): bool
    {
        return $this->allows($user, static::VIEW, static::EDIT, static::MANAGE);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user): bool
    {
        return $this->allows($user, static::EDIT, static::MANAGE);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, static::MANAGE);
    }

    public function replicate(User $user): bool
    {
        return $this->create($user);
    }

    public function reorder(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->create($user);
    }

    public function forceDelete(User $user): bool
    {
        return $this->create($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->create($user);
    }

    public function restore(User $user): bool
    {
        return $this->create($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * @param  list<UserRole>  ...$roleLists
     */
    protected function allows(User $user, array ...$roleLists): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isAdmin() || $user->hasRole(...array_merge(...$roleLists));
    }
}
