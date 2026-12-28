<?php

namespace App\Http\Requests\Units;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleUnitStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Unit|null $unit */
        $unit = $this->route('unit');

        return $unit !== null && ($this->user()?->can('toggleStatus', $unit) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
