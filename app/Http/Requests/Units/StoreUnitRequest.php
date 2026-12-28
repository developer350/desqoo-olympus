<?php

namespace App\Http\Requests\Units;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Unit::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('unit_name') && is_string($this->input('unit_name'))) {
            $this->merge(['unit_name' => trim($this->input('unit_name'))]);
        }

        if ($this->has('unit_symbol') && is_string($this->input('unit_symbol'))) {
            $this->merge(['unit_symbol' => trim($this->input('unit_symbol'))]);
        }

        if ($this->has('unit_code') && is_string($this->input('unit_code'))) {
            $code = strtoupper(trim($this->input('unit_code')));
            $this->merge(['unit_code' => $code !== '' ? $code : null]);
        }

        if ($this->input('base_unit_id') === '' || $this->input('base_unit_id') === 'null') {
            $this->merge(['base_unit_id' => null]);
        }

        if ($this->has('conversion_factor') && is_string($this->input('conversion_factor'))) {
            $trimmedFactor = trim($this->input('conversion_factor'));
            $this->merge(['conversion_factor' => $trimmedFactor !== '' ? $trimmedFactor : null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_code' => [
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('units', 'unit_code'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && preg_match('/^UOM-(\d+)$/i', $value, $matches) === 1) {
                        if (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000) {
                            $fail('The UOM- numeric suffix must be less than 90000000.');
                        }
                    }
                },
            ],
            'unit_name' => ['required', 'string', 'max:100'],
            'unit_symbol' => ['required', 'string', 'max:20'],
            'is_base_unit' => ['sometimes', 'boolean'],
            'base_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'conversion_factor' => [
                'bail',
                'nullable',
                'regex:/^\d{1,14}(?:\.\d{1,10})?$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $str = trim((string) $value);
                    if (
                        preg_match('/^\d{1,14}(?:\.\d{1,10})?$/', $str) !== 1
                        || bccomp($str, '0', 10) <= 0
                        || bccomp($str, '99999999999999.9999999999', 10) > 0
                    ) {
                        $fail('The conversion factor must be greater than 0 and not exceed 99999999999999.9999999999.');
                    }
                },
            ],
            'is_variable_factor' => ['sometimes', 'boolean'],
            'allow_decimal_quantity' => ['sometimes', 'boolean'],
            'decimal_precision' => ['nullable', 'integer', 'min:0', 'max:6'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'description' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
