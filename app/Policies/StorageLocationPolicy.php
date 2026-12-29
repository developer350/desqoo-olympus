<?php

namespace App\Policies;

use App\Models\StorageLocation;
use App\Models\User;

class StorageLocationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.view');
    }

    public function view(User $actor, StorageLocation $storageLocation): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.create');
    }

    public function update(User $actor, StorageLocation $storageLocation): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.update');
    }

    public function delete(User $actor, StorageLocation $storageLocation): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.delete');
    }

    public function toggleStatus(User $actor, StorageLocation $storageLocation): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('storage_locations.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
