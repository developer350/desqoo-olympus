<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->canActorManage($actor);
    }

    public function create(User $actor): bool
    {
        return $this->canActorManage($actor);
    }

    public function assignRole(User $actor, UserRole $role): bool
    {
        if (! $this->canActorManage($actor)) {
            return false;
        }

        if ($role->isPrivileged()) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    public function update(User $actor, User $target): bool
    {
        if (! $this->canActorManage($actor) || $actor->id === $target->id) {
            return false;
        }

        if ($target->is_system || $target->role?->isPrivileged()) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        if (! $this->canActorManage($actor) || $actor->id === $target->id || $target->is_system) {
            return false;
        }

        if ($target->role?->isPrivileged()) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    public function delete(User $actor, User $target): bool
    {
        if (! $this->canActorManage($actor) || $actor->id === $target->id || $target->is_system) {
            return false;
        }

        if ($target->role?->isPrivileged()) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    public function sendResetLink(User $actor, User $target): bool
    {
        if (! $this->canActorManage($actor) || $actor->id === $target->id) {
            return false;
        }

        if ($target->is_system || $target->role?->isPrivileged()) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    private function canActorManage(User $actor): bool
    {
        return $actor->is_active
            && ! $actor->trashed()
            && $actor->canManageUsers();
    }
}
