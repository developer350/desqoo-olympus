<?php

namespace App\Http\Requests\UnitCategories;

use App\Models\UnitCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var UnitCategory|null $unitCategory */
        $unitCategory = $this->route('unitCategory');

        return $unitCategory !== null && ($this->user()?->can('update', $unitCategory) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('category_name') && is_string($this->input('category_name'))) {
            $this->merge(['category_name' => trim($this->input('category_name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'allows_standard_conversion' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
