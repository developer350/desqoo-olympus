<?php

namespace App\Http\Requests\Items;

use App\Enums\ItemBulkAction;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkItemActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $action = $this->input('action');
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        if ($action === ItemBulkAction::Delete->value) {
            return $actor->hasPermission('items.delete');
        }

        return $actor->hasPermission('items.toggle_status');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(ItemBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
