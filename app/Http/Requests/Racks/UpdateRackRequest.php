<?php

namespace App\Http\Requests\Racks;

use App\Enums\RackType;
use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRackRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var WarehouseRack|null $rack */
        $rack = $this->route('rack');

        return $rack !== null && ($this->user()?->can('update', $rack) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'rack_code' => $this->input('rack_code') !== null ? strtoupper(trim((string) $this->input('rack_code'))) : null,
            'rack_name' => trim((string) $this->input('rack_name', '')),
            'zone_code' => $this->input('zone_code') !== null ? trim((string) $this->input('zone_code')) : null,
            'aisle' => $this->input('aisle') !== null ? trim((string) $this->input('aisle')) : null,
            'row' => $this->input('row') !== null ? trim((string) $this->input('row')) : null,
            'rack_number' => $this->input('rack_number') !== null ? strtoupper(trim((string) $this->input('rack_number'))) : null,
            'capacity_tracking' => $this->boolean('capacity_tracking'),
            'maximum_capacity' => $this->input('maximum_capacity') === '' ? null : $this->input('maximum_capacity'),
            'capacity_unit_id' => $this->input('capacity_unit_id') === '' ? null : $this->input('capacity_unit_id'),
            'max_weight_per_shelf' => $this->input('max_weight_per_shelf') === '' ? null : $this->input('max_weight_per_shelf'),
            'display_order' => $this->input('display_order') === '' || $this->input('display_order') === null ? 0 : (int) $this->input('display_order'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'master_storage_location_id' => ['required', 'integer', 'exists:storage_locations,id'],
            'rack_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            'rack_name' => ['required', 'string', 'max:120'],
            'rack_type' => ['required', 'string', Rule::in(RackType::values())],
            'description' => ['nullable', 'string', 'max:1000'],
            'zone_code' => ['nullable', 'string', 'max:40'],
            'aisle' => ['nullable', 'string', 'max:40'],
            'row' => ['nullable', 'string', 'max:40'],
            'rack_number' => ['nullable', 'string', 'max:40'],
            'shelf_count' => ['required', 'integer', 'min:1', 'max:500'],
            'bin_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'capacity_tracking' => ['required', 'boolean'],
            'maximum_capacity' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.999'],
            'capacity_unit_id' => ['nullable', 'integer', 'exists:units,id', 'required_with:maximum_capacity'],
            'max_weight_per_shelf' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.999'],
            'display_order' => ['nullable', 'integer', 'min:-99999', 'max:99999'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'master_storage_location_id' => 'storage location',
            'capacity_unit_id' => 'capacity unit',
            'shelf_count' => 'number of shelves / levels',
            'bin_count' => 'number of bins',
        ];
    }
}
