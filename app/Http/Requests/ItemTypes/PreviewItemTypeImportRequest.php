<?php

namespace App\Http\Requests\ItemTypes;

use App\Models\ItemType;
use Illuminate\Foundation\Http\FormRequest;

class PreviewItemTypeImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', ItemType::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,txt,xlsx', 'max:10240'],
        ];
    }
}
