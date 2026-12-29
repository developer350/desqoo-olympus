<?php

namespace App\Http\Resources;

use App\Models\StockStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockStatus
 */
class StockStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status_code' => $this->status_code,
            'status_name' => $this->status_name,
            'description' => $this->description,
            'status_color' => $this->status_color ?? '#10B981',
            'display_order' => (int) $this->display_order,
            'status' => $this->status,
            'available_for_production' => (bool) $this->available_for_production,
            'available_for_stock_issue' => (bool) $this->available_for_stock_issue,
            'available_for_transfer' => (bool) $this->available_for_transfer,
            'available_for_dispatch' => (bool) $this->available_for_dispatch,
            'allow_stock_reservation' => (bool) $this->allow_stock_reservation,
            'requires_quality_inspection' => (bool) $this->requires_quality_inspection,
            'requires_approval_to_release' => (bool) $this->requires_approval_to_release,
            'allow_stock_adjustment' => (bool) $this->allow_stock_adjustment,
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
