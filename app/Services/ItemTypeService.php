<?php

namespace App\Services;

use App\Enums\ItemTypeBulkAction;
use App\Models\ItemType;
use App\Models\ItemTypeActivityLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ItemTypeService
{
    public const SEQUENCE_KEY = 'item_type';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    public const MANUAL_CODE_MAX_SUFFIX = 89999999;

    /**
     * Future tables that may reference item_types.id.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'items',
        'inventory_items',
        'stock_ledgers',
        'bom_items',
        'production_orders',
        'stock_movements',
        'stock_transactions',
        'purchase_order_items',
        'goods_receipt_notes',
        'material_issues',
        'stock_transfers',
        'stock_adjustments',
        'dispatch_items',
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

        return sprintf('ITP-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Item type code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('ITP-%03d', $next);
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
        $codes = ItemType::query()
            ->where('item_type_code', 'like', 'ITP-%')
            ->pluck('item_type_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^ITP-(\d+)$/', $code, $matches) === 1) {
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

    public function assertValidManualCode(string $code): void
    {
        if (preg_match('/^ITP-(\d+)$/i', $code, $matches) === 1) {
            if (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000) {
                throw ValidationException::withMessages([
                    'item_type_code' => 'Manual ITP- numeric suffix must not exceed 8 digits or be 90000000 or greater.',
                ]);
            }
        }
    }

    /**
     * Validate business/dependency rules for item type flags.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function validateConfiguration(array $config, string $name, ?string $systemKey = null): array
    {
        $errors = [];

        $maintainStock = (bool) ($config['maintain_stock'] ?? false);
        if (! $maintainStock) {
            $stockDependentFields = [
                'allow_stock_issue' => 'Allow Stock Issue cannot be enabled when Maintain Stock is disabled.',
                'allow_stock_transfer' => 'Allow Stock Transfer cannot be enabled when Maintain Stock is disabled.',
                'allow_stock_adjustment' => 'Allow Stock Adjustment cannot be enabled when Maintain Stock is disabled.',
                'allow_negative_stock' => 'Allow Negative Stock cannot be enabled when Maintain Stock is disabled.',
                'track_batch_lot' => 'Track Batch / Lot cannot be enabled when Maintain Stock is disabled.',
                'track_serial_number' => 'Track Serial Number cannot be enabled when Maintain Stock is disabled.',
            ];

            foreach ($stockDependentFields as $field => $message) {
                if ((bool) ($config[$field] ?? false)) {
                    $errors[$field] = $message;
                }
            }
        }

        if ((bool) ($config['can_be_produced'] ?? false) && ! (bool) ($config['allow_production'] ?? false)) {
            $errors['can_be_produced'] = 'Can Be Produced requires Allow Production to be enabled.';
        }

        $normalized = ItemType::normalizeName($name);
        $isScrap = $systemKey === 'scrap' || $normalized === 'scrap material';
        if ($isScrap) {
            $scrapDisallowed = [
                'allow_production' => 'Scrap Material cannot have Allow Production enabled.',
                'can_be_produced' => 'Scrap Material cannot have Can Be Produced enabled.',
                'can_be_used_in_production' => 'Scrap Material cannot be used in production.',
                'can_be_used_as_bom_component' => 'Scrap Material cannot be used as a BOM component.',
                'can_be_dispatched' => 'Scrap Material cannot be marked as dispatchable.',
            ];

            foreach ($scrapDisallowed as $field => $message) {
                if ((bool) ($config[$field] ?? false)) {
                    $errors[$field] = $message;
                }
            }
        }

        $isFinishedGood = $systemKey === 'finished_good' || $normalized === 'finished goods';
        if ($isFinishedGood && ! (bool) ($config['can_be_dispatched'] ?? false)) {
            $errors['can_be_dispatched'] = 'Finished Goods must have Can Be Dispatched enabled.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function assertValidConfiguration(array $config, string $name, ?string $systemKey = null): void
    {
        $errors = $this->validateConfiguration($config, $name, $systemKey);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        ?User $actor = null,
        bool $reconcileSequence = true,
        string $activityAction = 'created',
        ?string $systemKey = null,
        bool $scanExisting = true,
    ): ItemType {
        try {
            return DB::transaction(function () use ($data, $actor, $reconcileSequence, $activityAction, $systemKey, $scanExisting): ItemType {
                $manualCodeProvided = isset($data['item_type_code']) && trim((string) $data['item_type_code']) !== '';
                if ($manualCodeProvided) {
                    $code = strtoupper(trim((string) $data['item_type_code']));
                    $this->assertValidManualCode($code);
                } else {
                    $code = $this->generateNextCode(scanExisting: $scanExisting);
                }

                $name = trim((string) $data['item_type_name']);
                $normalizedName = ItemType::normalizeName($name);

                if (ItemType::query()->where('item_type_code', $code)->exists()) {
                    throw ValidationException::withMessages([
                        'item_type_code' => "Item type code \"{$code}\" is already in use.",
                    ]);
                }

                if (ItemType::query()->where('normalized_name', $normalizedName)->exists()) {
                    throw ValidationException::withMessages([
                        'item_type_name' => "An item type named \"{$name}\" already exists.",
                    ]);
                }

                $attributes = $this->extractAttributes($data, $code, $name);
                $this->assertValidConfiguration($attributes, $name, $systemKey);

                $itemType = new ItemType();
                $itemType->fill($attributes);
                $itemType->normalized_name = $normalizedName;
                $itemType->system_key = $systemKey;
                $itemType->created_by = $actor?->id;
                $itemType->updated_by = $actor?->id;
                $itemType->save();

                if ($reconcileSequence) {
                    $this->reconcileCodeSequence();
                }

                $this->logActivity(
                    $itemType,
                    $activityAction,
                    "Item type \"{$itemType->item_type_name}\" ({$itemType->item_type_code}) was {$activityAction}.",
                    $actor,
                    [
                        'item_type_code' => $itemType->item_type_code,
                    ],
                );

                $fresh = $itemType->fresh(['creator', 'updater']) ?? $itemType;
                $fresh->setAttribute('linked_items_count', 0);

                return $fresh;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'item_type_code' => 'An item type with this code or name already exists.',
                ]);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ItemType $itemType, array $data, User $actor): ItemType
    {
        try {
            return DB::transaction(function () use ($itemType, $data, $actor): ItemType {
                $locked = ItemType::query()->lockForUpdate()->findOrFail($itemType->id);

                $manualCodeProvided = isset($data['item_type_code']) && trim((string) $data['item_type_code']) !== '';
                if ($manualCodeProvided) {
                    $code = strtoupper(trim((string) $data['item_type_code']));
                    if ($code !== $locked->item_type_code) {
                        $this->assertValidManualCode($code);
                    }
                } else {
                    $code = $locked->item_type_code;
                }

                $name = trim((string) ($data['item_type_name'] ?? $locked->item_type_name));
                $normalizedName = ItemType::normalizeName($name);

                if (ItemType::query()
                    ->where('item_type_code', $code)
                    ->whereKeyNot($locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'item_type_code' => "Item type code \"{$code}\" is already in use.",
                    ]);
                }

                if (ItemType::query()
                    ->where('normalized_name', $normalizedName)
                    ->whereKeyNot($locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'item_type_name' => "An item type named \"{$name}\" already exists.",
                    ]);
                }

                $mergedAttributes = $this->extractAttributes($data, $code, $name, $locked);
                $this->assertValidConfiguration($mergedAttributes, $name, $locked->system_key);

                $previousSnapshot = $this->snapshotForAudit($locked);

                $locked->fill($mergedAttributes);
                $locked->normalized_name = $normalizedName;
                $locked->updated_by = $actor->id;
                $locked->save();

                $this->reconcileCodeSequence();

                $changes = $this->computeDiff($previousSnapshot, $this->snapshotForAudit($locked));
                $this->logActivity(
                    $locked,
                    'updated',
                    "Item type \"{$locked->item_type_name}\" ({$locked->item_type_code}) was updated.",
                    $actor,
                    ['changes' => $changes],
                );

                $fresh = $locked->fresh(['creator', 'updater']) ?? $locked;
                $fresh->setAttribute('linked_items_count', $this->countLinkedItems($fresh));

                return $fresh;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'item_type_code' => 'An item type with this code or name already exists.',
                ]);
            }

            throw $e;
        }
    }

    public function toggleStatus(ItemType $itemType, string $status, User $actor): ItemType
    {
        return DB::transaction(function () use ($itemType, $status, $actor): ItemType {
            $locked = ItemType::query()->lockForUpdate()->findOrFail($itemType->id);
            $previousStatus = $locked->status;

            $locked->status = $status;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $status === 'active' ? 'activated' : 'deactivated';
            $this->logActivity(
                $locked,
                $action,
                "Item type \"{$locked->item_type_name}\" ({$locked->item_type_code}) was {$action} (was {$previousStatus}).",
                $actor,
                ['from' => $previousStatus, 'to' => $status],
            );

            $fresh = $locked->fresh(['creator', 'updater']) ?? $locked;
            $fresh->setAttribute('linked_items_count', $this->countLinkedItems($fresh));

            return $fresh;
        });
    }

    public function delete(ItemType $itemType, User $actor): void
    {
        DB::transaction(function () use ($itemType): void {
            $locked = ItemType::query()->lockForUpdate()->findOrFail($itemType->id);

            $this->assertCanDelete($locked);

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: list<array{id: int, code: string, reason: string}>}
     */
    public function bulkAction(ItemTypeBulkAction $action, array $ids, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));
        $processed = 0;
        $skipped = [];

        DB::transaction(function () use ($action, $uniqueIds, $actor, &$processed, &$skipped): void {
            $itemTypes = ItemType::query()
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($itemTypes as $itemType) {
                if ($action === ItemTypeBulkAction::Activate) {
                    if ($itemType->status === 'active') {
                        $skipped[] = [
                            'id' => $itemType->id,
                            'code' => $itemType->item_type_code,
                            'reason' => 'Already active.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($itemType, 'active', $actor);
                    $processed++;
                } elseif ($action === ItemTypeBulkAction::Deactivate) {
                    if ($itemType->status === 'inactive') {
                        $skipped[] = [
                            'id' => $itemType->id,
                            'code' => $itemType->item_type_code,
                            'reason' => 'Already inactive.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($itemType, 'inactive', $actor);
                    $processed++;
                } elseif ($action === ItemTypeBulkAction::Delete) {
                    try {
                        $this->assertCanDelete($itemType);
                        $itemType->delete();
                        $processed++;
                    } catch (ValidationException $e) {
                        $messages = $e->errors();
                        $reason = $messages['item_type'][0]
                            ?? $messages['delete'][0]
                            ?? 'Cannot delete this item type.';
                        $skipped[] = [
                            'id' => $itemType->id,
                            'code' => $itemType->item_type_code,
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

    public function assertCanDelete(ItemType $itemType): void
    {
        if ($this->countLinkedItems($itemType) > 0) {
            throw ValidationException::withMessages([
                'item_type' => "Cannot delete item type \"{$itemType->item_type_name}\" because it is linked to existing items. Deactivate it instead.",
            ]);
        }

        foreach (self::DEPENDENT_TABLES as $table) {
            if ($this->tableExists($table) && Schema::hasColumn($table, 'item_type_id')) {
                $inUse = DB::table($table)->where('item_type_id', $itemType->id)->exists();
                if ($inUse) {
                    throw ValidationException::withMessages([
                        'item_type' => "Cannot delete item type \"{$itemType->item_type_name}\" because it is referenced by existing records. Deactivate it instead.",
                    ]);
                }
            }
        }
    }

    public function assertUsableForItem(ItemType $itemType, ?string $operation = null): void
    {
        if (! $itemType->isActive()) {
            throw ValidationException::withMessages([
                'item_type_id' => "Item type \"{$itemType->item_type_name}\" is inactive and cannot be selected.",
            ]);
        }

        if ($operation !== null && ! $itemType->allowsOperation($operation)) {
            throw ValidationException::withMessages([
                'item_type_id' => "Item type \"{$itemType->item_type_name}\" does not permit the \"{$operation}\" operation.",
            ]);
        }
    }

    public function countLinkedItems(ItemType $itemType): int
    {
        if (! $this->tableExists('items') || ! Schema::hasColumn('items', 'item_type_id')) {
            return 0;
        }

        return (int) DB::table('items')
            ->where('item_type_id', $itemType->id)
            ->count();
    }

    /**
     * @param  Collection<int, ItemType>  $itemTypes
     */
    public function attachLinkedItemsCounts(Collection $itemTypes): void
    {
        if ($itemTypes->isEmpty()) {
            return;
        }

        if (! $this->tableExists('items') || ! Schema::hasColumn('items', 'item_type_id')) {
            foreach ($itemTypes as $itemType) {
                $itemType->setAttribute('linked_items_count', 0);
            }

            return;
        }

        $counts = DB::table('items')
            ->selectRaw('item_type_id, COUNT(*) as aggregate')
            ->whereIn('item_type_id', $itemTypes->pluck('id')->all())
            ->groupBy('item_type_id')
            ->pluck('aggregate', 'item_type_id');

        foreach ($itemTypes as $itemType) {
            $itemType->setAttribute('linked_items_count', (int) ($counts[$itemType->id] ?? 0));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getLinkedItems(ItemType $itemType): array
    {
        if (! $this->tableExists('items') || ! Schema::hasColumn('items', 'item_type_id')) {
            return [];
        }

        $candidateColumns = ['id', 'item_code', 'item_name', 'status'];
        $selectColumns = array_values(array_filter(
            $candidateColumns,
            static fn (string $col): bool => Schema::hasColumn('items', $col),
        ));

        if ($selectColumns === []) {
            return [];
        }

        return DB::table('items')
            ->select($selectColumns)
            ->where('item_type_id', $itemType->id)
            ->limit(100)
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    /**
     * @return array{
     *   total: int,
     *   active: int,
     *   inactive: int,
     *   stock_maintained: int,
     *   production_enabled: int
     * }
     */
    public function getSummaryCounts(): array
    {
        return [
            'total' => ItemType::query()->count(),
            'active' => ItemType::query()->where('status', 'active')->count(),
            'inactive' => ItemType::query()->where('status', 'inactive')->count(),
            'stock_maintained' => ItemType::query()->where('maintain_stock', true)->count(),
            'production_enabled' => ItemType::query()
                ->where(function ($q): void {
                    $q->where('allow_production', true)
                        ->orWhere('can_be_produced', true)
                        ->orWhere('can_be_used_in_production', true)
                        ->orWhere('can_be_used_as_bom_component', true);
                })
                ->count(),
        ];
    }

    public function isCodeAvailable(string $code, ?int $ignoreId = null): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }

        return ! ItemType::query()
            ->where('item_type_code', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    public function isNameAvailable(string $name, ?int $ignoreId = null): bool
    {
        $normalized = ItemType::normalizeName($name);
        if ($normalized === '') {
            return false;
        }

        return ! ItemType::query()
            ->where('normalized_name', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logActivity(
        ItemType $itemType,
        string $action,
        string $description,
        ?User $actor = null,
        array $metadata = [],
    ): ItemTypeActivityLog {
        return ItemTypeActivityLog::query()->create([
            'item_type_id' => $itemType->id,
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
        ?ItemType $existing = null,
    ): array {
        $color = isset($data['status_color']) && trim((string) $data['status_color']) !== ''
            ? strtoupper(trim((string) $data['status_color']))
            : ($existing?->status_color ?? '#3B82F6');

        $description = array_key_exists('description', $data)
            ? $this->nullIfEmpty($data['description'])
            : $existing?->description;

        $remarks = array_key_exists('remarks', $data)
            ? $this->nullIfEmpty($data['remarks'])
            : $existing?->remarks;

        return [
            'item_type_code' => $code,
            'item_type_name' => $name,
            'description' => $description,
            'status_color' => $color,
            'display_order' => isset($data['display_order']) && $data['display_order'] !== ''
                ? (int) $data['display_order']
                : ($existing?->display_order ?? 0),
            'status' => ($data['status'] ?? $existing?->status ?? 'active') === 'inactive' ? 'inactive' : 'active',
            'maintain_stock' => (bool) ($data['maintain_stock'] ?? $existing?->maintain_stock ?? true),
            'allow_purchase' => (bool) ($data['allow_purchase'] ?? $existing?->allow_purchase ?? true),
            'allow_production' => (bool) ($data['allow_production'] ?? $existing?->allow_production ?? false),
            'allow_stock_issue' => (bool) ($data['allow_stock_issue'] ?? $existing?->allow_stock_issue ?? true),
            'allow_stock_transfer' => (bool) ($data['allow_stock_transfer'] ?? $existing?->allow_stock_transfer ?? true),
            'allow_stock_adjustment' => (bool) ($data['allow_stock_adjustment'] ?? $existing?->allow_stock_adjustment ?? true),
            'allow_negative_stock' => (bool) ($data['allow_negative_stock'] ?? $existing?->allow_negative_stock ?? false),
            'track_batch_lot' => (bool) ($data['track_batch_lot'] ?? $existing?->track_batch_lot ?? false),
            'track_serial_number' => (bool) ($data['track_serial_number'] ?? $existing?->track_serial_number ?? false),
            'can_be_used_as_bom_component' => (bool) ($data['can_be_used_as_bom_component'] ?? $existing?->can_be_used_as_bom_component ?? false),
            'can_be_produced' => (bool) ($data['can_be_produced'] ?? $existing?->can_be_produced ?? false),
            'can_be_used_in_production' => (bool) ($data['can_be_used_in_production'] ?? $existing?->can_be_used_in_production ?? false),
            'can_be_dispatched' => (bool) ($data['can_be_dispatched'] ?? $existing?->can_be_dispatched ?? false),
            'remarks' => $remarks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotForAudit(ItemType $itemType): array
    {
        return [
            'item_type_code' => $itemType->item_type_code,
            'item_type_name' => $itemType->item_type_name,
            'description' => $itemType->description,
            'status_color' => $itemType->status_color,
            'display_order' => (int) $itemType->display_order,
            'status' => $itemType->status,
            'maintain_stock' => (bool) $itemType->maintain_stock,
            'allow_purchase' => (bool) $itemType->allow_purchase,
            'allow_production' => (bool) $itemType->allow_production,
            'allow_stock_issue' => (bool) $itemType->allow_stock_issue,
            'allow_stock_transfer' => (bool) $itemType->allow_stock_transfer,
            'allow_stock_adjustment' => (bool) $itemType->allow_stock_adjustment,
            'allow_negative_stock' => (bool) $itemType->allow_negative_stock,
            'track_batch_lot' => (bool) $itemType->track_batch_lot,
            'track_serial_number' => (bool) $itemType->track_serial_number,
            'can_be_used_as_bom_component' => (bool) $itemType->can_be_used_as_bom_component,
            'can_be_produced' => (bool) $itemType->can_be_produced,
            'can_be_used_in_production' => (bool) $itemType->can_be_used_in_production,
            'can_be_dispatched' => (bool) $itemType->can_be_dispatched,
            'remarks' => $itemType->remarks,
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
        if (! app()->bound('request')) {
            return Schema::hasTable($table);
        }

        $cacheKey = request();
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

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        if ($sqlState === '23505') {
            return true;
        }

        if ($sqlState === '23000') {
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            if (in_array($driverCode, [1022, 1062], true)) {
                return true;
            }

            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                return true;
            }
        }

        return false;
    }
}
