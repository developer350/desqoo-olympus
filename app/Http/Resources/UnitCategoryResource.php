<?php

namespace App\Http\Resources;

use App\Models\UnitCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UnitCategory
 */
class UnitCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $unitsCount = $this->units_count ?? ($this->relationLoaded('units') ? $this->units->count() : 0);
        $activeUnitsCount = $this->active_units_count ?? ($this->relationLoaded('activeUnits') ? $this->activeUnits->count() : 0);

        return [
            'id' => $this->id,
            'category_code' => $this->category_code,
            'category_name' => $this->category_name,
            'description' => $this->description,
            'allows_standard_conversion' => (bool) $this->allows_standard_conversion,
            'display_order' => $this->display_order,
            'status' => $this->status,
            'units_count' => (int) $unitsCount,
            'active_units_count' => (int) $activeUnitsCount,
            'has_dependencies' => $unitsCount > 0,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator_name' => $this->relationLoaded('creator') ? $this->creator?->name : null,
            'updater_name' => $this->relationLoaded('updater') ? $this->updater?->name : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('d M Y'),
            'updated_at_formatted' => $this->updated_at?->format('d M Y, H:i'),
            'can' => [
                'view' => $actor !== null && $actor->can('view', $this->resource),
                'update' => $actor !== null && $actor->can('update', $this->resource),
                'delete' => $actor !== null && $actor->can('delete', $this->resource),
                'toggle_status' => $actor !== null && $actor->can('toggleStatus', $this->resource),
            ],
        ];
    }
}
