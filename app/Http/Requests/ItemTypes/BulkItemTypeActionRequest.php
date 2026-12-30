<?php

namespace App\Http\Requests\ItemTypes;

use App\Enums\ItemTypeBulkAction;
use App\Models\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkItemTypeActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        $actionInput = $this->input('action');
        $action = is_string($actionInput) ? ItemTypeBulkAction::tryFrom($actionInput) : null;

        return match ($action) {
            ItemTypeBulkAction::Activate,
            ItemTypeBulkAction::Deactivate => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('item_types.toggle_status'),
            ItemTypeBulkAction::Delete => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('item_types.delete'),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(ItemTypeBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'exists:item_types,id'],
        ];
    }
}
