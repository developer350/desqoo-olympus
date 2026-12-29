<?php

namespace App\Http\Resources;

use App\Models\Warehouse;
use App\Services\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Warehouse
 */
class WarehouseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $storageLocationsCount = $this->storage_locations_count ?? ($this->relationLoaded('storageLocations') ? $this->storageLocations->count() : 0);
        $racksCount = $this->racks_count ?? ($this->relationLoaded('racks') ? $this->racks->count() : 0);
        $linkedCount = app(WarehouseService::class)->countLinkedRecords($this->resource);

        $addressParts = array_filter([
            $this->address_line_1,
            $this->address_line_2,
            $this->city,
            $this->district && $this->district !== $this->city ? $this->district : null,
            $this->state,
            $this->pin_code,
            $this->country,
        ]);

        return [
            'id' => $this->id,
            'warehouse_code' => $this->warehouse_code,
            'warehouse_name' => $this->warehouse_name,
            'warehouse_type' => $this->warehouse_type?->value ?? 'general',
            'warehouse_type_label' => $this->warehouse_type?->label() ?? 'General',
            'description' => $this->description,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'country' => $this->country,
            'state' => $this->state,
            'district' => $this->district,
            'city' => $this->city,
            'pin_code' => $this->pin_code,
            'formatted_address' => implode(', ', $addressParts),
            'contact_person' => $this->contact_person,
            'contact_number' => $this->contact_number,
            'email' => $this->email,
            'allow_stock_receipt' => (bool) $this->allow_stock_receipt,
            'allow_stock_issue' => (bool) $this->allow_stock_issue,
            'allow_stock_transfer' => (bool) $this->allow_stock_transfer,
            'allow_production_issue' => (bool) $this->allow_production_issue,
            'allow_finished_goods_storage' => (bool) $this->allow_finished_goods_storage,
            'allow_negative_stock' => (bool) $this->allow_negative_stock,
            'is_default' => (bool) $this->is_default,
            'track_storage_locations' => (bool) $this->track_storage_locations,
            'track_rack_shelf_bin' => (bool) $this->track_rack_shelf_bin,
            'display_order' => (int) $this->display_order,
            'remarks' => $this->remarks,
            'status' => $this->status,
            'storage_locations_count' => (int) $storageLocationsCount,
            'racks_count' => (int) $racksCount,
            'linked_records_count' => $linkedCount,
            'has_dependencies' => $linkedCount > 0,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator_name' => $this->relationLoaded('creator') ? $this->creator?->name : null,
            'updater_name' => $this->relationLoaded('updater') ? $this->updater?->name : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('d M Y'),
            'updated_at_formatted' => $this->updated_at?->format('d M Y, H:i'),
            'can' => [
                'view' => $actor !== null && $actor->can('view', $this->resource),
                'update' => $actor !== null && $actor->can('update', $this->resource),
                'delete' => $actor !== null && $actor->can('delete', $this->resource),
                'toggle_status' => $actor !== null && $actor->can('toggleStatus', $this->resource),
            ],
        ];
    }
}
