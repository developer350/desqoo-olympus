<?php

namespace App\Policies;

use App\Models\ItemCategory;
use App\Models\User;

class ItemCategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.view');
    }

    public function view(User $actor, ItemCategory $itemCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.create');
    }

    public function update(User $actor, ItemCategory $itemCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.update');
    }

    public function delete(User $actor, ItemCategory $itemCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.delete');
    }

    public function toggleStatus(User $actor, ItemCategory $itemCategory): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_categories.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
