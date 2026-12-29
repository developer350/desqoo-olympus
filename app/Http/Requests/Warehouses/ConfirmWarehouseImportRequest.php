<?php

namespace App\Http\Requests\Warehouses;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmWarehouseImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', Warehouse::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'import_token' => ['required', 'string', 'size:40', 'alpha_num'],
        ];
    }
}
