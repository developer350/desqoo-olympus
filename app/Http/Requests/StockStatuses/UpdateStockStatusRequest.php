<?php

namespace App\Http\Requests\StockStatuses;

use App\Models\StockStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $stockStatus = $this->route('stockStatus');

        return $stockStatus instanceof StockStatus
            && ($this->user()?->can('update', $stockStatus) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('status_code')) {
            $code = strtoupper(trim((string) $this->input('status_code')));
            $this->merge(['status_code' => $code !== '' ? $code : null]);
        }

        if ($this->has('status_name')) {
            $this->merge(['status_name' => trim((string) $this->input('status_name'))]);
        }

        if ($this->has('status_color')) {
            $color = strtoupper(trim((string) $this->input('status_color')));
            $this->merge(['status_color' => $color !== '' ? $color : '#10B981']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var StockStatus $stockStatus */
        $stockStatus = $this->route('stockStatus');

        return [
            'status_code' => [
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('stock_statuses', 'status_code')->ignore($stockStatus->id),
            ],
            'status_name' => [
                'required',
                'string',
                'max:150',
                function (string $attribute, mixed $value, \Closure $fail) use ($stockStatus): void {
                    $normalized = StockStatus::normalizeName((string) $value);
                    if ($normalized !== '' && StockStatus::query()
                        ->where('normalized_name', $normalized)
                        ->whereKeyNot($stockStatus->id)
                        ->exists()) {
                        $fail('A stock status with this name already exists.');
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'status_color' => ['nullable', 'string', 'max:30', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
            'available_for_production' => ['boolean'],
            'available_for_stock_issue' => ['boolean'],
            'available_for_transfer' => ['boolean'],
            'available_for_dispatch' => ['boolean'],
            'allow_stock_reservation' => ['boolean'],
            'requires_quality_inspection' => ['boolean'],
            'requires_approval_to_release' => ['boolean'],
            'allow_stock_adjustment' => ['boolean'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_code.regex' => 'Status code may only contain letters, numbers, hyphens, and underscores.',
            'status_code.unique' => 'This status code is already in use.',
            'status_color.regex' => 'Status color must be a valid 6-digit hex color (e.g. #10B981).',
        ];
    }
}
