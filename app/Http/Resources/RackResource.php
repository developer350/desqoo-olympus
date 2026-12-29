<?php

namespace App\Http\Resources;

use App\Enums\RackType;
use App\Models\WarehouseRack;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseRack
 */
class RackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();

        return [
            'id' => $this->id,
            'rack_code' => $this->rack_code,
            'rack_name' => $this->rack_name,
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn (): ?array => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'warehouse_code' => $this->warehouse->warehouse_code,
                'warehouse_name' => $this->warehouse->warehouse_name,
                'status' => $this->warehouse->status,
            ] : null),
            'master_storage_location_id' => $this->master_storage_location_id,
            'storage_location' => $this->whenLoaded('masterStorageLocation', fn (): ?array => $this->masterStorageLocation ? [
                'id' => $this->masterStorageLocation->id,
                'location_code' => $this->masterStorageLocation->location_code,
                'location_name' => $this->masterStorageLocation->location_name,
                'status' => $this->masterStorageLocation->status,
            ] : null),
            'rack_type' => $this->rack_type,
            'rack_type_label' => RackType::labelFor($this->rack_type),
            'description' => $this->description,
            'zone_code' => $this->zone_code,
            'aisle' => $this->aisle,
            'row' => $this->row,
            'rack_number' => $this->rack_number,
            'shelf_count' => (int) $this->shelf_count,
            'bin_count' => (int) $this->bin_count,
            'shelves_count' => (int) ($this->shelves_count ?? 0),
            'bins_count' => (int) ($this->bins_count ?? 0),
            'capacity_tracking' => (bool) $this->capacity_tracking,
            'maximum_capacity' => $this->maximum_capacity !== null ? (string) $this->maximum_capacity : null,
            'capacity_unit_id' => $this->capacity_unit_id,
            'capacity_unit' => $this->whenLoaded('capacityUnit', fn (): ?array => $this->capacityUnit ? [
                'id' => $this->capacityUnit->id,
                'unit_code' => $this->capacityUnit->unit_code,
                'unit_name' => $this->capacityUnit->unit_name,
                'unit_symbol' => $this->capacityUnit->unit_symbol,
            ] : null),
            'max_weight_per_shelf' => $this->max_weight_per_shelf !== null ? (string) $this->max_weight_per_shelf : null,
            'display_order' => (int) $this->display_order,
            'remarks' => $this->remarks,
            'status' => $this->status,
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
