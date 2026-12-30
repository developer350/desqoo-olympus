<?php

namespace App\Http\Resources;

use App\Models\ItemActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItemActivityLog
 */
class ItemActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'action' => $this->action,
            'description' => $this->description,
            'metadata' => $this->metadata ?? [],
            'performed_by' => $this->performed_by,
            'performer_name' => $this->whenLoaded('performer', fn (): ?string => $this->performer?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
