<?php

namespace App\Http\Requests\Units;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Unit::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $quantity = $this->input('quantity');
        if (is_int($quantity) || is_float($quantity)) {
            $this->merge(['quantity' => (string) $quantity]);
        } elseif (is_string($quantity)) {
            $this->merge(['quantity' => trim($quantity)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'string', 'max:32', 'regex:/^[+-]?\d{1,18}(?:\.\d{1,10})?$/'],
            'from_unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'to_unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'precision' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }
}
