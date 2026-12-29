<?php

namespace App\Http\Resources;

use App\Models\WarehouseRack;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseRack
 */
class WarehouseRackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'warehouse_id' => $this->warehouse_id,
            'storage_location_id' => $this->storage_location_id,
            'storage_location' => $this->whenLoaded('storageLocation', fn (): ?array => $this->storageLocation !== null ? [
                'id' => $this->storageLocation->id,
                'location_code' => $this->storageLocation->location_code,
                'location_name' => $this->storageLocation->location_name,
                'status' => $this->storageLocation->status,
            ] : null),
            'rack_code' => $this->rack_code,
            'rack_name' => $this->rack_name,
            'rack_type' => $this->rack_type,
            'aisle' => $this->aisle,
            'shelf_count' => (int) $this->shelf_count,
            'bin_count' => (int) $this->bin_count,
            'description' => $this->description,
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'created_at_formatted' => $this->created_at?->format('d M Y'),
            'updated_at_formatted' => $this->updated_at?->format('d M Y, H:i'),
        ];
    }
}
