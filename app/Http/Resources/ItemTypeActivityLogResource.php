<?php

namespace App\Http\Resources;

use App\Models\ItemTypeActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItemTypeActivityLog
 */
class ItemTypeActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_type_id' => $this->item_type_id,
            'action' => $this->action,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'performer_name' => $this->whenLoaded('performer', fn (): string => $this->performer?->name ?? 'System', 'System'),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
