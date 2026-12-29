<?php

namespace App\Http\Resources;

use App\Models\StorageLocation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StorageLocation
 */
class StorageLocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();

        return [
            'id' => $this->id,
            'location_code' => $this->location_code,
            'location_name' => $this->location_name,
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn (): ?array => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'warehouse_code' => $this->warehouse->warehouse_code,
                'warehouse_name' => $this->warehouse->warehouse_name,
                'status' => $this->warehouse->status,
            ] : null),
            'parent_location_id' => $this->parent_location_id,
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent ? [
                'id' => $this->parent->id,
                'location_code' => $this->parent->location_code,
                'location_name' => $this->parent->location_name,
                'status' => $this->parent->status,
            ] : null),
            'location_type' => $this->location_type->value,
            'location_type_label' => $this->location_type->label(),
            'description' => $this->description,
            'zone_code' => $this->zone_code,
            'aisle' => $this->aisle,
            'row' => $this->row,
            'area_name' => $this->area_name,
            'allow_stock_receipt' => (bool) $this->allow_stock_receipt,
            'allow_stock_issue' => (bool) $this->allow_stock_issue,
            'allow_stock_transfer' => (bool) $this->allow_stock_transfer,
            'allow_production_issue' => (bool) $this->allow_production_issue,
            'allow_finished_goods' => (bool) $this->allow_finished_goods,
            'allow_mixed_items' => (bool) $this->allow_mixed_items,
            'capacity_tracking' => (bool) $this->capacity_tracking,
            'maximum_capacity' => $this->maximum_capacity !== null ? (string) $this->maximum_capacity : null,
            'capacity_unit_id' => $this->capacity_unit_id,
            'capacity_unit' => $this->whenLoaded('capacityUnit', fn (): ?array => $this->capacityUnit ? [
                'id' => $this->capacityUnit->id,
                'unit_code' => $this->capacityUnit->unit_code,
                'unit_name' => $this->capacityUnit->unit_name,
                'unit_symbol' => $this->capacityUnit->unit_symbol,
            ] : null),
            'display_order' => (int) $this->display_order,
            'remarks' => $this->remarks,
            'status' => $this->status,
            'racks_count' => (int) ($this->racks_count ?? 0),
            'children_count' => (int) ($this->children_count ?? 0),
            'items_count' => 0,
            'created_by' => $this->whenLoaded('creator', fn (): ?array => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
                'email' => $this->creator->email,
            ] : null),
            'updated_by' => $this->whenLoaded('updater', fn (): ?array => $this->updater ? [
                'id' => $this->updater->id,
                'name' => $this->updater->name,
                'email' => $this->updater->email,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
            'can' => [
                'view' => $actor?->can('view', $this->resource) ?? false,
                'update' => $actor?->can('update', $this->resource) ?? false,
                'delete' => $actor?->can('delete', $this->resource) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $this->resource) ?? false,
            ],
        ];
    }
}
