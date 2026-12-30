<?php

namespace App\Policies;

use App\Models\ItemType;
use App\Models\User;

class ItemTypePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.view');
    }

    public function view(User $actor, ItemType $itemType): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.create');
    }

    public function update(User $actor, ItemType $itemType): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.update');
    }

    public function delete(User $actor, ItemType $itemType): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.delete');
    }

    public function toggleStatus(User $actor, ItemType $itemType): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('item_types.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
