<?php

namespace App\Http\Requests\SerialNumbers;

use App\Enums\SerialLifecycleStatus;
use App\Models\SerialNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSerialNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SerialNumber::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $initialStates = array_map(
            static fn (SerialLifecycleStatus $status): string => $status->value,
            SerialLifecycleStatus::allowedInitialStates(),
        );

        return [
            'serial_number' => ['required', 'string', 'max:100'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'internal_reference' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'lifecycle_status' => ['nullable', 'string', Rule::in($initialStates)],

            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'rack_id' => ['nullable', 'integer', 'exists:warehouse_racks,id'],
            'stock_status_id' => ['nullable', 'integer', 'exists:stock_statuses,id'],
        ];
    }
}
