<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WarehouseRack;

class RackPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.view');
    }

    public function view(User $actor, WarehouseRack $rack): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.create');
    }

    public function update(User $actor, WarehouseRack $rack): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.update');
    }

    public function delete(User $actor, WarehouseRack $rack): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.delete');
    }

    public function toggleStatus(User $actor, WarehouseRack $rack): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('racks.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
