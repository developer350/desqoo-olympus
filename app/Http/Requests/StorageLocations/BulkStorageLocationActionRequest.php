<?php

namespace App\Http\Requests\StorageLocations;

use App\Enums\StorageLocationBulkAction;
use App\Models\StorageLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkStorageLocationActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        $action = StorageLocationBulkAction::tryFrom((string) $this->input('action'));

        return match ($action) {
            StorageLocationBulkAction::Activate,
            StorageLocationBulkAction::Deactivate => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('storage_locations.toggle_status'),
            StorageLocationBulkAction::Delete => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('storage_locations.delete'),
            default => $actor->can('viewAny', StorageLocation::class),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(StorageLocationBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'exists:storage_locations,id'],
        ];
    }
}
