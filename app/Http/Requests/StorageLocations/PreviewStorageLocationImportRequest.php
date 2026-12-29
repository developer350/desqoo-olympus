<?php

namespace App\Http\Requests\StorageLocations;

use App\Models\StorageLocation;
use Illuminate\Foundation\Http\FormRequest;

class PreviewStorageLocationImportRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ];
    }
}
