<?php

namespace App\Http\Resources;

use App\Models\StorageLocationActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StorageLocationActivityLog
 */
class StorageLocationActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'storage_location_id' => $this->storage_location_id,
            'action' => $this->action,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'performer_name' => $this->whenLoaded('performer', fn (): string => $this->performer?->name ?? 'System', 'System'),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
