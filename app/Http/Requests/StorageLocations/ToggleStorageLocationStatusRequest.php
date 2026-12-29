<?php

namespace App\Http\Requests\StorageLocations;

use App\Models\StorageLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleStorageLocationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $location = $this->route('storageLocation');

        return $location instanceof StorageLocation
            && ($this->user()?->can('toggleStatus', $location) ?? false);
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
