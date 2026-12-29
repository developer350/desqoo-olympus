<?php

namespace App\Policies;

use App\Models\StockStatus;
use App\Models\User;

class StockStatusPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.view');
    }

    public function view(User $actor, StockStatus $stockStatus): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.create');
    }

    public function update(User $actor, StockStatus $stockStatus): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.update');
    }

    public function delete(User $actor, StockStatus $stockStatus): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.delete');
    }

    public function toggleStatus(User $actor, StockStatus $stockStatus): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.toggle_status');
    }

    public function import(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.import');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('stock_statuses.export');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
