<?php

namespace App\Http\Requests\UnitCategories;

use App\Models\UnitCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUnitCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', UnitCategory::class) ?? false;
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
                Rule::unique('unit_categories', 'category_code'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && preg_match('/^UCAT-(\d+)$/i', $value, $matches) === 1) {
                        if (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000) {
                            $fail('The UCAT- numeric suffix must be less than 90000000.');
                        }
                    }
                },
            ],
            'category_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'allows_standard_conversion' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
