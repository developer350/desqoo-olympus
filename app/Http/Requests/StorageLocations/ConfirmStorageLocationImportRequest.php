<?php

namespace App\Http\Requests\StorageLocations;

use App\Models\StorageLocation;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmStorageLocationImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', StorageLocation::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:40'],
        ];
    }
}
