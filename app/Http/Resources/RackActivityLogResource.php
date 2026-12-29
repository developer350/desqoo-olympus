<?php

namespace App\Http\Resources;

use App\Models\WarehouseRackActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WarehouseRackActivityLog
 */
class RackActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rack_id' => $this->rack_id,
            'action' => $this->action,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'performer_name' => $this->performer?->name ?? 'System',
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
