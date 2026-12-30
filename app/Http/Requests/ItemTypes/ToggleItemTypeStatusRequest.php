<?php

namespace App\Http\Requests\ItemTypes;

use App\Models\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleItemTypeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $itemType = $this->route('itemType');

        return $itemType instanceof ItemType
            && ($this->user()?->can('toggleStatus', $itemType) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
