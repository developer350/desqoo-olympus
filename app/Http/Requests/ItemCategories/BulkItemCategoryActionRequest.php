<?php

namespace App\Http\Requests\ItemCategories;

use App\Enums\ItemCategoryBulkAction;
use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BulkItemCategoryActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null || ! $actor->can('viewAny', ItemCategory::class)) {
            return false;
        }

        $action = ItemCategoryBulkAction::tryFrom((string) $this->input('action'));

        return match ($action) {
            ItemCategoryBulkAction::Activate,
            ItemCategoryBulkAction::Deactivate => $actor->hasPermission('item_categories.toggle_status'),
            ItemCategoryBulkAction::Delete => $actor->hasPermission('item_categories.delete'),
            null => true,
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(ItemCategoryBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $ids = array_values(array_unique(array_map('intval', (array) $this->input('ids', []))));
                $existingIds = ItemCategory::query()
                    ->whereIn('id', $ids)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                if (count($existingIds) !== count($ids)) {
                    $validator->errors()->add('ids', 'One or more selected categories do not exist or have already been deleted.');
                }
            },
        ];
    }
}
