<?php

namespace App\Services;

use App\Enums\UserBulkAction;
use App\Enums\UserRole;
use App\Mail\UserActivatedMail;
use App\Mail\UserDeactivatedMail;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class BulkUserActionService
{
    private const RESET_LINK_BUDGET_PER_MINUTE = 30;

    public function __construct(
        private readonly UserSessionManager $sessionManager,
    ) {}

    /**
     * Execute a bulk action across the given user IDs.
     *
     * @param  array<int, int|string>  $ids
     * @return array{
     *     action: string,
     *     requested: int,
     *     processed: int,
     *     processed_ids: list<int>,
     *     skipped: list<array{id: int, reason: string}>,
     *     skipped_count: int,
     *     mail_failures: int,
     *     all_unauthorized: bool
     * }
     */
    public function execute(User $actor, UserBulkAction $action, array $ids, ?string $rateLimitKey = null): array
    {
        $sortedIds = array_values(array_unique(array_map('intval', $ids)));
        sort($sortedIds);

        $lockIds = array_values(array_unique([...$sortedIds, $actor->id]));
        sort($lockIds);

        $processedIds = [];
        $skipped = [];
        $activatedUsers = [];
        $deactivatedUsers = [];
        $resetTargets = [];

        DB::transaction(function () use (
            $actor,
            $action,
            $sortedIds,
            $lockIds,
            &$processedIds,
            &$skipped,
            &$activatedUsers,
            &$deactivatedUsers,
            &$resetTargets,
        ): void {
            $processedIds = [];
            $skipped = [];
            $activatedUsers = [];
            $deactivatedUsers = [];
            $resetTargets = [];

            $needsSuperAdminLock = in_array($action, [UserBulkAction::Deactivate, UserBulkAction::Delete], true);

            $lockedQuery = User::query()->orderBy('id')->lockForUpdate();

            if ($needsSuperAdminLock) {
                $lockedQuery->where(function ($query) use ($lockIds): void {
                    $query->whereIn('id', $lockIds)
                        ->orWhere(function ($subQuery): void {
                            $subQuery->where('role', UserRole::SuperAdmin->value)
                                ->where('is_active', true);
                        });
                });
            } else {
                $lockedQuery->whereIn('id', $lockIds);
            }

            $lockedUsers = $lockedQuery->get()->keyBy('id');

            /** @var User|null $lockedActor */
            $lockedActor = $lockedUsers->get($actor->id);

            if ($lockedActor === null || ! $lockedActor->can('viewAny', User::class)) {
                throw new AuthorizationException('You are not authorized to perform bulk user actions.');
            }

            $activeSuperAdminCount = $needsSuperAdminLock
                ? $lockedUsers->filter(
                    static fn (User $user): bool => $user->role === UserRole::SuperAdmin && $user->is_active,
                )->count()
                : 0;

            $ability = $action->policyAbility();
            $gate = Gate::forUser($lockedActor);

            foreach ($sortedIds as $id) {
                /** @var User|null $locked */
                $locked = $lockedUsers->get($id);

                if ($locked === null) {
                    $skipped[] = ['id' => $id, 'reason' => 'not_found'];

                    continue;
                }

                if (! $gate->allows($ability, $locked)) {
                    $reason = match (true) {
                        $lockedActor->id === $locked->id => 'self_account',
                        $locked->is_system => 'system_account',
                        default => 'unauthorized',
                    };

                    $skipped[] = ['id' => $id, 'reason' => $reason];

                    continue;
                }

                if ($action === UserBulkAction::Activate) {
                    if ($locked->is_active) {
                        $skipped[] = ['id' => $id, 'reason' => 'already_active'];

                        continue;
                    }

                    $locked->forceFill(['is_active' => true])->save();
                    $activatedUsers[] = $locked;
                    $processedIds[] = $id;

                    continue;
                }

                if ($action === UserBulkAction::Deactivate) {
                    if (! $locked->is_active) {
                        $skipped[] = ['id' => $id, 'reason' => 'already_inactive'];

                        continue;
                    }

                    if ($locked->role === UserRole::SuperAdmin) {
                        if ($activeSuperAdminCount <= 1) {
                            $skipped[] = ['id' => $id, 'reason' => 'last_super_admin'];

                            continue;
                        }

                        $activeSuperAdminCount--;
                    }

                    $locked->forceFill(['is_active' => false])->save();
                    $this->sessionManager->invalidateFor($locked, true);
                    $deactivatedUsers[] = $locked;
                    $processedIds[] = $id;

                    continue;
                }

                if ($action === UserBulkAction::Delete) {
                    $wasActiveSuperAdmin = $locked->role === UserRole::SuperAdmin && $locked->is_active;

                    if ($wasActiveSuperAdmin) {
                        if ($activeSuperAdminCount <= 1) {
                            $skipped[] = ['id' => $id, 'reason' => 'last_super_admin'];

                            continue;
                        }

                        $activeSuperAdminCount--;
                    }

                    try {
                        DB::transaction(function () use ($locked): void {
                            $locked->forceFill(['is_active' => false])->save();
                            $locked->delete();
                            $this->sessionManager->invalidateFor($locked, true);
                        });
                        $processedIds[] = $id;
                    } catch (QueryException $exception) {
                        if ($wasActiveSuperAdmin) {
                            $locked->is_active = true;
                            $activeSuperAdminCount++;
                        }

                        Log::warning('Bulk delete failed due to database exception.', [
                            'target_user_id' => $locked->id,
                            'actor_user_id' => $lockedActor->id,
                            'exception_class' => $exception::class,
                            'sqlstate' => $exception->getCode(),
                        ]);

                        $skipped[] = ['id' => $id, 'reason' => 'constraint_violation'];
                    }

                    continue;
                }

                // UserBulkAction::SendResetLink
                if (! $locked->is_active || $locked->trashed()) {
                    $skipped[] = ['id' => $id, 'reason' => 'inactive_user'];

                    continue;
                }

                $resetTargets[] = $locked;
            }
        }, attempts: 3);

        Log::info('Bulk user mutations committed.', [
            'actor_user_id' => $actor->id,
            'action' => $action->value,
            'requested' => count($sortedIds),
            'processed' => count($processedIds),
            'processed_ids' => $processedIds,
            'skipped_count' => count($skipped),
            'skipped_reasons' => $this->summarizeSkippedReasons($skipped),
        ]);

        $mailFailures = 0;

        if ($action === UserBulkAction::Activate) {
            foreach ($activatedUsers as $activatedUser) {
                try {
                    Mail::to($activatedUser->email)->send(new UserActivatedMail($activatedUser));
                } catch (Throwable $exception) {
                    $mailFailures++;
                    Log::error('Failed to send user activation email during bulk action.', [
                        'target_user_id' => $activatedUser->id,
                        'actor_user_id' => $actor->id,
                        'exception_class' => $exception::class,
                        'code' => $exception->getCode(),
                    ]);
                }
            }

            if (count($activatedUsers) > 0) {
                Log::info('Bulk user activation mail dispatch completed.', [
                    'actor_user_id' => $actor->id,
                    'action' => $action->value,
                    'attempted_count' => count($activatedUsers),
                    'sent_count' => count($activatedUsers) - $mailFailures,
                    'mail_failures' => $mailFailures,
                ]);
            }
        } elseif ($action === UserBulkAction::Deactivate) {
            foreach ($deactivatedUsers as $deactivatedUser) {
                try {
                    Mail::to($deactivatedUser->email)->send(new UserDeactivatedMail($deactivatedUser));
                } catch (Throwable $exception) {
                    $mailFailures++;
                    Log::error('Failed to send user deactivation email during bulk action.', [
                        'user_id' => $deactivatedUser->id,
                        'actor_user_id' => $actor->id,
                        'exception_class' => $exception::class,
                    ]);
                }
            }

            if (count($deactivatedUsers) > 0) {
                Log::info('Bulk user deactivation mail dispatch completed.', [
                    'actor_user_id' => $actor->id,
                    'action' => $action->value,
                    'attempted_count' => count($deactivatedUsers),
                    'sent_count' => count($deactivatedUsers) - $mailFailures,
                    'mail_failures' => $mailFailures,
                ]);
            }
        } elseif ($action === UserBulkAction::SendResetLink) {
            $resolvedRateLimitKey = ($rateLimitKey !== null && $rateLimitKey !== '')
                ? $rateLimitKey
                : 'user:'.$actor->id;
            $budgetKey = 'admin-bulk-reset-sends:'.$resolvedRateLimitKey;

            foreach ($resetTargets as $index => $targetUser) {
                $freshActor = User::query()->find($actor->id);

                if ($freshActor === null || ! $freshActor->can('viewAny', User::class)) {
                    for ($i = $index, $total = count($resetTargets); $i < $total; $i++) {
                        $skipped[] = ['id' => $resetTargets[$i]->id, 'reason' => 'unauthorized'];
                    }

                    break;
                }

                $freshTarget = User::query()->find($targetUser->id);

                if ($freshTarget === null || ! $freshTarget->is_active || $freshTarget->trashed()) {
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'inactive_user'];

                    continue;
                }

                if ($freshTarget->email !== $targetUser->email || ! Gate::forUser($freshActor)->allows('sendResetLink', $freshTarget)) {
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'unauthorized'];

                    continue;
                }

                $attempts = RateLimiter::increment($budgetKey, 60);

                if ($attempts > self::RESET_LINK_BUDGET_PER_MINUTE) {
                    RateLimiter::decrement($budgetKey, 60);
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'rate_limited'];

                    continue;
                }

                try {
                    $status = Password::broker()->sendResetLink([
                        'email' => $freshTarget->email,
                        'is_active' => true,
                    ]);
                } catch (Throwable $exception) {
                    try {
                        Password::broker()->deleteToken($freshTarget);
                    } catch (Throwable) {
                        // Ignore cleanup failure so the primary transport error is reported.
                    }

                    $mailFailures++;
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'mail_failed'];

                    Log::error('Failed to send password reset link during bulk action.', [
                        'target_user_id' => $targetUser->id,
                        'actor_user_id' => $actor->id,
                        'exception_class' => $exception::class,
                    ]);

                    continue;
                }

                if ($status === Password::RESET_LINK_SENT) {
                    $processedIds[] = $targetUser->id;
                } elseif ($status === Password::RESET_THROTTLED) {
                    RateLimiter::decrement($budgetKey, 60);
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'recently_sent'];
                } else {
                    RateLimiter::decrement($budgetKey, 60);
                    $skipped[] = ['id' => $targetUser->id, 'reason' => 'inactive_user'];
                }
            }

            if (count($resetTargets) > 0) {
                Log::info('Bulk user reset link dispatch completed.', [
                    'actor_user_id' => $actor->id,
                    'action' => $action->value,
                    'attempted_count' => count($resetTargets),
                    'sent_count' => count($processedIds),
                    'skipped_count' => count($skipped),
                    'skipped_reasons' => $this->summarizeSkippedReasons($skipped),
                    'mail_failures' => $mailFailures,
                ]);
            }
        }

        $authReasons = ['self_account', 'system_account', 'unauthorized'];
        $allUnauthorized = count($processedIds) === 0
            && count($skipped) > 0
            && collect($skipped)->every(
                static fn (array $item): bool => in_array($item['reason'], $authReasons, true),
            );

        return [
            'action' => $action->value,
            'requested' => count($sortedIds),
            'processed' => count($processedIds),
            'processed_ids' => $processedIds,
            'skipped' => $skipped,
            'skipped_count' => count($skipped),
            'mail_failures' => $mailFailures,
            'all_unauthorized' => $allUnauthorized,
        ];
    }

    /**
     * @param  list<array{id: int, reason: string}>  $skipped
     * @return array<string, int>
     */
    private function summarizeSkippedReasons(array $skipped): array
    {
        $skippedByReason = [];

        foreach ($skipped as $item) {
            $reason = $item['reason'];
            $skippedByReason[$reason] = ($skippedByReason[$reason] ?? 0) + 1;
        }

        return $skippedByReason;
    }
}
