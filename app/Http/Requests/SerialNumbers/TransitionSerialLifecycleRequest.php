<?php

namespace App\Http\Requests\SerialNumbers;

use App\Enums\SerialLifecycleStatus;
use App\Models\SerialNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionSerialLifecycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SerialNumber|null $serialNumber */
        $serialNumber = $this->route('serialNumber');

        return $serialNumber !== null && ($this->user()?->can('transitionStatus', $serialNumber) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lifecycle_status' => ['required', 'string', Rule::in(SerialLifecycleStatus::values())],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'rack_id' => ['nullable', 'integer', 'exists:warehouse_racks,id'],
            'stock_status_id' => ['nullable', 'integer', 'exists:stock_statuses,id'],
            'reason' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
