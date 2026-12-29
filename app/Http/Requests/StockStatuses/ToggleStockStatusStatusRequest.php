<?php

namespace App\Http\Requests\StockStatuses;

use App\Models\StockStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleStockStatusStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $stockStatus = $this->route('stockStatus');

        return $stockStatus instanceof StockStatus
            && ($this->user()?->can('toggleStatus', $stockStatus) ?? false);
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
