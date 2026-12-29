<?php

namespace App\Http\Resources;

use App\Models\StockStatusActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockStatusActivityLog
 */
class StockStatusActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'stock_status_id' => $this->stock_status_id,
            'action' => $this->action,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'performer_name' => $this->whenLoaded('performer', fn (): string => $this->performer?->name ?? 'System', 'System'),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
