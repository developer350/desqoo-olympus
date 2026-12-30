<?php

namespace App\Http\Resources;

use App\Models\ItemType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItemType
 */
class ItemTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_type_code' => $this->item_type_code,
            'item_type_name' => $this->item_type_name,
            'system_key' => $this->system_key,
            'description' => $this->description,
            'status_color' => $this->status_color ?? '#3B82F6',
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'maintain_stock' => (bool) $this->maintain_stock,
            'allow_purchase' => (bool) $this->allow_purchase,
            'allow_production' => (bool) $this->allow_production,
            'allow_stock_issue' => (bool) $this->allow_stock_issue,
            'allow_stock_transfer' => (bool) $this->allow_stock_transfer,
            'allow_stock_adjustment' => (bool) $this->allow_stock_adjustment,
            'allow_negative_stock' => (bool) $this->allow_negative_stock,
            'track_batch_lot' => (bool) $this->track_batch_lot,
            'track_serial_number' => (bool) $this->track_serial_number,
            'can_be_used_as_bom_component' => (bool) $this->can_be_used_as_bom_component,
            'can_be_produced' => (bool) $this->can_be_produced,
            'can_be_used_in_production' => (bool) $this->can_be_used_in_production,
            'can_be_dispatched' => (bool) $this->can_be_dispatched,
            'linked_items_count' => (int) ($this->getAttribute('linked_items_count') ?? 0),
            'remarks' => $this->remarks,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator_name' => $this->whenLoaded('creator', fn (): ?string => $this->creator?->name),
            'updater_name' => $this->whenLoaded('updater', fn (): ?string => $this->updater?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
        ];
    }
}
