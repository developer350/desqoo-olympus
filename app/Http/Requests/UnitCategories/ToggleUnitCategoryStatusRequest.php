<?php

namespace App\Http\Requests\UnitCategories;

use App\Models\UnitCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleUnitCategoryStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var UnitCategory|null $unitCategory */
        $unitCategory = $this->route('unitCategory');

        return $unitCategory !== null && ($this->user()?->can('toggleStatus', $unitCategory) ?? false);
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
