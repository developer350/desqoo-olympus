<?php

namespace App\Http\Requests\Items;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmItemImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', Item::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'uuid'],
        ];
    }
}
