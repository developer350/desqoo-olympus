<?php

namespace App\Http\Requests\ItemCategories;

use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleItemCategoryStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ItemCategory|null $category */
        $category = $this->route('itemCategory');

        return $category !== null && ($this->user()?->can('toggleStatus', $category) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
