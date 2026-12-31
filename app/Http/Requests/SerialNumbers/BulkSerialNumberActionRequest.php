<?php

namespace App\Http\Requests\SerialNumbers;

use App\Enums\SerialNumberBulkAction;
use App\Models\SerialNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkSerialNumberActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $action = SerialNumberBulkAction::tryFrom((string) $this->input('action'));

        return match ($action) {
            SerialNumberBulkAction::Delete => $user->can('delete', new SerialNumber()),
            default => $user->can('viewAny', SerialNumber::class),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::enum(SerialNumberBulkAction::class)],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
