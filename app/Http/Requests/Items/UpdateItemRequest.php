<?php

namespace App\Http\Requests\Items;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof Item && ($this->user()?->can('update', $item) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'item_name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'item_category_id' => ['required', 'integer', 'exists:item_categories,id'],
            'item_type_id' => ['required', 'integer', 'exists:item_types,id'],
            'item_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=1,min_height=1,max_width=4096,max_height=4096'],
            'remove_image' => ['nullable', 'boolean'],
            'internal_reference' => ['nullable', 'string', 'max:100'],
            'hsn_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\s\-]*$/'],
            'display_order' => ['nullable', 'integer', 'min:-999999', 'max:999999'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],

            // Section B: Unit Configuration
            'stock_uom_id' => ['nullable', 'integer', 'exists:units,id'],
            'purchase_uom_id' => ['nullable', 'integer', 'exists:units,id'],
            'production_uom_id' => ['nullable', 'integer', 'exists:units,id'],
            'sales_uom_id' => ['nullable', 'integer', 'exists:units,id'],
            'allow_decimal_quantity' => ['boolean'],
            'decimal_precision' => ['nullable', 'integer', 'min:0', 'max:6'],

            // Section C: Inventory Configuration
            'maintain_stock' => ['boolean'],
            'allow_purchase' => ['boolean'],
            'allow_stock_issue' => ['boolean'],
            'allow_stock_transfer' => ['boolean'],
            'allow_stock_adjustment' => ['boolean'],
            'allow_negative_stock' => ['boolean'],
            'track_batch_lot' => ['boolean'],
            'track_serial_number' => ['boolean'],
            'default_stock_status_id' => ['nullable', 'integer', 'exists:stock_statuses,id'],

            // Section D: Purchase Configuration
            'minimum_purchase_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'minimum_order_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'purchase_description' => ['nullable', 'string', 'max:5000'],

            // Section E: Production Configuration (No BOM fields)
            'can_be_produced' => ['boolean'],
            'can_be_used_in_production' => ['boolean'],
            'production_issue_allowed' => ['boolean'],
            'production_description' => ['nullable', 'string', 'max:5000'],

            // Section F: Stock Control
            'minimum_stock_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'maximum_stock_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'reorder_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'safety_stock' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'default_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'default_storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'default_rack_id' => ['nullable', 'integer', 'exists:warehouse_racks,id'],
        ];
    }
}
