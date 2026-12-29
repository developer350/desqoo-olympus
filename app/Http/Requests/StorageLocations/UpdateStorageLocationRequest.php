<?php

namespace App\Http\Requests\StorageLocations;

use App\Enums\StorageLocationType;
use App\Models\StorageLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStorageLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $location = $this->route('storageLocation');

        return $location instanceof StorageLocation
            && ($this->user()?->can('update', $location) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'location_code' => ['sometimes', 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            'location_name' => ['sometimes', 'required', 'string', 'max:150'],
            'warehouse_id' => ['sometimes', 'required', 'integer', 'exists:warehouses,id'],
            'location_type' => ['sometimes', 'required', 'string', Rule::in(StorageLocationType::values())],
            'parent_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'zone_code' => ['nullable', 'string', 'max:40'],
            'aisle' => ['nullable', 'string', 'max:40'],
            'row' => ['nullable', 'string', 'max:40'],
            'area_name' => ['nullable', 'string', 'max:120'],
            'location_barcode' => ['nullable', 'string', 'max:100'],
            'qr_code' => ['nullable', 'string', 'max:500'],
            'allow_stock_receipt' => ['sometimes', 'boolean'],
            'allow_stock_issue' => ['sometimes', 'boolean'],
            'allow_stock_transfer' => ['sometimes', 'boolean'],
            'allow_production_issue' => ['sometimes', 'boolean'],
            'allow_finished_goods' => ['sometimes', 'boolean'],
            'allow_mixed_items' => ['sometimes', 'boolean'],
            'capacity_tracking' => ['sometimes', 'boolean'],
            'maximum_capacity' => ['nullable', 'numeric', 'gt:0', 'max:99999999999'],
            'capacity_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
