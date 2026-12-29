<?php

namespace App\Http\Requests\Racks;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRackBinRequest extends FormRequest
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
            'bin_code' => strtoupper(trim((string) $this->input('bin_code', ''))),
            'bin_name' => trim((string) $this->input('bin_name', '')),
            'shelf_id' => $this->input('shelf_id') === '' ? null : $this->input('shelf_id'),
            'bin_barcode' => $this->input('bin_barcode') === '' ? null : trim((string) $this->input('bin_barcode')),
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
            'shelf_id' => ['nullable', 'integer', 'exists:warehouse_rack_shelves,id'],
            'bin_code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'bin_name' => ['required', 'string', 'max:120'],
            'bin_barcode' => ['nullable', 'string', 'max:100'],
            'max_capacity' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.999'],
            'description' => ['nullable', 'string', 'max:500'],
            'display_order' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
