<?php

namespace App\Http\Requests\ItemTypes;

use App\Models\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $itemType = $this->route('itemType');

        return $itemType instanceof ItemType
            && ($this->user()?->can('update', $itemType) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('item_type_code') && is_string($this->input('item_type_code'))) {
            $code = strtoupper(trim($this->input('item_type_code')));
            $this->merge(['item_type_code' => $code !== '' ? $code : null]);
        }

        if ($this->has('item_type_name') && is_string($this->input('item_type_name'))) {
            $this->merge(['item_type_name' => trim($this->input('item_type_name'))]);
        }

        if ($this->has('status_color') && is_string($this->input('status_color'))) {
            $color = strtoupper(trim($this->input('status_color')));
            $this->merge(['status_color' => $color !== '' ? $color : '#3B82F6']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ItemType $itemType */
        $itemType = $this->route('itemType');

        return [
            'item_type_code' => [
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('item_types', 'item_type_code')->ignore($itemType->id),
            ],
            'item_type_name' => [
                'required',
                'string',
                'max:150',
                function (string $attribute, mixed $value, \Closure $fail) use ($itemType): void {
                    $normalized = ItemType::normalizeName((string) $value);
                    if ($normalized !== '' && ItemType::query()
                        ->where('normalized_name', $normalized)
                        ->whereKeyNot($itemType->id)
                        ->exists()) {
                        $fail('An item type with this name already exists.');
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'status_color' => ['nullable', 'string', 'max:30', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive'])],
            'maintain_stock' => ['boolean'],
            'allow_purchase' => ['boolean'],
            'allow_production' => ['boolean'],
            'allow_stock_issue' => ['boolean'],
            'allow_stock_transfer' => ['boolean'],
            'allow_stock_adjustment' => ['boolean'],
            'allow_negative_stock' => ['boolean'],
            'track_batch_lot' => ['boolean'],
            'track_serial_number' => ['boolean'],
            'can_be_used_as_bom_component' => ['boolean'],
            'can_be_produced' => ['boolean'],
            'can_be_used_in_production' => ['boolean'],
            'can_be_dispatched' => ['boolean'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_type_code.regex' => 'Item type code may only contain letters, numbers, hyphens, and underscores.',
            'item_type_code.unique' => 'This item type code is already in use.',
            'status_color.regex' => 'Status color must be a valid 6-digit hex color (e.g. #3B82F6).',
        ];
    }
}
