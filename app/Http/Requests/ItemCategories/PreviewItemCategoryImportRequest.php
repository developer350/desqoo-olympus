<?php

namespace App\Http\Requests\ItemCategories;

use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;

class PreviewItemCategoryImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', ItemCategory::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:5120'],
        ];
    }
}
