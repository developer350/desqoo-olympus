<?php

namespace App\Http\Requests\Warehouses;

use App\Enums\WarehouseBulkAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkWarehouseActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null || ! $actor->is_active || $actor->trashed()) {
            return false;
        }

        $action = $this->input('action');
        if ($action === WarehouseBulkAction::Delete->value) {
            return $actor->hasPermission('warehouses.delete');
        }

        return $actor->hasPermission('warehouses.toggle_status');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(WarehouseBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:warehouses,id'],
        ];
    }
}
