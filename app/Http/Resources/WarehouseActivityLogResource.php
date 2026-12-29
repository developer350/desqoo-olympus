<?php

namespace App\Http\Resources;

use App\Models\WarehouseActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseActivityLog
 */
class WarehouseActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'warehouse_id' => $this->warehouse_id,
            'action' => $this->action,
            'description' => $this->description,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'performed_by' => $this->performed_by,
            'performer_name' => $this->relationLoaded('performer') ? $this->performer?->name : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('d M Y, H:i'),
        ];
    }
}
