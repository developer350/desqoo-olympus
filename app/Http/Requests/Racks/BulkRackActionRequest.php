<?php

namespace App\Http\Requests\Racks;

use App\Enums\RackBulkAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkRackActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        $action = RackBulkAction::tryFrom((string) $this->input('action', ''));

        return match ($action) {
            RackBulkAction::Activate,
            RackBulkAction::Deactivate => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('racks.toggle_status'),
            RackBulkAction::Delete => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('racks.delete'),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(array_column(RackBulkAction::cases(), 'value'))],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'exists:warehouse_racks,id'],
        ];
    }
}
