<?php

namespace App\Http\Requests\Racks;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;

class PreviewRackImportRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ];
    }
}
