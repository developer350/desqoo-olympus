<?php

namespace App\Http\Requests\Racks;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleRackStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var WarehouseRack|null $rack */
        $rack = $this->route('rack');

        return $rack !== null && ($this->user()?->can('toggleStatus', $rack) ?? false);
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
