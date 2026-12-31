<?php

namespace App\Http\Resources;

use App\Models\SerialNumberActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SerialNumberActivityLog
 */
class SerialNumberActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'description' => $this->description,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'performer_name' => $this->whenLoaded('performer', fn (): ?string => $this->performer?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
