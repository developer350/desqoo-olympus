<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->value,
            'role_label' => $this->role?->label() ?? 'User',
            'is_active' => (bool) $this->is_active,
            'status' => $this->is_active ? 'active' : 'inactive',
            'is_system' => (bool) $this->is_system,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'last_login_formatted' => $this->last_login_at?->format('M d, Y H:i'),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M d, Y'),
            'is_self' => $actor !== null && $actor->id === $this->id,
            'can' => [
                'update' => $actor !== null && $actor->can('update', $this->resource),
                'toggle_status' => $actor !== null && $actor->can('toggleStatus', $this->resource),
                'delete' => $actor !== null && $actor->can('delete', $this->resource),
                'send_reset_link' => $actor !== null && $actor->can('sendResetLink', $this->resource),
            ],
        ];
    }
}
