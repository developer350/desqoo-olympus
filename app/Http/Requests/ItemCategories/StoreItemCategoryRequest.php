<?php

namespace App\Http\Requests\ItemCategories;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ItemCategory::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('category_name') && is_string($this->input('category_name'))) {
            $this->merge(['category_name' => trim($this->input('category_name'))]);
        }

        if ($this->has('category_code') && is_string($this->input('category_code'))) {
            $code = strtoupper(trim($this->input('category_code')));
            $this->merge(['category_code' => $code !== '' ? $code : null]);
        }

        if ($this->input('parent_id') === '' || $this->input('parent_id') === 'null') {
            $this->merge(['parent_id' => null]);
        }

        if ($this->input('default_item_type') === '') {
            $this->merge(['default_item_type' => null]);
        }

        if ($this->input('default_unit_id') === '') {
            $this->merge(['default_unit_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_code' => [
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('item_categories', 'category_code'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && preg_match('/^CAT-(\d+)$/i', $value, $matches) === 1) {
                        if (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000) {
                            $fail('The CAT- numeric suffix must be less than 90000000.');
                        }
                    }
                },
            ],
            'category_name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', Rule::exists('item_categories', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=1,min_height=1,max_width=2048,max_height=2048'],
            'default_item_type' => ['nullable', 'string', Rule::in(ItemType::values())],
            'default_unit_id' => [
                'nullable',
                'integer',
                Rule::exists('units', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null) {
                        return;
                    }
                    $unit = Unit::query()->find((int) $value);
                    if ($unit !== null && ! $unit->isActive()) {
                        $fail('The selected default unit must be active.');
                    }
                },
            ],
            'track_inventory' => ['sometimes', 'boolean'],
            'allow_batch_tracking' => ['sometimes', 'boolean'],
            'allow_serial_tracking' => ['sometimes', 'boolean'],
            'allow_variants' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
