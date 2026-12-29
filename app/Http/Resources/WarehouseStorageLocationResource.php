<?php

namespace App\Http\Resources;

use App\Models\WarehouseStorageLocation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseStorageLocation
 */
class WarehouseStorageLocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $racksCount = $this->racks_count ?? ($this->relationLoaded('racks') ? $this->racks->count() : 0);

        return [
            'id' => $this->id,
            'warehouse_id' => $this->warehouse_id,
            'location_code' => $this->location_code,
            'location_name' => $this->location_name,
            'location_type' => $this->location_type,
            'description' => $this->description,
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'racks_count' => (int) $racksCount,
            'created_at_formatted' => $this->created_at?->format('d M Y'),
            'updated_at_formatted' => $this->updated_at?->format('d M Y, H:i'),
        ];
    }
}
