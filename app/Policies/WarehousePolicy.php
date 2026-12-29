<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;

class WarehousePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.view');
    }

    public function view(User $actor, Warehouse $warehouse): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.create');
    }

    public function update(User $actor, Warehouse $warehouse): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.update');
    }

    public function delete(User $actor, Warehouse $warehouse): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.delete');
    }

    public function toggleStatus(User $actor, Warehouse $warehouse): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('warehouses.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
