<?php

namespace App\Http\Requests\StockStatuses;

use App\Enums\StockStatusBulkAction;
use App\Models\StockStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkStockStatusActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        $action = StockStatusBulkAction::tryFrom((string) $this->input('action'));

        return match ($action) {
            StockStatusBulkAction::Activate,
            StockStatusBulkAction::Deactivate => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('stock_statuses.toggle_status'),
            StockStatusBulkAction::Delete => $actor->is_active && ! $actor->trashed() && $actor->hasPermission('stock_statuses.delete'),
            default => $actor->can('viewAny', StockStatus::class),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(StockStatusBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'exists:stock_statuses,id'],
        ];
    }
}
