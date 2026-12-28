<?php

namespace App\Http\Requests\ItemCategories;

use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmItemCategoryImportRequest extends FormRequest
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
            'import_token' => ['required', 'string', 'uuid'],
        ];
    }
}
