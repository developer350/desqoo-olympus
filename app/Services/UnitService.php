<?php

namespace App\Services;

use App\Enums\UnitBulkAction;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UnitService
{
    public const SEQUENCE_KEY = 'unit';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference units.id.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'items',
        'stock_ledgers',
        'inventory_items',
        'bom_items',
        'production_orders',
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

        return sprintf('UOM-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Unit code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('UOM-%03d', $next);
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
        $codes = Unit::query()
            ->where('unit_code', 'like', 'UOM-%')
            ->pluck('unit_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^UOM-(\d+)$/', $code, $matches) === 1) {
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
    public function create(array $data, User $actor, bool $reconcileSequence = true): Unit
    {
        try {
            return DB::transaction(function () use ($data, $actor, $reconcileSequence): Unit {
                $name = trim((string) ($data['unit_name'] ?? ''));
                $symbol = trim((string) ($data['unit_symbol'] ?? ''));
                $normalizedName = Unit::normalizeName($name);
                $normalizedSymbol = Unit::normalizeSymbol($symbol);

                $this->assertUniqueName($normalizedName, null);
                $this->assertUniqueSymbol($normalizedSymbol, null);

                $status = (string) ($data['status'] ?? 'active');

                $code = isset($data['unit_code']) && trim((string) $data['unit_code']) !== ''
                    ? strtoupper(trim((string) $data['unit_code']))
                    : $this->generateNextCode($reconcileSequence);

                $this->assertValidAndUniqueCode($code);

                $isBaseUnit = (bool) ($data['is_base_unit'] ?? false);
                $resolvedBase = $this->resolveBaseUnitAndFactor(
                    $isBaseUnit,
                    isset($data['base_unit_id']) && $data['base_unit_id'] !== '' ? (int) $data['base_unit_id'] : null,
                    $data['conversion_factor'] ?? '1',
                    (bool) ($data['is_variable_factor'] ?? false),
                    null,
                    $status === 'active',
                );

                $allowDecimals = (bool) ($data['allow_decimal_quantity'] ?? false);
                $decimalPrecision = $this->resolveDecimalPrecision($allowDecimals, $data['decimal_precision'] ?? null);

                $unit = new Unit([
                    'unit_code' => $code,
                    'unit_name' => $name,
                    'unit_symbol' => $symbol,
                    'is_base_unit' => $isBaseUnit,
                    'base_unit_id' => $resolvedBase['base_unit_id'],
                    'conversion_factor' => $resolvedBase['conversion_factor'],
                    'is_variable_factor' => $resolvedBase['is_variable_factor'],
                    'decimal_precision' => $decimalPrecision,
                    'allow_decimal_quantity' => $allowDecimals,
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'remarks' => $this->nullableTrim($data['remarks'] ?? null),
                    'status' => $status,
                ]);
                $unit->forceFill([
                    'normalized_name' => $normalizedName,
                    'normalized_symbol' => $normalizedSymbol,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $unit->save();

                if ($reconcileSequence) {
                    $this->reconcileCodeSequence();
                }

                return $unit->load(['baseUnit', 'creator', 'updater'])
                    ->loadCount(['derivedUnits', 'itemCategories']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                // The database constraint was violated - this shouldn't happen if the service
                // validation works correctly, but provides a fallback error message.
                throw ValidationException::withMessages([
                    'unit_code' => 'A unit with the same code, name, or symbol already exists.',
                ]);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Unit $unit, array $data, User $actor): Unit
    {
        try {
            return DB::transaction(function () use ($unit, $data, $actor): Unit {
                $lockedUnit = Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();

                $name = trim((string) ($data['unit_name'] ?? $lockedUnit->unit_name));
                $symbol = trim((string) ($data['unit_symbol'] ?? $lockedUnit->unit_symbol));
                $normalizedName = Unit::normalizeName($name);
                $normalizedSymbol = Unit::normalizeSymbol($symbol);

                $this->assertUniqueName($normalizedName, $lockedUnit->id);
                $this->assertUniqueSymbol($normalizedSymbol, $lockedUnit->id);

                $isBaseUnit = array_key_exists('is_base_unit', $data)
                    ? (bool) $data['is_base_unit']
                    : $lockedUnit->is_base_unit;

                if ($lockedUnit->is_base_unit && ! $isBaseUnit && $lockedUnit->derivedUnits()->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'is_base_unit' => 'Cannot convert a base unit with derived units into a derived unit.',
                    ]);
                }

                $nextStatus = (string) ($data['status'] ?? $lockedUnit->status);
                $this->assertStatusTransitionAllowed($lockedUnit, $nextStatus);

                $baseUnitId = array_key_exists('base_unit_id', $data)
                    ? ($data['base_unit_id'] !== null && $data['base_unit_id'] !== '' ? (int) $data['base_unit_id'] : null)
                    : $lockedUnit->base_unit_id;

                $conversionFactor = array_key_exists('conversion_factor', $data)
                    ? $data['conversion_factor']
                    : $lockedUnit->conversion_factor;

                $isVariableFactor = array_key_exists('is_variable_factor', $data)
                    ? (bool) $data['is_variable_factor']
                    : $lockedUnit->is_variable_factor;

                $resolvedBase = $this->resolveBaseUnitAndFactor(
                    $isBaseUnit,
                    $baseUnitId,
                    $conversionFactor,
                    $isVariableFactor,
                    $lockedUnit->id,
                    $nextStatus === 'active',
                );

                $allowDecimals = array_key_exists('allow_decimal_quantity', $data)
                    ? (bool) $data['allow_decimal_quantity']
                    : $lockedUnit->allow_decimal_quantity;

                $decimalPrecision = $this->resolveDecimalPrecision(
                    $allowDecimals,
                    array_key_exists('decimal_precision', $data) ? $data['decimal_precision'] : $lockedUnit->decimal_precision,
                );

                $lockedUnit->fill([
                    'unit_name' => $name,
                    'unit_symbol' => $symbol,
                    'is_base_unit' => $isBaseUnit,
                    'base_unit_id' => $resolvedBase['base_unit_id'],
                    'conversion_factor' => $resolvedBase['conversion_factor'],
                    'is_variable_factor' => $resolvedBase['is_variable_factor'],
                    'decimal_precision' => $decimalPrecision,
                    'allow_decimal_quantity' => $allowDecimals,
                    'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $lockedUnit->display_order,
                    'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $lockedUnit->description,
                    'remarks' => array_key_exists('remarks', $data) ? $this->nullableTrim($data['remarks']) : $lockedUnit->remarks,
                    'status' => $nextStatus,
                ]);
                $lockedUnit->forceFill([
                    'normalized_name' => $normalizedName,
                    'normalized_symbol' => $normalizedSymbol,
                    'updated_by' => $actor->id,
                ]);
                $lockedUnit->save();

                return ($lockedUnit->fresh(['baseUnit', 'creator', 'updater']) ?? $lockedUnit)
                    ->loadCount(['derivedUnits', 'itemCategories']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'unit_name' => 'A unit with the same name or symbol already exists.',
                ]);
            }
            throw $e;
        }
    }

    public function toggleStatus(Unit $unit, ?string $status, User $actor): Unit
    {
        return DB::transaction(function () use ($unit, $status, $actor): Unit {
            $locked = Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $nextStatus = $status ?? ($locked->status === 'active' ? 'inactive' : 'active');

            $this->assertStatusTransitionAllowed($locked, $nextStatus);

            $locked->forceFill([
                'status' => $nextStatus,
                'updated_by' => $actor->id,
            ])->save();

            return ($locked->fresh(['baseUnit', 'creator', 'updater']) ?? $locked)
                ->loadCount(['derivedUnits', 'itemCategories']);
        });
    }

    public function delete(Unit $unit): void
    {
        DB::transaction(function () use ($unit): void {
            $locked = Unit::query()
                ->whereKey($unit->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            $blocker = $this->getDeletionBlocker($locked);
            if ($blocker !== null) {
                throw ValidationException::withMessages([
                    'unit' => $blocker,
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: int, message: string, tone: 'success'|'warning'}
     */
    public function bulkAction(UnitBulkAction $action, array $ids, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($action, $uniqueIds, $actor): array {
            $query = Unit::query()
                ->with(['baseUnit'])
                ->whereIn('id', $uniqueIds);

            if ($action === UnitBulkAction::Activate) {
                // Base units first so derived units in the same batch can activate.
                $query->orderByDesc('is_base_unit');
            } else {
                // Non-base units first so base units in the same batch can deactivate/delete cleanly.
                $query->orderBy('is_base_unit');
            }

            $units = $query->lockForUpdate()->get();

            $processed = 0;
            $skipped = 0;

            foreach ($units as $unit) {
                if ($action === UnitBulkAction::Activate) {
                    if ($unit->status === 'active') {
                        $skipped++;

                        continue;
                    }

                    try {
                        $unit->refresh();
                        $unit->loadMissing(['baseUnit']);
                        $this->assertStatusTransitionAllowed($unit, 'active');
                        $unit->forceFill([
                            'status' => 'active',
                            'updated_by' => $actor->id,
                        ])->save();
                        $processed++;
                    } catch (ValidationException) {
                        $skipped++;
                    }
                } elseif ($action === UnitBulkAction::Deactivate) {
                    if ($unit->status === 'inactive') {
                        $skipped++;

                        continue;
                    }

                    try {
                        $unit->refresh();
                        $this->assertStatusTransitionAllowed($unit, 'inactive');
                        $unit->forceFill([
                            'status' => 'inactive',
                            'updated_by' => $actor->id,
                        ])->save();
                        $processed++;
                    } catch (ValidationException) {
                        $skipped++;
                    }
                } elseif ($action === UnitBulkAction::Delete) {
                    if ($this->getDeletionBlocker($unit) !== null) {
                        $skipped++;

                        continue;
                    }
                    $unit->delete();
                    $processed++;
                }
            }

            $verb = match ($action) {
                UnitBulkAction::Activate => 'activated',
                UnitBulkAction::Deactivate => 'deactivated',
                UnitBulkAction::Delete => 'deleted',
            };

            if ($processed === 0) {
                return [
                    'processed' => 0,
                    'skipped' => $skipped,
                    'tone' => 'warning',
                    'message' => "No units were {$verb} ({$skipped} skipped).",
                ];
            }

            $message = "{$processed} ".($processed === 1 ? 'unit' : 'units')." {$verb} successfully.";
            if ($skipped > 0) {
                $message .= " {$skipped} skipped.";
            }

            return [
                'processed' => $processed,
                'skipped' => $skipped,
                'tone' => $skipped > 0 ? 'warning' : 'success',
                'message' => $message,
            ];
        });
    }

    public function getDeletionBlocker(Unit $unit): ?string
    {
        if ($unit->derivedUnits()->exists()) {
            return 'Cannot delete a base unit that has derived units. Delete or reassign derived units first.';
        }

        if ($unit->itemCategories()->exists()) {
            return 'Cannot delete a unit that is assigned as the default unit on one or more item categories.';
        }

        if ($this->countLinkedItems($unit) > 0) {
            return 'Cannot delete a unit that is referenced by existing inventory, BOM, or production records.';
        }

        return null;
    }

    public function countLinkedItems(Unit $unit): int
    {
        $total = $unit->item_categories_count !== null
            ? (int) $unit->item_categories_count
            : $unit->itemCategories()->count();

        foreach (self::DEPENDENT_TABLES as $table) {
            if (! $this->hasTable($table)) {
                continue;
            }

            $columns = [];
            foreach (['unit_id', 'default_unit_id', 'uom_id'] as $candidate) {
                if ($this->hasColumn($table, $candidate)) {
                    $columns[] = $candidate;
                }
            }

            if ($columns === []) {
                continue;
            }

            $query = DB::table($table)->where(function ($sub) use ($columns, $unit): void {
                foreach ($columns as $idx => $col) {
                    if ($idx === 0) {
                        $sub->where($col, $unit->id);
                    } else {
                        $sub->orWhere($col, $unit->id);
                    }
                }
            });

            if ($this->hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $total += $query->count();
        }

        return $total;
    }

    /**
     * @return array{total: int, active: int, inactive: int, categories: int, base_units: int}
     */
    public function getSummaryCounts(): array
    {
        $base = Unit::query();

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
            'inactive' => (clone $base)->where('status', 'inactive')->count(),
            'base_units' => (clone $base)->where('is_base_unit', true)->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAvailableBaseUnits(?int $excludeUnitId = null): array
    {
        $units = Unit::query()
            ->active()
            ->baseUnits()
            ->when($excludeUnitId !== null, fn ($q) => $q->where('id', '!=', $excludeUnitId))
            ->orderBy('display_order')
            ->orderBy('unit_name')
            ->get();

        return $units->map(static fn (Unit $unit): array => [
            'id' => $unit->id,
            'unit_code' => $unit->unit_code,
            'unit_name' => $unit->unit_name,
            'unit_symbol' => $unit->unit_symbol,
        ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getOptions(): array
    {
        $units = Unit::query()
            ->active()
            ->orderBy('display_order')
            ->orderBy('unit_name')
            ->get();

        return $units->map(static fn (Unit $unit): array => [
            'id' => $unit->id,
            'unit_code' => $unit->unit_code,
            'unit_name' => $unit->unit_name,
            'unit_symbol' => $unit->unit_symbol,
            'is_base_unit' => (bool) $unit->is_base_unit,
            'decimal_precision' => (int) $unit->decimal_precision,
            'allow_decimal_quantity' => (bool) $unit->allow_decimal_quantity,
            'is_variable_factor' => (bool) $unit->is_variable_factor,
        ])->values()->all();
    }

    /**
     * @return array{base_unit_id: int|null, conversion_factor: string, is_variable_factor: bool}
     */
    private function resolveBaseUnitAndFactor(
        bool $isBaseUnit,
        ?int $baseUnitId,
        mixed $conversionFactor,
        bool $isVariableFactor,
        ?int $ignoreUnitId,
        bool $requireActiveBaseUnit,
    ): array {
        if ($isBaseUnit) {
            return [
                'base_unit_id' => null,
                'conversion_factor' => '1.0000000000',
                'is_variable_factor' => false,
            ];
        }

        if ($baseUnitId === null) {
            throw ValidationException::withMessages([
                'base_unit_id' => 'A base unit is required for derived units.',
            ]);
        }

        if ($ignoreUnitId !== null && $baseUnitId === $ignoreUnitId) {
            throw ValidationException::withMessages([
                'base_unit_id' => 'A unit cannot reference itself as its base unit.',
            ]);
        }

        $baseUnit = Unit::query()->whereKey($baseUnitId)->lockForUpdate()->first();
        if ($baseUnit === null) {
            throw ValidationException::withMessages([
                'base_unit_id' => 'The selected base unit does not exist.',
            ]);
        }

        if (! $baseUnit->is_base_unit) {
            throw ValidationException::withMessages([
                'base_unit_id' => 'The selected unit is not marked as a base unit.',
            ]);
        }

        if ($requireActiveBaseUnit && ! $baseUnit->isActive()) {
            throw ValidationException::withMessages([
                'base_unit_id' => 'The selected base unit must be active.',
            ]);
        }

        $factorStr = $this->normalizeFactor($conversionFactor);
        if ($factorStr === null || bccomp($factorStr, '0', 10) <= 0) {
            throw ValidationException::withMessages([
                'conversion_factor' => 'Conversion factor must be greater than 0.',
            ]);
        }

        return [
            'base_unit_id' => $baseUnit->id,
            'conversion_factor' => $factorStr,
            'is_variable_factor' => $isVariableFactor,
        ];
    }

    private function normalizeFactor(mixed $value): ?string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_float($value)) {
            $raw = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            return null;
        }

        if (
            $raw === ''
            || preg_match('/^\d{1,14}(?:\.\d{1,10})?$/', $raw) !== 1
            || bccomp($raw, '0', 10) <= 0
            || bccomp($raw, '99999999999999.9999999999', 10) > 0
        ) {
            return null;
        }

        return bcadd($raw, '0', 10);
    }

    private function resolveDecimalPrecision(bool $allowDecimals, mixed $precision): int
    {
        if (! $allowDecimals) {
            return 0;
        }

        $intPrecision = is_numeric($precision) ? (int) $precision : 2;
        if ($intPrecision < 1 || $intPrecision > 6) {
            throw ValidationException::withMessages([
                'decimal_precision' => 'Decimal precision must be between 1 and 6 when decimal quantities are allowed.',
            ]);
        }

        return $intPrecision;
    }

    private function assertStatusTransitionAllowed(Unit $unit, string $nextStatus): void
    {
        if ($nextStatus === 'inactive') {
            if ($unit->is_base_unit && $unit->derivedUnits()->where('status', 'active')->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot deactivate a base unit that has active derived units.',
                ]);
            }

            return;
        }

        if (! $unit->is_base_unit && $unit->base_unit_id !== null) {
            $base = Unit::query()->whereKey($unit->base_unit_id)->lockForUpdate()->first();
            if ($base === null || ! $base->isActive()) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot activate a derived unit whose base unit is inactive.',
                ]);
            }
        }
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        // PostgreSQL: 23505 is unique_violation, 23503 is foreign_key_violation
        if ($sqlState === '23505') {
            return true;
        }

        // MySQL / MariaDB: SQLSTATE 23000 covers many integrity violations.
        // Only treat it as a unique violation when the driver error code
        // indicates a duplicate entry (1022 / 1062).  Other 23000 violations
        // (e.g. FK violation 1452, NOT NULL 1048) must be rejected.
        if ($sqlState === '23000') {
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            // MySQL: 1062 = duplicate entry; 1022 = duplicate key name
            if (in_array($driverCode, [1022, 1062], true)) {
                return true;
            }

            // SQLite: all SQLite constraint failures carry driver code 19,
            // so identify them by the exception message text instead.
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                return true;
            }

            return false;
        }

        return false;
    }

    private function assertValidAndUniqueCode(string $code, ?int $ignoreId = null): void
    {
        if (preg_match('/^UOM-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000)) {
            throw ValidationException::withMessages([
                'unit_code' => 'The UOM- numeric suffix must be less than 90000000.',
            ]);
        }

        $exists = Unit::query()
            ->where('unit_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'unit_code' => 'The unit code has already been taken.',
            ]);
        }
    }

    private function assertUniqueName(string $normalizedName, ?int $ignoreId): void
    {
        $exists = Unit::query()
            ->where('normalized_name', $normalizedName)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'unit_name' => 'A unit with this name already exists.',
            ]);
        }
    }

    private function assertUniqueSymbol(string $normalizedSymbol, ?int $ignoreId): void
    {
        $exists = Unit::query()
            ->where('normalized_symbol', $normalizedSymbol)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'unit_symbol' => 'A unit with this symbol already exists.',
            ]);
        }
    }

    private function hasTable(string $table): bool
    {
        return $this->rememberSchemaCheck("table:{$table}", static fn (): bool => Schema::hasTable($table));
    }

    private function hasColumn(string $table, string $column): bool
    {
        return $this->rememberSchemaCheck("col:{$table}.{$column}", static fn (): bool => Schema::hasColumn($table, $column));
    }

    /**
     * @param  callable(): bool  $resolver
     */
    private function rememberSchemaCheck(string $key, callable $resolver): bool
    {
        if (! app()->bound('request')) {
            return $resolver();
        }

        $request = request();
        self::$requestSchemaCache ??= new \WeakMap;

        $cache = self::$requestSchemaCache[$request] ?? [];
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $value = $resolver();
        $cache[$key] = $value;
        self::$requestSchemaCache[$request] = $cache;

        return $value;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
