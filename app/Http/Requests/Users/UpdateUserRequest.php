<?php

namespace App\Http\Requests\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        /** @var User|null $target */
        $target = $this->route('user');

        if (! $actor || ! $target) {
            return false;
        }

        $isStatusOnly = ! $this->hasAny(['name', 'email', 'role'])
            && ($this->has('is_active') || $this->has('status'));

        if ($isStatusOnly) {
            return $actor->can('toggleStatus', $target);
        }

        if (! $actor->can('update', $target)) {
            return false;
        }

        if ($this->has('is_active') || $this->has('status')) {
            $nextActive = $this->has('is_active')
                ? $this->boolean('is_active')
                : $this->input('status') === 'active';

            if ($nextActive !== (bool) $target->is_active && ! $actor->can('toggleStatus', $target)) {
                return false;
            }
        }

        $roleInput = $this->input('role');
        if (is_string($roleInput)) {
            if ($target->is_system && $roleInput !== $target->role?->value) {
                return false;
            }

            $role = UserRole::tryFrom($roleInput);
            if ($role !== null && ! $actor->can('assignRole', [User::class, $role])) {
                return false;
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }

        if (! $this->has('is_active') && $this->has('status') && in_array($this->input('status'), ['active', 'inactive'], true)) {
            $this->merge([
                'is_active' => $this->input('status') === 'active',
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'role' => ['sometimes', 'required', 'string', Rule::in(UserRole::values())],
            'is_active' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
