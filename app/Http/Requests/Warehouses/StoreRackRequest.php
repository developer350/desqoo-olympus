<?php

namespace App\Http\Requests\Warehouses;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRackRequest extends FormRequest
{
    public function authorize(): bool
    {
        $warehouse = $this->route('warehouse');

        return $warehouse !== null && ($this->user()?->can('update', $warehouse) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'rack_code' => is_string($this->input('rack_code')) ? strtoupper(trim($this->input('rack_code'))) : $this->input('rack_code'),
            'rack_name' => is_string($this->input('rack_name')) ? trim($this->input('rack_name')) : $this->input('rack_name'),
            'storage_location_id' => $this->input('storage_location_id') !== '' ? $this->input('storage_location_id') : null,
            'rack_type' => $this->input('rack_type', 'rack'),
            'shelf_count' => $this->input('shelf_count', 1),
            'bin_count' => $this->input('bin_count', 1),
            'display_order' => $this->input('display_order', 0),
            'status' => $this->input('status', 'active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'storage_location_id' => ['nullable', 'integer', 'exists:warehouse_storage_locations,id'],
            'rack_code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/'],
            'rack_name' => ['required', 'string', 'max:120'],
            'rack_type' => ['required', 'string', Rule::in(['rack', 'shelf', 'bin', 'pallet_rack', 'cantilever', 'other'])],
            'aisle' => ['nullable', 'string', 'max:40'],
            'shelf_count' => ['required', 'integer', 'min:1', 'max:500'],
            'bin_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'display_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
