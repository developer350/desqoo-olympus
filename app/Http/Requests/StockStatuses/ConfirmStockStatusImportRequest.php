<?php

namespace App\Http\Requests\StockStatuses;

use App\Models\StockStatus;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmStockStatusImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', StockStatus::class) ?? false;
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
