<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.view');
    }

    public function view(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.create');
    }

    public function update(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.update');
    }

    public function delete(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.delete');
    }

    public function toggleStatus(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('items.export');
    }

    public function viewStock(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor)
            && $actor->hasPermission('items.view')
            && $actor->hasPermission('items.view_stock');
    }

    public function viewAttachments(User $actor, Item $item): bool
    {
        return $this->isEligibleActor($actor)
            && $actor->hasPermission('items.view')
            && $actor->hasPermission('items.view_attachments');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
