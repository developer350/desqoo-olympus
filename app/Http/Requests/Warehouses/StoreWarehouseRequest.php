<?php

namespace App\Http\Requests\Warehouses;

use App\Enums\WarehouseType;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Warehouse::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rawCode = $this->input('warehouse_code');
        $code = is_string($rawCode) ? strtoupper(trim($rawCode)) : null;

        $this->merge([
            'warehouse_code' => $code !== '' ? $code : null,
            'warehouse_name' => is_string($this->input('warehouse_name')) ? trim($this->input('warehouse_name')) : $this->input('warehouse_name'),
            'email' => is_string($this->input('email')) && trim($this->input('email')) !== '' ? trim($this->input('email')) : null,
            'allow_stock_receipt' => $this->has('allow_stock_receipt') ? $this->boolean('allow_stock_receipt') : true,
            'allow_stock_issue' => $this->has('allow_stock_issue') ? $this->boolean('allow_stock_issue') : true,
            'allow_stock_transfer' => $this->has('allow_stock_transfer') ? $this->boolean('allow_stock_transfer') : true,
            'allow_production_issue' => $this->boolean('allow_production_issue'),
            'allow_finished_goods_storage' => $this->boolean('allow_finished_goods_storage'),
            'allow_negative_stock' => $this->boolean('allow_negative_stock'),
            'is_default' => $this->boolean('is_default'),
            'track_storage_locations' => $this->boolean('track_storage_locations'),
            'track_rack_shelf_bin' => $this->boolean('track_rack_shelf_bin'),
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
            'warehouse_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', 'unique:warehouses,warehouse_code'],
            'warehouse_name' => ['required', 'string', 'max:150'],
            'warehouse_type' => ['required', 'string', Rule::in(WarehouseType::values())],
            'description' => ['nullable', 'string', 'max:2000'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'pin_code' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'allow_stock_receipt' => ['required', 'boolean'],
            'allow_stock_issue' => ['required', 'boolean'],
            'allow_stock_transfer' => ['required', 'boolean'],
            'allow_production_issue' => ['required', 'boolean'],
            'allow_finished_goods_storage' => ['required', 'boolean'],
            'allow_negative_stock' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'track_storage_locations' => ['required', 'boolean'],
            'track_rack_shelf_bin' => ['required', 'boolean'],
            'display_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
