<?php

namespace App\Http\Requests\Racks;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmRackImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', WarehouseRack::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:100'],
        ];
    }
}
