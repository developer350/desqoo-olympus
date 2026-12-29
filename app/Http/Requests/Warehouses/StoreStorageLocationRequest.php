<?php

namespace App\Http\Requests\Warehouses;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStorageLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $warehouse = $this->route('warehouse');

        return $warehouse !== null && ($this->user()?->can('update', $warehouse) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'location_code' => is_string($this->input('location_code')) ? strtoupper(trim($this->input('location_code'))) : $this->input('location_code'),
            'location_name' => is_string($this->input('location_name')) ? trim($this->input('location_name')) : $this->input('location_name'),
            'location_type' => $this->input('location_type', 'zone'),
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
            'location_code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/'],
            'location_name' => ['required', 'string', 'max:120'],
            'location_type' => ['required', 'string', Rule::in(['zone', 'bay', 'floor', 'cold_room', 'quarantine', 'staging', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'display_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
