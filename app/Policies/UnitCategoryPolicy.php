<?php

namespace App\Policies;

use App\Models\UnitCategory;
use App\Models\User;

class UnitCategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.view');
    }

    public function view(User $actor, UnitCategory $unitCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.create');
    }

    public function update(User $actor, UnitCategory $unitCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.update');
    }

    public function delete(User $actor, UnitCategory $unitCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.delete');
    }

    public function toggleStatus(User $actor, UnitCategory $unitCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('unit_categories.toggle_status');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
