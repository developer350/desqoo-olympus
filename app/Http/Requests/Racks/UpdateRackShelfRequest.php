<?php

namespace App\Http\Requests\Racks;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRackShelfRequest extends FormRequest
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
            'shelf_code' => strtoupper(trim((string) $this->input('shelf_code', ''))),
            'shelf_name' => trim((string) $this->input('shelf_name', '')),
            'max_weight' => $this->input('max_weight') === '' ? null : $this->input('max_weight'),
            'max_capacity' => $this->input('max_capacity') === '' ? null : $this->input('max_capacity'),
            'display_order' => $this->input('display_order') === '' || $this->input('display_order') === null ? 0 : (int) $this->input('display_order'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shelf_code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'shelf_name' => ['required', 'string', 'max:120'],
            'level_number' => ['required', 'integer', 'min:1', 'max:500'],
            'max_weight' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.999'],
            'max_capacity' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.999'],
            'description' => ['nullable', 'string', 'max:500'],
            'display_order' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
