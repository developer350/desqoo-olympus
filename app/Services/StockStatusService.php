<?php

namespace App\Services;

use App\Enums\StockStatusBulkAction;
use App\Models\StockStatus;
use App\Models\StockStatusActivityLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class StockStatusService
{
    public const SEQUENCE_KEY = 'stock_status';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference stock_statuses.id for stock or transactions.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'stock_ledgers',
        'inventory_items',
        'stock_balances',
        'stock_movements',
        'stock_transactions',
        'quality_inspections',
        'production_orders',
        'goods_receipt_notes',
        'material_issues',
        'stock_transfers',
        'stock_adjustments',
    ];

    /** @var \WeakMap<object, array<string, bool>>|null */
    private static ?\WeakMap $requestSchemaCache = null;

    public function previewNextCode(): string
    {
        $sequence = DB::table('code_sequences')
            ->where('key', self::SEQUENCE_KEY)
            ->first();

        $maxExisting = $this->findMaxExistingCodeNumber();
        $current = $sequence !== null ? (int) $sequence->last_number : 0;

        return sprintf('STS-%03d', max($current, $maxExisting) + 1);
    }

    public function generateNextCode(bool $scanExisting = true): string
    {
        return DB::transaction(function () use ($scanExisting): string {
            DB::table('code_sequences')->insertOrIgnore([
                'key' => self::SEQUENCE_KEY,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();

            $maxExisting = $scanExisting ? $this->findMaxExistingCodeNumber() : 0;
            $current = $sequence !== null ? (int) $sequence->last_number : 0;
            $next = max($current, $maxExisting) + 1;

            if ($next > self::MAX_SEQUENCE_NUMBER) {
                throw new \RuntimeException('Stock status code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('STS-%03d', $next);
        });
    }

    public function reconcileCodeSequence(): void
    {
        DB::transaction(function (): void {
            DB::table('code_sequences')->insertOrIgnore([
                'key' => self::SEQUENCE_KEY,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();

            $maxExisting = $this->findMaxExistingCodeNumber();
            $current = $sequence !== null ? (int) $sequence->last_number : 0;

            if ($maxExisting > $current) {
                DB::table('code_sequences')
                    ->where('key', self::SEQUENCE_KEY)
                    ->update([
                        'last_number' => $maxExisting,
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    private function findMaxExistingCodeNumber(): int
    {
        $codes = StockStatus::query()
            ->where('status_code', 'like', 'STS-%')
            ->pluck('status_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^STS-(\d+)$/', $code, $matches) === 1) {
                if (strlen($matches[1]) > 8) {
                    continue;
                }
                $num = (int) $matches[1];
                if ($num <= self::MAX_SEQUENCE_NUMBER && $num > $max) {
                    $max = $num;
                }
            }
        }

        return $max;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        ?User $actor = null,
        bool $reconcileSequence = true,
        string $activityAction = 'created',
    ): StockStatus {
        try {
            return DB::transaction(function () use ($data, $actor, $reconcileSequence, $activityAction): StockStatus {
                $code = isset($data['status_code']) && trim((string) $data['status_code']) !== ''
                    ? strtoupper(trim((string) $data['status_code']))
                    : $this->generateNextCode(scanExisting: true);

                $name = trim((string) $data['status_name']);
                $normalizedName = StockStatus::normalizeName($name);

                if (StockStatus::query()->where('status_code', $code)->exists()) {
                    throw ValidationException::withMessages([
                        'status_code' => "Status code \"{$code}\" is already in use.",
                    ]);
                }

                if (StockStatus::query()->where('normalized_name', $normalizedName)->exists()) {
                    throw ValidationException::withMessages([
                        'status_name' => "A stock status named \"{$name}\" already exists.",
                    ]);
                }

                $stockStatus = new StockStatus();
                $stockStatus->fill($this->extractAttributes($data, $code, $name));
                $stockStatus->normalized_name = $normalizedName;
                $stockStatus->created_by = $actor?->id;
                $stockStatus->updated_by = $actor?->id;
                $stockStatus->save();

                if ($reconcileSequence) {
                    $this->reconcileCodeSequence();
                }

                $this->logActivity(
                    $stockStatus,
                    $activityAction,
                    "Stock status \"{$stockStatus->status_name}\" ({$stockStatus->status_code}) was {$activityAction}.",
                    $actor,
                    [
                        'status_code' => $stockStatus->status_code,
                    ],
                );

                return $stockStatus->fresh(['creator', 'updater']) ?? $stockStatus;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintException($e)) {
                throw ValidationException::withMessages([
                    'status_code' => 'A stock status with this code or name already exists.',
                ]);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(StockStatus $stockStatus, array $data, User $actor): StockStatus
    {
        try {
            return DB::transaction(function () use ($stockStatus, $data, $actor): StockStatus {
                $locked = StockStatus::query()->lockForUpdate()->findOrFail($stockStatus->id);

                $code = isset($data['status_code']) && trim((string) $data['status_code']) !== ''
                    ? strtoupper(trim((string) $data['status_code']))
                    : $locked->status_code;

                $name = trim((string) ($data['status_name'] ?? $locked->status_name));
                $normalizedName = StockStatus::normalizeName($name);

                if (StockStatus::query()
                    ->where('status_code', $code)
                    ->whereKeyNot($locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'status_code' => "Status code \"{$code}\" is already in use.",
                    ]);
                }

                if (StockStatus::query()
                    ->where('normalized_name', $normalizedName)
                    ->whereKeyNot($locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'status_name' => "A stock status named \"{$name}\" already exists.",
                    ]);
                }

                $previousSnapshot = $this->snapshotForAudit($locked);

                $locked->fill($this->extractAttributes($data, $code, $name, $locked));
                $locked->normalized_name = $normalizedName;
                $locked->updated_by = $actor->id;
                $locked->save();

                $this->reconcileCodeSequence();

                $changes = $this->computeDiff($previousSnapshot, $this->snapshotForAudit($locked));
                $this->logActivity(
                    $locked,
                    'updated',
                    "Stock status \"{$locked->status_name}\" ({$locked->status_code}) was updated.",
                    $actor,
                    ['changes' => $changes],
                );

                return $locked->fresh(['creator', 'updater']) ?? $locked;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintException($e)) {
                throw ValidationException::withMessages([
                    'status_code' => 'A stock status with this code or name already exists.',
                ]);
            }

            throw $e;
        }
    }

    public function toggleStatus(StockStatus $stockStatus, string $status, User $actor): StockStatus
    {
        return DB::transaction(function () use ($stockStatus, $status, $actor): StockStatus {
            $locked = StockStatus::query()->lockForUpdate()->findOrFail($stockStatus->id);
            $previousStatus = $locked->status;

            $locked->status = $status;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $status === 'active' ? 'activated' : 'deactivated';
            $this->logActivity(
                $locked,
                $action,
                "Stock status \"{$locked->status_name}\" ({$locked->status_code}) was {$action} (was {$previousStatus}).",
                $actor,
                ['from' => $previousStatus, 'to' => $status],
            );

            return $locked->fresh(['creator', 'updater']) ?? $locked;
        });
    }

    public function delete(StockStatus $stockStatus, User $actor): void
    {
        DB::transaction(function () use ($stockStatus): void {
            $locked = StockStatus::query()->lockForUpdate()->findOrFail($stockStatus->id);

            $this->assertCanDelete($locked);

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: list<array{id: int, code: string, reason: string}>}
     */
    public function bulkAction(StockStatusBulkAction $action, array $ids, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));
        $processed = 0;
        $skipped = [];

        DB::transaction(function () use ($action, $uniqueIds, $actor, &$processed, &$skipped): void {
            $statuses = StockStatus::query()
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($statuses as $stockStatus) {
                if ($action === StockStatusBulkAction::Activate) {
                    if ($stockStatus->status === 'active') {
                        $skipped[] = [
                            'id' => $stockStatus->id,
                            'code' => $stockStatus->status_code,
                            'reason' => 'Already active.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($stockStatus, 'active', $actor);
                    $processed++;
                } elseif ($action === StockStatusBulkAction::Deactivate) {
                    if ($stockStatus->status === 'inactive') {
                        $skipped[] = [
                            'id' => $stockStatus->id,
                            'code' => $stockStatus->status_code,
                            'reason' => 'Already inactive.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($stockStatus, 'inactive', $actor);
                    $processed++;
                } elseif ($action === StockStatusBulkAction::Delete) {
                    try {
                        $this->assertCanDelete($stockStatus);
                        $stockStatus->delete();
                        $processed++;
                    } catch (ValidationException $e) {
                        $messages = $e->errors();
                        $reason = $messages['stock_status'][0]
                            ?? $messages['delete'][0]
                            ?? 'Cannot delete this stock status.';
                        $skipped[] = [
                            'id' => $stockStatus->id,
                            'code' => $stockStatus->status_code,
                            'reason' => $reason,
                        ];
                    }
                }
            }
        });

        return [
            'processed' => $processed,
            'skipped' => $skipped,
        ];
    }

    public function assertCanDelete(StockStatus $stockStatus): void
    {
        foreach (self::DEPENDENT_TABLES as $table) {
            if ($this->tableExists($table) && Schema::hasColumn($table, 'stock_status_id')) {
                $inUse = DB::table($table)->where('stock_status_id', $stockStatus->id)->exists();
                if ($inUse) {
                    throw ValidationException::withMessages([
                        'stock_status' => "Cannot delete stock status \"{$stockStatus->status_name}\" because it is referenced by existing stock or transaction records. Deactivate it instead.",
                    ]);
                }
            }
        }
    }

    /**
     * Validate whether a stock status can be used for a given stock operation or release.
     */
    public function assertUsableForOperation(
        StockStatus $stockStatus,
        string $operation,
        ?User $actor = null,
        bool $isRelease = false,
    ): void {
        if (! $stockStatus->isActive()) {
            throw ValidationException::withMessages([
                'stock_status_id' => "Stock status \"{$stockStatus->status_name}\" is inactive and cannot be selected for new transactions.",
            ]);
        }

        if (! $stockStatus->allowsOperation($operation)) {
            throw ValidationException::withMessages([
                'stock_status_id' => "Stock status \"{$stockStatus->status_name}\" does not permit the \"{$operation}\" operation.",
            ]);
        }

        if ($isRelease && $stockStatus->requires_approval_to_release) {
            $authorized = $actor !== null
                && $actor->is_active
                && ! $actor->trashed()
                && ($actor->hasPermission('stock_statuses.toggle_status') || $actor->role?->isPrivileged());

            if (! $authorized) {
                throw ValidationException::withMessages([
                    'stock_status_id' => "Stock status \"{$stockStatus->status_name}\" requires authorized approval to release.",
                ]);
            }
        }
    }

    /**
     * @return array{
     *   total: int,
     *   active: int,
     *   inactive: int,
     *   production_ready: int,
     *   inspection_required: int
     * }
     */
    public function getSummaryCounts(): array
    {
        $row = StockStatus::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count,
                SUM(CASE WHEN status = 'active' AND available_for_production = 1 THEN 1 ELSE 0 END) as production_ready_count,
                SUM(CASE WHEN requires_quality_inspection = 1 THEN 1 ELSE 0 END) as inspection_required_count
            ")
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'active' => (int) ($row?->active_count ?? 0),
            'inactive' => (int) ($row?->inactive_count ?? 0),
            'production_ready' => (int) ($row?->production_ready_count ?? 0),
            'inspection_required' => (int) ($row?->inspection_required_count ?? 0),
        ];
    }

    /**
     * Real DB-backed linked stock records (empty until inventory tables exist).
     *
     * @return list<array<string, mixed>>
     */
    public function getLinkedStock(StockStatus $stockStatus): array
    {
        foreach (['stock_balances', 'inventory_items', 'stock_ledgers'] as $table) {
            if ($this->tableExists($table) && Schema::hasColumn($table, 'stock_status_id')) {
                return DB::table($table)
                    ->where('stock_status_id', $stockStatus->id)
                    ->limit(100)
                    ->get()
                    ->map(static fn (object $row): array => (array) $row)
                    ->all();
            }
        }

        return [];
    }

    public function isCodeAvailable(string $code, ?int $ignoreId = null): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }

        return ! StockStatus::query()
            ->where('status_code', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    public function isNameAvailable(string $name, ?int $ignoreId = null): bool
    {
        $normalized = StockStatus::normalizeName($name);
        if ($normalized === '') {
            return false;
        }

        return ! StockStatus::query()
            ->where('normalized_name', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logActivity(
        StockStatus $stockStatus,
        string $action,
        string $description,
        ?User $actor = null,
        array $metadata = [],
    ): StockStatusActivityLog {
        return StockStatusActivityLog::query()->create([
            'stock_status_id' => $stockStatus->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata !== [] ? $metadata : null,
            'performed_by' => $actor?->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractAttributes(
        array $data,
        string $code,
        string $name,
        ?StockStatus $existing = null,
    ): array {
        $color = isset($data['status_color']) && trim((string) $data['status_color']) !== ''
            ? strtoupper(trim((string) $data['status_color']))
            : ($existing?->status_color ?? '#10B981');

        return [
            'status_code' => $code,
            'status_name' => $name,
            'description' => $this->nullIfEmpty($data['description'] ?? null),
            'status_color' => $color,
            'display_order' => isset($data['display_order']) && $data['display_order'] !== ''
                ? (int) $data['display_order']
                : ($existing?->display_order ?? 0),
            'status' => ($data['status'] ?? $existing?->status ?? 'active') === 'inactive' ? 'inactive' : 'active',
            'available_for_production' => (bool) ($data['available_for_production'] ?? $existing?->available_for_production ?? false),
            'available_for_stock_issue' => (bool) ($data['available_for_stock_issue'] ?? $existing?->available_for_stock_issue ?? false),
            'available_for_transfer' => (bool) ($data['available_for_transfer'] ?? $existing?->available_for_transfer ?? false),
            'available_for_dispatch' => (bool) ($data['available_for_dispatch'] ?? $existing?->available_for_dispatch ?? false),
            'allow_stock_reservation' => (bool) ($data['allow_stock_reservation'] ?? $existing?->allow_stock_reservation ?? false),
            'requires_quality_inspection' => (bool) ($data['requires_quality_inspection'] ?? $existing?->requires_quality_inspection ?? false),
            'requires_approval_to_release' => (bool) ($data['requires_approval_to_release'] ?? $existing?->requires_approval_to_release ?? false),
            'allow_stock_adjustment' => (bool) ($data['allow_stock_adjustment'] ?? $existing?->allow_stock_adjustment ?? false),
            'remarks' => $this->nullIfEmpty($data['remarks'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotForAudit(StockStatus $stockStatus): array
    {
        return [
            'status_code' => $stockStatus->status_code,
            'status_name' => $stockStatus->status_name,
            'status_color' => $stockStatus->status_color,
            'display_order' => (int) $stockStatus->display_order,
            'status' => $stockStatus->status,
            'available_for_production' => (bool) $stockStatus->available_for_production,
            'available_for_stock_issue' => (bool) $stockStatus->available_for_stock_issue,
            'available_for_transfer' => (bool) $stockStatus->available_for_transfer,
            'available_for_dispatch' => (bool) $stockStatus->available_for_dispatch,
            'allow_stock_reservation' => (bool) $stockStatus->allow_stock_reservation,
            'requires_quality_inspection' => (bool) $stockStatus->requires_quality_inspection,
            'requires_approval_to_release' => (bool) $stockStatus->requires_approval_to_release,
            'allow_stock_adjustment' => (bool) $stockStatus->allow_stock_adjustment,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function computeDiff(array $before, array $after): array
    {
        $diff = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $diff[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
            }
        }

        return $diff;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function tableExists(string $table): bool
    {
        $cacheKey = DB::connection();
        if (self::$requestSchemaCache === null) {
            self::$requestSchemaCache = new \WeakMap();
        }
        $map = self::$requestSchemaCache[$cacheKey] ?? [];
        if (! array_key_exists($table, $map)) {
            $map[$table] = Schema::hasTable($table);
            self::$requestSchemaCache[$cacheKey] = $map;
        }

        return $map[$table];
    }

    private function isUniqueConstraintException(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        return in_array($sqlState, ['23000', '23505'], true);
    }
}
