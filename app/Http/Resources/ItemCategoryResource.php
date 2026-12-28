<?php

namespace App\Http\Resources;

use App\Models\ItemCategory;
use App\Services\ItemCategoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin ItemCategory
 */
class ItemCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $childrenCount = $this->children_count ?? ($this->relationLoaded('children') ? $this->children->count() : 0);
        $activeChildrenCount = $this->active_children_count ?? ($this->relationLoaded('activeChildren') ? $this->activeChildren->count() : 0);
        $itemsCount = app(ItemCategoryService::class)->countLinkedItems($this->resource);

        return [
            'id' => $this->id,
            'category_code' => $this->category_code,
            'category_name' => $this->category_name,
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent !== null ? [
                'id' => $this->parent->id,
                'category_code' => $this->parent->category_code,
                'category_name' => $this->parent->category_name,
                'status' => $this->parent->status,
            ] : null),
            'full_path' => $this->full_path,
            'description' => $this->description,
            'category_image' => $this->category_image,
            'image_url' => $this->category_image !== null ? Storage::disk('public')->url($this->category_image) : null,
            'default_item_type' => $this->default_item_type?->value,
            'default_item_type_label' => $this->default_item_type?->label(),
            'default_unit_id' => $this->default_unit_id,
            'default_unit' => $this->whenLoaded('defaultUnit', fn (): ?array => $this->defaultUnit !== null ? [
                'id' => $this->defaultUnit->id,
                'unit_code' => $this->defaultUnit->unit_code,
                'unit_name' => $this->defaultUnit->unit_name,
                'unit_symbol' => $this->defaultUnit->unit_symbol,
                'status' => $this->defaultUnit->status,
            ] : null),
            'track_inventory' => (bool) $this->track_inventory,
            'allow_batch_tracking' => (bool) $this->allow_batch_tracking,
            'allow_serial_tracking' => (bool) $this->allow_serial_tracking,
            'allow_variants' => (bool) $this->allow_variants,
            'category_level' => $this->category_level,
            'display_order' => $this->display_order,
            'remarks' => $this->remarks,
            'status' => $this->status,
            'children_count' => (int) $childrenCount,
            'active_children_count' => (int) $activeChildrenCount,
            'items_count' => $itemsCount,
            'has_dependencies' => $childrenCount > 0 || $itemsCount > 0,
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
