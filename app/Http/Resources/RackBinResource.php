<?php

namespace App\Http\Resources;

use App\Models\WarehouseRackBin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseRackBin
 */
class RackBinResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rack_id' => $this->rack_id,
            'shelf_id' => $this->shelf_id,
            'shelf' => $this->whenLoaded('shelf', fn (): ?array => $this->shelf ? [
                'id' => $this->shelf->id,
                'shelf_code' => $this->shelf->shelf_code,
                'shelf_name' => $this->shelf->shelf_name,
                'level_number' => (int) $this->shelf->level_number,
            ] : null),
            'bin_code' => $this->bin_code,
            'bin_name' => $this->bin_name,
            'bin_barcode' => $this->bin_barcode,
            'max_capacity' => $this->max_capacity !== null ? (string) $this->max_capacity : null,
            'description' => $this->description,
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
        ];
    }
}
