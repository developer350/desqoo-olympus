<?php

namespace App\Http\Requests\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        if (! $actor || ! $actor->can('create', User::class)) {
            return false;
        }

        $roleInput = $this->input('role');
        if (is_string($roleInput)) {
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
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', 'string', Rule::in(UserRole::values())],
            'is_active' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
        ];
    }
}
