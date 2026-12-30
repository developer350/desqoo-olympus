<?php

namespace App\Http\Requests\ItemTypes;

use App\Models\ItemType;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmItemTypeImportRequest extends FormRequest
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
            'token' => ['required', 'string', 'size:40', 'regex:/^[A-Za-z0-9]{40}\z/'],
        ];
    }
}
