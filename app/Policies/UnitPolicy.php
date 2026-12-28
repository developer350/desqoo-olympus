<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.view');
    }

    public function view(User $actor, Unit $unit): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.create');
    }

    public function update(User $actor, Unit $unit): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.update');
    }

    public function delete(User $actor, Unit $unit): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.delete');
    }

    public function toggleStatus(User $actor, Unit $unit): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('units.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
