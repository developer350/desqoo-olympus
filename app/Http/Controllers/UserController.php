<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserSessionManager;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class UserController extends Controller
{
    private const SORTABLE_COLUMNS = [
        'name',
        'email',
        'role',
        'is_active',
        'last_login_at',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $rawSearch = $request->query('search', '');
        $search = is_string($rawSearch) ? Str::limit(trim($rawSearch), 100, '') : '';
        $rawRole = $request->query('role', '');
        $roleFilter = is_string($rawRole) ? $rawRole : '';
        $rawStatus = $request->query('status', 'all');
        $statusFilter = is_string($rawStatus) ? $rawStatus : 'all';
        $rawSort = $request->query('sort', 'created_at');
        $sort = is_string($rawSort) ? $rawSort : 'created_at';
        $rawDirection = $request->query('direction', 'desc');
        $direction = is_string($rawDirection) && strtolower($rawDirection) === 'asc' ? 'asc' : 'desc';
        $rawPerPage = $request->query('per_page', 15);
        $perPage = is_numeric($rawPerPage) ? (int) $rawPerPage : 15;

        if (! in_array($sort, self::SORTABLE_COLUMNS, true)) {
            $sort = 'created_at';
        }

        if (! in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
            $statusFilter = 'all';
        }

        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 15;
        }

        $query = User::query();

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->where(function ($subQuery) use ($escaped): void {
                $subQuery->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }

        $roleEnum = UserRole::tryFrom($roleFilter);
        if ($roleEnum !== null) {
            $query->where('role', $roleEnum->value);
        } else {
            $roleFilter = '';
        }

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $users = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $summary = [
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'inactive' => User::query()->where('is_active', false)->count(),
            'admins' => User::query()->whereIn('role', [
                UserRole::SuperAdmin->value,
                UserRole::Admin->value,
            ])->count(),
        ];

        return Inertia::render('Users/Index', [
            'users' => UserResource::collection($users),
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
            'summary' => $summary,
            'roles' => UserRole::options(),
            'assignableRoles' => UserRole::assignableFor($request->user()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated): User {
            $user = new User;
            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $validated['role'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'is_system' => false,
            ])->save();

            return $user;
        });

        return back()->with('success', "User {$user->name} created successfully.");
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        UserSessionManager $sessionManager,
    ): RedirectResponse {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $validated, $user, $sessionManager): void {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $isStatusOnly = ! $request->hasAny(['name', 'email', 'role'])
                && ($request->has('is_active') || $request->has('status'));

            if ($isStatusOnly) {
                Gate::authorize('toggleStatus', $locked);
            } else {
                Gate::authorize('update', $locked);
            }

            if (array_key_exists('is_active', $validated) && (bool) $validated['is_active'] !== (bool) $locked->is_active) {
                Gate::authorize('toggleStatus', $locked);
            }

            if (isset($validated['role']) && $validated['role'] !== $locked->role?->value) {
                Gate::authorize('assignRole', [User::class, UserRole::from($validated['role'])]);
            }

            $nextRole = isset($validated['role']) ? UserRole::from($validated['role']) : $locked->role;
            $nextActive = array_key_exists('is_active', $validated)
                ? (bool) $validated['is_active']
                : (bool) $locked->is_active;

            if ($locked->role === UserRole::SuperAdmin && $locked->is_active) {
                $willDemote = $nextRole !== UserRole::SuperAdmin;
                $willDeactivate = ! $nextActive;

                if ($willDemote || $willDeactivate) {
                    $activeSuperAdminIds = User::query()
                        ->where('role', UserRole::SuperAdmin->value)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id']);

                    $otherActiveSuperAdmins = $activeSuperAdminIds
                        ->where('id', '!=', $locked->id)
                        ->count();

                    if ($otherActiveSuperAdmins === 0) {
                        $field = $willDemote ? 'role' : 'is_active';
                        throw ValidationException::withMessages([
                            $field => 'Cannot demote or deactivate the last active Super Admin.',
                        ]);
                    }
                }
            }

            $wasDeactivated = $locked->is_active && ! $nextActive;
            $roleDowngraded = $locked->role !== $nextRole
                && (! $nextRole->canManageUsers() || ($locked->role === UserRole::SuperAdmin && $nextRole !== UserRole::SuperAdmin));
            $oldEmail = $locked->email;
            $emailChanged = isset($validated['email']) && $validated['email'] !== $oldEmail;

            $attributes = [];
            if (array_key_exists('name', $validated)) {
                $attributes['name'] = $validated['name'];
            }
            if (array_key_exists('email', $validated)) {
                $attributes['email'] = $validated['email'];
            }
            if ($emailChanged) {
                $attributes['email_verified_at'] = null;
            }
            if (array_key_exists('role', $validated)) {
                $attributes['role'] = $nextRole->value;
            }
            if (array_key_exists('is_active', $validated)) {
                $attributes['is_active'] = $nextActive;
            }

            if ($attributes !== []) {
                $locked->forceFill($attributes)->save();
            }

            if ($emailChanged) {
                DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))
                    ->whereIn('email', [$oldEmail, $locked->email])
                    ->delete();
            }

            if ($wasDeactivated || $roleDowngraded || $emailChanged) {
                $sessionManager->invalidateFor($locked, $wasDeactivated);
            }
        });

        return back()->with('success', 'User updated successfully.');
    }

    public function destroy(User $user, UserSessionManager $sessionManager): RedirectResponse
    {
        Gate::authorize('delete', $user);

        try {
            $blocked = DB::transaction(function () use ($user, $sessionManager): bool {
                /** @var User $locked */
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('delete', $locked);

                if ($locked->role === UserRole::SuperAdmin && $locked->is_active) {
                    $activeSuperAdminIds = User::query()
                        ->where('role', UserRole::SuperAdmin->value)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id']);

                    $otherActiveSuperAdmins = $activeSuperAdminIds
                        ->where('id', '!=', $locked->id)
                        ->count();

                    if ($otherActiveSuperAdmins === 0) {
                        return true;
                    }
                }

                $locked->forceFill(['is_active' => false])->save();
                $locked->delete();
                $sessionManager->invalidateFor($locked, true);

                return false;
            });

            if ($blocked) {
                return back()->with('error', 'Cannot delete the last active Super Admin.');
            }
        } catch (QueryException $exception) {
            Log::warning('Failed to delete user due to database constraint.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);

            return back()->with('error', 'Unable to delete user because it is referenced by existing records.');
        }

        return back()->with('success', "User {$user->name} deleted successfully.");
    }

    public function sendResetLink(Request $request, User $user): RedirectResponse|JsonResponse
    {
        Gate::authorize('sendResetLink', $user);

        if (! $user->is_active || $user->trashed()) {
            $message = 'Cannot send a password reset link to an inactive user.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        try {
            $status = Password::broker()->sendResetLink([
                'email' => $user->email,
                'is_active' => true,
            ]);
        } catch (Throwable $exception) {
            try {
                Password::broker()->deleteToken($user);
            } catch (Throwable) {
                // Ignore cleanup failure so the primary transport error is reported.
            }

            Log::error('Failed to send admin-triggered password reset link.', [
                'target_user_id' => $user->id,
                'actor_user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
            ]);

            $message = 'Unable to send password reset link due to a mail transport error.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : back()->with('error', $message);
        }

        if ($status === Password::RESET_LINK_SENT) {
            $message = "Password reset link sent to {$user->email}.";

            return $request->expectsJson()
                ? response()->json(['message' => $message])
                : back()->with('success', $message);
        }

        $message = __($status);

        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : back()->with('error', $message);
    }
}
