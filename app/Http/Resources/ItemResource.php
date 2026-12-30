<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_code' => $this->item_code,
            'item_name' => $this->item_name,
            'short_name' => $this->short_name,
            'description' => $this->description,
            'item_category_id' => $this->item_category_id,
            'category_name' => $this->whenLoaded('category', fn (): ?string => $this->category?->category_name),
            'category_code' => $this->whenLoaded('category', fn (): ?string => $this->category?->category_code),
            'item_type_id' => $this->item_type_id,
            'item_type_name' => $this->whenLoaded('itemType', fn (): ?string => $this->itemType?->item_type_name),
            'item_type_code' => $this->whenLoaded('itemType', fn (): ?string => $this->itemType?->item_type_code),
            'item_type_color' => $this->whenLoaded('itemType', fn (): ?string => $this->itemType?->status_color),
            'item_image' => $this->item_image,
            'image_url' => $this->item_image !== null ? Storage::disk('public')->url($this->item_image) : null,
            'internal_reference' => $this->internal_reference,
            'hsn_code' => $this->hsn_code,
            'display_order' => (int) $this->display_order,
            'remarks' => $this->remarks,
            'status' => $this->status,

            // Unit Configuration
            'stock_uom_id' => $this->stock_uom_id,
            'stock_uom_name' => $this->whenLoaded('stockUom', fn (): ?string => $this->stockUom?->unit_name),
            'stock_uom_symbol' => $this->whenLoaded('stockUom', fn (): ?string => $this->stockUom?->unit_symbol),
            'stock_uom_code' => $this->whenLoaded('stockUom', fn (): ?string => $this->stockUom?->unit_code),
            'purchase_uom_id' => $this->purchase_uom_id,
            'purchase_uom_name' => $this->whenLoaded('purchaseUom', fn (): ?string => $this->purchaseUom?->unit_name),
            'purchase_uom_symbol' => $this->whenLoaded('purchaseUom', fn (): ?string => $this->purchaseUom?->unit_symbol),
            'production_uom_id' => $this->production_uom_id,
            'production_uom_name' => $this->whenLoaded('productionUom', fn (): ?string => $this->productionUom?->unit_name),
            'production_uom_symbol' => $this->whenLoaded('productionUom', fn (): ?string => $this->productionUom?->unit_symbol),
            'sales_uom_id' => $this->sales_uom_id,
            'sales_uom_name' => $this->whenLoaded('salesUom', fn (): ?string => $this->salesUom?->unit_name),
            'sales_uom_symbol' => $this->whenLoaded('salesUom', fn (): ?string => $this->salesUom?->unit_symbol),
            'allow_decimal_quantity' => (bool) $this->allow_decimal_quantity,
            'decimal_precision' => (int) $this->decimal_precision,

            // Inventory Configuration
            'maintain_stock' => (bool) $this->maintain_stock,
            'allow_purchase' => (bool) $this->allow_purchase,
            'allow_stock_issue' => (bool) $this->allow_stock_issue,
            'allow_stock_transfer' => (bool) $this->allow_stock_transfer,
            'allow_stock_adjustment' => (bool) $this->allow_stock_adjustment,
            'allow_negative_stock' => (bool) $this->allow_negative_stock,
            'track_batch_lot' => (bool) $this->track_batch_lot,
            'track_serial_number' => (bool) $this->track_serial_number,
            'default_stock_status_id' => $this->default_stock_status_id,
            'default_stock_status_name' => $this->whenLoaded('defaultStockStatus', fn (): ?string => $this->defaultStockStatus?->status_name),
            'default_stock_status_color' => $this->whenLoaded('defaultStockStatus', fn (): ?string => $this->defaultStockStatus?->status_color),

            // Purchase Configuration
            'minimum_purchase_quantity' => $this->minimum_purchase_quantity,
            'minimum_order_quantity' => $this->minimum_order_quantity,
            'lead_time_days' => $this->lead_time_days,
            'preferred_supplier_id' => $this->preferred_supplier_id,
            'purchase_description' => $this->purchase_description,

            // Production Configuration
            'can_be_produced' => (bool) $this->can_be_produced,
            'can_be_used_in_production' => (bool) $this->can_be_used_in_production,
            'production_issue_allowed' => (bool) $this->production_issue_allowed,
            'production_description' => $this->production_description,

            // Stock Control
            'minimum_stock_level' => $this->minimum_stock_level,
            'maximum_stock_level' => $this->maximum_stock_level,
            'reorder_level' => $this->reorder_level,
            'reorder_quantity' => $this->reorder_quantity,
            'safety_stock' => $this->safety_stock,
            'default_warehouse_id' => $this->default_warehouse_id,
            'default_warehouse_name' => $this->whenLoaded('defaultWarehouse', fn (): ?string => $this->defaultWarehouse?->warehouse_name),
            'default_warehouse_code' => $this->whenLoaded('defaultWarehouse', fn (): ?string => $this->defaultWarehouse?->warehouse_code),
            'default_storage_location_id' => $this->default_storage_location_id,
            'default_storage_location_name' => $this->whenLoaded('defaultStorageLocation', fn (): ?string => $this->defaultStorageLocation?->location_name),
            'default_storage_location_code' => $this->whenLoaded('defaultStorageLocation', fn (): ?string => $this->defaultStorageLocation?->location_code),
            'default_rack_id' => $this->default_rack_id,
            'default_rack_name' => $this->whenLoaded('defaultRack', fn (): ?string => $this->defaultRack?->rack_name),
            'default_rack_code' => $this->whenLoaded('defaultRack', fn (): ?string => $this->defaultRack?->rack_code),

            'current_stock' => $this->getAttribute('current_stock'),

            // Audit
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator_name' => $this->whenLoaded('creator', fn (): ?string => $this->creator?->name),
            'updater_name' => $this->whenLoaded('updater', fn (): ?string => $this->updater?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
        ];
    }
}
