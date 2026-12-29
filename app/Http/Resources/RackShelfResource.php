<?php

namespace App\Http\Resources;

use App\Models\WarehouseRackShelf;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseRackShelf
 */
class RackShelfResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rack_id' => $this->rack_id,
            'shelf_code' => $this->shelf_code,
            'shelf_name' => $this->shelf_name,
            'level_number' => (int) $this->level_number,
            'max_weight' => $this->max_weight !== null ? (string) $this->max_weight : null,
            'max_capacity' => $this->max_capacity !== null ? (string) $this->max_capacity : null,
            'description' => $this->description,
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'bins_count' => (int) ($this->bins_count ?? 0),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
        ];
    }
}
