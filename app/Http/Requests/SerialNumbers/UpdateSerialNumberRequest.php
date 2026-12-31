<?php

namespace App\Http\Requests\SerialNumbers;

use App\Models\SerialNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSerialNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SerialNumber|null $serialNumber */
        $serialNumber = $this->route('serialNumber');

        return $serialNumber !== null && ($this->user()?->can('update', $serialNumber) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'serial_number' => ['required', 'string', 'max:100'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'internal_reference' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:5000'],

            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'rack_id' => ['nullable', 'integer', 'exists:warehouse_racks,id'],
            'stock_status_id' => ['nullable', 'integer', 'exists:stock_statuses,id'],
        ];
    }
}
