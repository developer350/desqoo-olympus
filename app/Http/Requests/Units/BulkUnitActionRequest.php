<?php

namespace App\Http\Requests\Units;

use App\Enums\UnitBulkAction;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BulkUnitActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }

        $action = UnitBulkAction::tryFrom((string) $this->input('action'));
        if ($action === null) {
            return false;
        }

        $dummy = new Unit;

        return match ($action) {
            UnitBulkAction::Activate,
            UnitBulkAction::Deactivate => $actor->can('toggleStatus', $dummy),
            UnitBulkAction::Delete => $actor->can('delete', $dummy),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(UnitBulkAction::values())],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('ids') || $validator->errors()->has('ids.*')) {
                    return;
                }

                $ids = array_values(array_unique(array_map('intval', (array) $this->input('ids', []))));
                if ($ids === []) {
                    return;
                }

                $existingCount = Unit::query()->whereIn('id', $ids)->count();
                if ($existingCount !== count($ids)) {
                    $validator->errors()->add('ids', 'One or more selected units do not exist.');
                }
            },
        ];
    }
}
