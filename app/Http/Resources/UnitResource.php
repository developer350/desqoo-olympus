<?php

namespace App\Http\Resources;

use App\Models\Unit;
use App\Services\UnitService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Unit
 */
class UnitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $derivedUnitsCount = $this->derived_units_count ?? ($this->relationLoaded('derivedUnits') ? $this->derivedUnits->count() : 0);
        $itemCategoriesCount = $this->item_categories_count ?? ($this->relationLoaded('itemCategories') ? $this->itemCategories->count() : 0);
        $linkedCount = app(UnitService::class)->countLinkedItems($this->resource);

        $trimmedFactor = rtrim(rtrim((string) $this->conversion_factor, '0'), '.');
        if ($trimmedFactor === '') {
            $trimmedFactor = '0';
        }

        return [
            'id' => $this->id,
            'unit_code' => $this->unit_code,
            'unit_name' => $this->unit_name,
            'unit_symbol' => $this->unit_symbol,
            'is_base_unit' => (bool) $this->is_base_unit,
            'base_unit_id' => $this->base_unit_id,
            'base_unit' => $this->whenLoaded('baseUnit', fn (): ?array => $this->baseUnit !== null ? [
                'id' => $this->baseUnit->id,
                'unit_code' => $this->baseUnit->unit_code,
                'unit_name' => $this->baseUnit->unit_name,
                'unit_symbol' => $this->baseUnit->unit_symbol,
                'status' => $this->baseUnit->status,
            ] : null),
            'conversion_factor' => $trimmedFactor,
            'conversion_factor_raw' => (string) $this->conversion_factor,
            'is_variable_factor' => (bool) $this->is_variable_factor,
            'decimal_precision' => (int) $this->decimal_precision,
            'allow_decimal_quantity' => (bool) $this->allow_decimal_quantity,
            'display_order' => (int) $this->display_order,
            'description' => $this->description,
            'remarks' => $this->remarks,
            'status' => $this->status,
            'derived_units_count' => (int) $derivedUnitsCount,
            'item_categories_count' => (int) $itemCategoriesCount,
            'linked_items_count' => $linkedCount,
            'has_dependencies' => $derivedUnitsCount > 0 || $linkedCount > 0,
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
