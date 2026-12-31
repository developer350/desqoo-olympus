<?php

namespace App\Policies;

use App\Models\SerialNumber;
use App\Models\User;

class SerialNumberPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.view');
    }

    public function view(User $actor, SerialNumber $serialNumber): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.view');
    }

    public function create(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.create');
    }

    public function update(User $actor, SerialNumber $serialNumber): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.update');
    }

    public function delete(User $actor, SerialNumber $serialNumber): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.delete');
    }

    public function transitionStatus(User $actor, SerialNumber $serialNumber): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.transition_status');
    }

    public function export(User $actor): bool
    {
        return $this->isEligibleActor($actor) && $actor->hasPermission('serial_numbers.export');
    }

    public function viewAttachments(User $actor, SerialNumber $serialNumber): bool
    {
        return $this->isEligibleActor($actor)
            && $actor->hasPermission('serial_numbers.view')
            && $actor->hasPermission('serial_numbers.view_attachments');
    }

    private function isEligibleActor(User $actor): bool
    {
        return $actor->is_active && ! $actor->trashed();
    }
}
