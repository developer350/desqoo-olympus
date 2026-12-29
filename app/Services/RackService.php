<?php

namespace App\Services;

use App\Enums\RackBulkAction;
use App\Enums\RackType;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\WarehouseRackActivityLog;
use App\Models\WarehouseRackBin;
use App\Models\WarehouseRackShelf;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RackService
{
    public const SEQUENCE_KEY = 'warehouse_rack';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference warehouse_racks.id for stock or transactions.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'stock_ledgers',
        'inventory_items',
        'stock_movements',
        'stock_transactions',
        'purchase_receipts',
        'production_orders',
        'goods_receipt_notes',
        'material_issues',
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

        return sprintf('RCK-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Rack code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('RCK-%03d', $next);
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

    public function isCodeAvailable(string $code, ?int $ignoreId = null): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }

        return ! WarehouseRack::query()
            ->where('rack_code', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): WarehouseRack
    {
        try {
            return DB::transaction(function () use ($data, $actor): WarehouseRack {
                $warehouseId = (int) $data['warehouse_id'];
                $storageLocationId = (int) $data['master_storage_location_id'];

                $warehouse = Warehouse::query()->find($warehouseId);
                if ($warehouse === null) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Selected warehouse does not exist.',
                    ]);
                }
                if ($warehouse->status !== 'active') {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Cannot create a rack in an inactive warehouse.',
                    ]);
                }

                $storageLocation = StorageLocation::query()->find($storageLocationId);
                if ($storageLocation === null) {
                    throw ValidationException::withMessages([
                        'master_storage_location_id' => 'Selected storage location does not exist.',
                    ]);
                }
                if ((int) $storageLocation->warehouse_id !== $warehouseId) {
                    throw ValidationException::withMessages([
                        'master_storage_location_id' => 'Selected storage location must belong to the selected warehouse.',
                    ]);
                }
                if ($storageLocation->status !== 'active') {
                    throw ValidationException::withMessages([
                        'master_storage_location_id' => 'Cannot assign a rack to an inactive storage location.',
                    ]);
                }

                $rawCode = trim((string) ($data['rack_code'] ?? ''));
                $rackCode = $rawCode !== '' ? strtoupper($rawCode) : $this->generateNextCode();

                if (WarehouseRack::query()->where('rack_code', $rackCode)->exists()) {
                    throw ValidationException::withMessages([
                        'rack_code' => 'This rack code is already in use.',
                    ]);
                }

                $rackName = trim((string) $data['rack_name']);
                $normalizedName = Warehouse::normalizeName($rackName);

                if (WarehouseRack::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('normalized_name', $normalizedName)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'rack_name' => 'A rack with this name already exists in the selected warehouse.',
                    ]);
                }

                $rackNumber = $this->nullableUpperTrimmed($data['rack_number'] ?? null);
                if ($rackNumber !== null && WarehouseRack::query()
                    ->where('master_storage_location_id', $storageLocationId)
                    ->whereRaw('LOWER(rack_number) = ?', [strtolower($rackNumber)])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'rack_number' => 'A rack with this rack number already exists in the selected storage location.',
                    ]);
                }

                $capacityTracking = (bool) ($data['capacity_tracking'] ?? false);
                $maximumCapacity = $this->normalizeDecimal($data['maximum_capacity'] ?? null);
                $capacityUnitId = isset($data['capacity_unit_id']) && $data['capacity_unit_id'] !== ''
                    ? (int) $data['capacity_unit_id']
                    : null;
                $maxWeightPerShelf = $this->normalizeDecimal($data['max_weight_per_shelf'] ?? null);

                $this->validateCapacity($capacityTracking, $maximumCapacity, $capacityUnitId, $maxWeightPerShelf);

                $shelfCount = (int) ($data['shelf_count'] ?? 1);
                $binCount = (int) ($data['bin_count'] ?? 1);

                $rack = new WarehouseRack([
                    'warehouse_id' => $warehouseId,
                    'master_storage_location_id' => $storageLocationId,
                    'rack_code' => $rackCode,
                    'rack_name' => $rackName,
                    'rack_type' => (string) ($data['rack_type'] ?? RackType::HeavyDuty->value),
                    'zone_code' => $this->nullableTrimmed($data['zone_code'] ?? $storageLocation->zone_code),
                    'aisle' => $this->nullableTrimmed($data['aisle'] ?? $storageLocation->aisle),
                    'row' => $this->nullableTrimmed($data['row'] ?? $storageLocation->row),
                    'rack_number' => $rackNumber,
                    'shelf_count' => $shelfCount,
                    'bin_count' => $binCount,
                    'capacity_tracking' => $capacityTracking,
                    'maximum_capacity' => $maximumCapacity,
                    'capacity_unit_id' => $capacityUnitId,
                    'max_weight_per_shelf' => $maxWeightPerShelf,
                    'description' => $this->nullableTrimmed($data['description'] ?? null),
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'remarks' => $this->nullableTrimmed($data['remarks'] ?? null),
                    'status' => (string) ($data['status'] ?? 'active'),
                ]);
                $rack->forceFill([
                    'normalized_name' => $normalizedName,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $rack->save();

                if ($rawCode !== '') {
                    $this->reconcileCodeSequence();
                }

                $this->logActivity(
                    $rack,
                    'created',
                    "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) was created.",
                    $actor,
                    [
                        'warehouse_id' => $warehouseId,
                        'master_storage_location_id' => $storageLocationId,
                        'rack_type' => $rack->rack_type,
                        'status' => $rack->status,
                    ],
                );

                return $rack->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
                    ->loadCount(['shelves', 'bins']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw $this->mapUniqueViolation($e);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(WarehouseRack $rack, array $data, User $actor): WarehouseRack
    {
        try {
            return DB::transaction(function () use ($rack, $data, $actor): WarehouseRack {
                $locked = WarehouseRack::query()->lockForUpdate()->findOrFail($rack->id);
                $before = $locked->only([
                    'warehouse_id',
                    'master_storage_location_id',
                    'rack_code',
                    'rack_name',
                    'rack_type',
                    'zone_code',
                    'aisle',
                    'row',
                    'rack_number',
                    'shelf_count',
                    'bin_count',
                    'capacity_tracking',
                    'maximum_capacity',
                    'capacity_unit_id',
                    'max_weight_per_shelf',
                    'status',
                ]);

                $warehouseId = (int) ($data['warehouse_id'] ?? $locked->warehouse_id);
                $storageLocationId = (int) ($data['master_storage_location_id'] ?? $locked->master_storage_location_id);

                $warehouse = Warehouse::query()->find($warehouseId);
                if ($warehouse === null) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Selected warehouse does not exist.',
                    ]);
                }

                $storageLocation = StorageLocation::query()->find($storageLocationId);
                if ($storageLocation === null) {
                    throw ValidationException::withMessages([
                        'master_storage_location_id' => 'Selected storage location does not exist.',
                    ]);
                }
                if ((int) $storageLocation->warehouse_id !== $warehouseId) {
                    throw ValidationException::withMessages([
                        'master_storage_location_id' => 'Selected storage location must belong to the selected warehouse.',
                    ]);
                }

                $rackCode = array_key_exists('rack_code', $data) && trim((string) $data['rack_code']) !== ''
                    ? strtoupper(trim((string) $data['rack_code']))
                    : $locked->rack_code;

                if ($rackCode !== $locked->rack_code && WarehouseRack::query()
                    ->where('rack_code', $rackCode)
                    ->where('id', '!=', $locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'rack_code' => 'This rack code is already in use.',
                    ]);
                }

                $rackName = trim((string) ($data['rack_name'] ?? $locked->rack_name));
                $normalizedName = Warehouse::normalizeName($rackName);

                if (WarehouseRack::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('normalized_name', $normalizedName)
                    ->where('id', '!=', $locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'rack_name' => 'A rack with this name already exists in the selected warehouse.',
                    ]);
                }

                $rackNumber = array_key_exists('rack_number', $data)
                    ? $this->nullableUpperTrimmed($data['rack_number'])
                    : $locked->rack_number;

                if ($rackNumber !== null && WarehouseRack::query()
                    ->where('master_storage_location_id', $storageLocationId)
                    ->whereRaw('LOWER(rack_number) = ?', [strtolower($rackNumber)])
                    ->where('id', '!=', $locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'rack_number' => 'A rack with this rack number already exists in the selected storage location.',
                    ]);
                }

                $capacityTracking = array_key_exists('capacity_tracking', $data)
                    ? (bool) $data['capacity_tracking']
                    : (bool) $locked->capacity_tracking;
                $maximumCapacity = array_key_exists('maximum_capacity', $data)
                    ? $this->normalizeDecimal($data['maximum_capacity'])
                    : ($locked->maximum_capacity !== null ? (string) $locked->maximum_capacity : null);
                $capacityUnitId = array_key_exists('capacity_unit_id', $data)
                    ? ($data['capacity_unit_id'] !== null && $data['capacity_unit_id'] !== '' ? (int) $data['capacity_unit_id'] : null)
                    : $locked->capacity_unit_id;
                $maxWeightPerShelf = array_key_exists('max_weight_per_shelf', $data)
                    ? $this->normalizeDecimal($data['max_weight_per_shelf'])
                    : ($locked->max_weight_per_shelf !== null ? (string) $locked->max_weight_per_shelf : null);

                $this->validateCapacity($capacityTracking, $maximumCapacity, $capacityUnitId, $maxWeightPerShelf);

                $locked->fill([
                    'warehouse_id' => $warehouseId,
                    'master_storage_location_id' => $storageLocationId,
                    'rack_code' => $rackCode,
                    'rack_name' => $rackName,
                    'rack_type' => (string) ($data['rack_type'] ?? $locked->rack_type),
                    'zone_code' => array_key_exists('zone_code', $data) ? $this->nullableTrimmed($data['zone_code']) : $locked->zone_code,
                    'aisle' => array_key_exists('aisle', $data) ? $this->nullableTrimmed($data['aisle']) : $locked->aisle,
                    'row' => array_key_exists('row', $data) ? $this->nullableTrimmed($data['row']) : $locked->row,
                    'rack_number' => $rackNumber,
                    'shelf_count' => array_key_exists('shelf_count', $data) ? (int) $data['shelf_count'] : $locked->shelf_count,
                    'bin_count' => array_key_exists('bin_count', $data) ? (int) $data['bin_count'] : $locked->bin_count,
                    'capacity_tracking' => $capacityTracking,
                    'maximum_capacity' => $maximumCapacity,
                    'capacity_unit_id' => $capacityUnitId,
                    'max_weight_per_shelf' => $maxWeightPerShelf,
                    'description' => array_key_exists('description', $data) ? $this->nullableTrimmed($data['description']) : $locked->description,
                    'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                    'remarks' => array_key_exists('remarks', $data) ? $this->nullableTrimmed($data['remarks']) : $locked->remarks,
                    'status' => (string) ($data['status'] ?? $locked->status),
                ]);
                $locked->forceFill([
                    'normalized_name' => $normalizedName,
                    'updated_by' => $actor->id,
                ]);
                $locked->save();

                $this->reconcileCodeSequence();

                $after = $locked->only(array_keys($before));
                $changed = array_keys(array_filter(
                    $after,
                    static fn ($val, $key): bool => (string) ($val ?? '') !== (string) ($before[$key] ?? ''),
                    ARRAY_FILTER_USE_BOTH,
                ));

                $this->logActivity(
                    $locked,
                    'updated',
                    "Rack \"{$locked->rack_name}\" ({$locked->rack_code}) was updated.",
                    $actor,
                    ['changed_fields' => $changed],
                );

                return $locked->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
                    ->loadCount(['shelves', 'bins']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw $this->mapUniqueViolation($e);
            }
            throw $e;
        }
    }

    public function toggleStatus(WarehouseRack $rack, string $status, User $actor): WarehouseRack
    {
        return DB::transaction(function () use ($rack, $status, $actor): WarehouseRack {
            $locked = WarehouseRack::query()->lockForUpdate()->findOrFail($rack->id);
            $previous = $locked->status;

            if ($previous === $status) {
                return $locked->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
                    ->loadCount(['shelves', 'bins']);
            }

            $locked->status = $status;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $status === 'active' ? 'activated' : 'deactivated';
            $this->logActivity(
                $locked,
                $action,
                "Rack \"{$locked->rack_name}\" ({$locked->rack_code}) was {$action}.",
                $actor,
                ['previous_status' => $previous, 'new_status' => $status],
            );

            return $locked->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
                ->loadCount(['shelves', 'bins']);
        });
    }

    public function delete(WarehouseRack $rack, User $actor): void
    {
        DB::transaction(function () use ($rack, $actor): void {
            $locked = WarehouseRack::query()->lockForUpdate()->findOrFail($rack->id);

            $blocker = $this->checkDeletionBlockers($locked);
            if ($blocker !== null) {
                throw ValidationException::withMessages(['rack' => $blocker]);
            }

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: int, skipped_reasons: list<string>}
     */
    public function bulkAction(RackBulkAction $action, array $ids, User $actor): array
    {
        return DB::transaction(function () use ($action, $ids, $actor): array {
            $racks = WarehouseRack::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            $processed = 0;
            $skipped = 0;
            $skippedReasons = [];

            foreach ($racks as $rack) {
                if ($action === RackBulkAction::Delete) {
                    $blocker = $this->checkDeletionBlockers($rack);
                    if ($blocker !== null) {
                        $skipped++;
                        $skippedReasons[] = "{$rack->rack_code}: {$blocker}";
                        continue;
                    }
                    $rack->delete();
                    $processed++;
                    continue;
                }

                $targetStatus = $action === RackBulkAction::Activate ? 'active' : 'inactive';
                if ($rack->status === $targetStatus) {
                    $skipped++;
                    $skippedReasons[] = "{$rack->rack_code}: Already {$targetStatus}.";
                    continue;
                }

                $previous = $rack->status;
                $rack->status = $targetStatus;
                $rack->updated_by = $actor->id;
                $rack->save();

                $logAction = $targetStatus === 'active' ? 'activated' : 'deactivated';
                $this->logActivity(
                    $rack,
                    $logAction,
                    "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) was {$logAction} via bulk action.",
                    $actor,
                    ['previous_status' => $previous, 'new_status' => $targetStatus],
                );
                $processed++;
            }

            return [
                'processed' => $processed,
                'skipped' => $skipped,
                'skipped_reasons' => $skippedReasons,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addShelf(WarehouseRack $rack, array $data, User $actor): WarehouseRackShelf
    {
        return DB::transaction(function () use ($rack, $data, $actor): WarehouseRackShelf {
            $locked = WarehouseRack::query()->lockForUpdate()->findOrFail($rack->id);
            $shelfCode = strtoupper(trim((string) $data['shelf_code']));
            $shelfName = trim((string) $data['shelf_name']);

            if (WarehouseRackShelf::query()
                ->where('rack_id', $locked->id)
                ->where('shelf_code', $shelfCode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'shelf_code' => 'A shelf with this code already exists in this rack.',
                ]);
            }

            $shelf = new WarehouseRackShelf([
                'rack_id' => $locked->id,
                'shelf_code' => $shelfCode,
                'shelf_name' => $shelfName,
                'level_number' => max(1, (int) ($data['level_number'] ?? 1)),
                'max_weight' => $this->normalizeDecimal($data['max_weight'] ?? null),
                'max_capacity' => $this->normalizeDecimal($data['max_capacity'] ?? null),
                'description' => $this->nullableTrimmed($data['description'] ?? null),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $shelf->forceFill([
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $shelf->save();

            $this->logActivity(
                $locked,
                'shelf_added',
                "Added shelf \"{$shelf->shelf_name}\" ({$shelf->shelf_code}).",
                $actor,
                ['shelf_id' => $shelf->id, 'shelf_code' => $shelf->shelf_code],
            );

            return $shelf->loadCount('bins');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateShelf(WarehouseRack $rack, WarehouseRackShelf $shelf, array $data, User $actor): WarehouseRackShelf
    {
        if ((int) $shelf->rack_id !== (int) $rack->id) {
            throw ValidationException::withMessages([
                'shelf' => 'The specified shelf does not belong to this rack.',
            ]);
        }

        return DB::transaction(function () use ($rack, $shelf, $data, $actor): WarehouseRackShelf {
            $lockedShelf = WarehouseRackShelf::query()->lockForUpdate()->findOrFail($shelf->id);
            $shelfCode = array_key_exists('shelf_code', $data)
                ? strtoupper(trim((string) $data['shelf_code']))
                : $lockedShelf->shelf_code;

            if ($shelfCode !== $lockedShelf->shelf_code && WarehouseRackShelf::query()
                ->where('rack_id', $rack->id)
                ->where('shelf_code', $shelfCode)
                ->where('id', '!=', $lockedShelf->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'shelf_code' => 'A shelf with this code already exists in this rack.',
                ]);
            }

            $lockedShelf->fill([
                'shelf_code' => $shelfCode,
                'shelf_name' => trim((string) ($data['shelf_name'] ?? $lockedShelf->shelf_name)),
                'level_number' => array_key_exists('level_number', $data) ? max(1, (int) $data['level_number']) : $lockedShelf->level_number,
                'max_weight' => array_key_exists('max_weight', $data) ? $this->normalizeDecimal($data['max_weight']) : $lockedShelf->max_weight,
                'max_capacity' => array_key_exists('max_capacity', $data) ? $this->normalizeDecimal($data['max_capacity']) : $lockedShelf->max_capacity,
                'description' => array_key_exists('description', $data) ? $this->nullableTrimmed($data['description']) : $lockedShelf->description,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $lockedShelf->display_order,
                'status' => (string) ($data['status'] ?? $lockedShelf->status),
            ]);
            $lockedShelf->forceFill(['updated_by' => $actor->id]);
            $lockedShelf->save();

            $this->logActivity(
                $rack,
                'shelf_updated',
                "Updated shelf \"{$lockedShelf->shelf_name}\" ({$lockedShelf->shelf_code}).",
                $actor,
                ['shelf_id' => $lockedShelf->id, 'shelf_code' => $lockedShelf->shelf_code],
            );

            return $lockedShelf->loadCount('bins');
        });
    }

    public function deleteShelf(WarehouseRack $rack, WarehouseRackShelf $shelf, User $actor): void
    {
        if ((int) $shelf->rack_id !== (int) $rack->id) {
            throw ValidationException::withMessages([
                'shelf' => 'The specified shelf does not belong to this rack.',
            ]);
        }

        DB::transaction(function () use ($rack, $shelf, $actor): void {
            if ($shelf->bins()->exists()) {
                throw ValidationException::withMessages([
                    'shelf' => 'Cannot delete this shelf because bins are assigned to it. Reassign or remove the bins first.',
                ]);
            }

            $code = $shelf->shelf_code;
            $name = $shelf->shelf_name;
            $shelf->delete();

            $this->logActivity(
                $rack,
                'shelf_deleted',
                "Removed shelf \"{$name}\" ({$code}).",
                $actor,
                ['shelf_code' => $code],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addBin(WarehouseRack $rack, array $data, User $actor): WarehouseRackBin
    {
        return DB::transaction(function () use ($rack, $data, $actor): WarehouseRackBin {
            $locked = WarehouseRack::query()->lockForUpdate()->findOrFail($rack->id);
            $binCode = strtoupper(trim((string) $data['bin_code']));
            $binName = trim((string) $data['bin_name']);
            $shelfId = isset($data['shelf_id']) && $data['shelf_id'] !== '' ? (int) $data['shelf_id'] : null;

            if ($shelfId !== null) {
                $shelf = WarehouseRackShelf::query()->find($shelfId);
                if ($shelf === null || (int) $shelf->rack_id !== (int) $locked->id) {
                    throw ValidationException::withMessages([
                        'shelf_id' => 'Selected shelf must belong to this rack.',
                    ]);
                }
            }

            if (WarehouseRackBin::query()
                ->where('rack_id', $locked->id)
                ->where('bin_code', $binCode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'bin_code' => 'A bin with this code already exists in this rack.',
                ]);
            }

            $bin = new WarehouseRackBin([
                'rack_id' => $locked->id,
                'shelf_id' => $shelfId,
                'bin_code' => $binCode,
                'bin_name' => $binName,
                'bin_barcode' => $this->nullableTrimmed($data['bin_barcode'] ?? null),
                'max_capacity' => $this->normalizeDecimal($data['max_capacity'] ?? null),
                'description' => $this->nullableTrimmed($data['description'] ?? null),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $bin->forceFill([
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $bin->save();

            $this->logActivity(
                $locked,
                'bin_added',
                "Added bin \"{$bin->bin_name}\" ({$bin->bin_code}).",
                $actor,
                ['bin_id' => $bin->id, 'bin_code' => $bin->bin_code, 'shelf_id' => $shelfId],
            );

            return $bin->load('shelf');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBin(WarehouseRack $rack, WarehouseRackBin $bin, array $data, User $actor): WarehouseRackBin
    {
        if ((int) $bin->rack_id !== (int) $rack->id) {
            throw ValidationException::withMessages([
                'bin' => 'The specified bin does not belong to this rack.',
            ]);
        }

        return DB::transaction(function () use ($rack, $bin, $data, $actor): WarehouseRackBin {
            $lockedBin = WarehouseRackBin::query()->lockForUpdate()->findOrFail($bin->id);
            $binCode = array_key_exists('bin_code', $data)
                ? strtoupper(trim((string) $data['bin_code']))
                : $lockedBin->bin_code;

            if ($binCode !== $lockedBin->bin_code && WarehouseRackBin::query()
                ->where('rack_id', $rack->id)
                ->where('bin_code', $binCode)
                ->where('id', '!=', $lockedBin->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'bin_code' => 'A bin with this code already exists in this rack.',
                ]);
            }

            $shelfId = array_key_exists('shelf_id', $data)
                ? ($data['shelf_id'] !== null && $data['shelf_id'] !== '' ? (int) $data['shelf_id'] : null)
                : $lockedBin->shelf_id;

            if ($shelfId !== null) {
                $shelf = WarehouseRackShelf::query()->find($shelfId);
                if ($shelf === null || (int) $shelf->rack_id !== (int) $rack->id) {
                    throw ValidationException::withMessages([
                        'shelf_id' => 'Selected shelf must belong to this rack.',
                    ]);
                }
            }

            $lockedBin->fill([
                'shelf_id' => $shelfId,
                'bin_code' => $binCode,
                'bin_name' => trim((string) ($data['bin_name'] ?? $lockedBin->bin_name)),
                'bin_barcode' => array_key_exists('bin_barcode', $data) ? $this->nullableTrimmed($data['bin_barcode']) : $lockedBin->bin_barcode,
                'max_capacity' => array_key_exists('max_capacity', $data) ? $this->normalizeDecimal($data['max_capacity']) : $lockedBin->max_capacity,
                'description' => array_key_exists('description', $data) ? $this->nullableTrimmed($data['description']) : $lockedBin->description,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $lockedBin->display_order,
                'status' => (string) ($data['status'] ?? $lockedBin->status),
            ]);
            $lockedBin->forceFill(['updated_by' => $actor->id]);
            $lockedBin->save();

            $this->logActivity(
                $rack,
                'bin_updated',
                "Updated bin \"{$lockedBin->bin_name}\" ({$lockedBin->bin_code}).",
                $actor,
                ['bin_id' => $lockedBin->id, 'bin_code' => $lockedBin->bin_code],
            );

            return $lockedBin->load('shelf');
        });
    }

    public function deleteBin(WarehouseRack $rack, WarehouseRackBin $bin, User $actor): void
    {
        if ((int) $bin->rack_id !== (int) $rack->id) {
            throw ValidationException::withMessages([
                'bin' => 'The specified bin does not belong to this rack.',
            ]);
        }

        DB::transaction(function () use ($rack, $bin, $actor): void {
            $code = $bin->bin_code;
            $name = $bin->bin_name;
            $bin->delete();

            $this->logActivity(
                $rack,
                'bin_deleted',
                "Removed bin \"{$name}\" ({$code}).",
                $actor,
                ['bin_code' => $code],
            );
        });
    }

    /**
     * @return array{total: int, active: int, inactive: int, warehouses_with_racks: int}
     */
    public function getSummaryCounts(): array
    {
        $row = WarehouseRack::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count")
            ->selectRaw('COUNT(DISTINCT warehouse_id) as warehouses_count')
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'active' => (int) ($row?->active_count ?? 0),
            'inactive' => (int) ($row?->inactive_count ?? 0),
            'warehouses_with_racks' => (int) ($row?->warehouses_count ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getStoredItems(WarehouseRack $rack): array
    {
        return [];
    }

    /**
     * @return array{
     *   capacity_tracking: bool,
     *   maximum_capacity: string|null,
     *   max_weight_per_shelf: string|null,
     *   capacity_unit: array{id: int, unit_code: string, unit_name: string, unit_symbol: string}|null,
     *   current_utilization: float,
     *   available_capacity: float|null,
     *   utilization_percent: float|null,
     *   configured_shelves_count: int,
     *   configured_bins_count: int,
     *   has_inventory_module: bool
     * }
     */
    public function getCapacityOverview(WarehouseRack $rack): array
    {
        $rack->loadMissing('capacityUnit');
        $rack->loadCount(['shelves', 'bins']);
        $maxCap = $rack->maximum_capacity !== null ? (float) $rack->maximum_capacity : null;

        return [
            'capacity_tracking' => (bool) $rack->capacity_tracking,
            'maximum_capacity' => $rack->maximum_capacity !== null ? (string) $rack->maximum_capacity : null,
            'max_weight_per_shelf' => $rack->max_weight_per_shelf !== null ? (string) $rack->max_weight_per_shelf : null,
            'capacity_unit' => $rack->capacityUnit ? [
                'id' => $rack->capacityUnit->id,
                'unit_code' => $rack->capacityUnit->unit_code,
                'unit_name' => $rack->capacityUnit->unit_name,
                'unit_symbol' => $rack->capacityUnit->unit_symbol,
            ] : null,
            'current_utilization' => 0.0,
            'available_capacity' => $maxCap,
            'utilization_percent' => $maxCap !== null && $maxCap > 0 ? 0.0 : null,
            'configured_shelves_count' => (int) ($rack->shelves_count ?? 0),
            'configured_bins_count' => (int) ($rack->bins_count ?? 0),
            'has_inventory_module' => false,
        ];
    }

    public function logActivity(
        WarehouseRack $rack,
        string $action,
        string $description,
        ?User $actor = null,
        ?array $metadata = null,
    ): void {
        WarehouseRackActivityLog::query()->create([
            'rack_id' => $rack->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'performed_by' => $actor?->id,
            'created_at' => now(),
        ]);
    }

    private function validateCapacity(
        bool $capacityTracking,
        ?string $maximumCapacity,
        ?int $capacityUnitId,
        ?string $maxWeightPerShelf,
    ): void {
        if ($capacityTracking && ($maximumCapacity === null || (float) $maximumCapacity <= 0)) {
            throw ValidationException::withMessages([
                'maximum_capacity' => 'Maximum capacity must be greater than zero when capacity tracking is enabled.',
            ]);
        }

        if ($maximumCapacity !== null && (float) $maximumCapacity <= 0) {
            throw ValidationException::withMessages([
                'maximum_capacity' => 'Maximum capacity must be greater than zero.',
            ]);
        }

        if ($maximumCapacity !== null && $capacityUnitId === null) {
            throw ValidationException::withMessages([
                'capacity_unit_id' => 'Capacity unit is required when maximum capacity is entered.',
            ]);
        }

        if ($capacityUnitId !== null && ! Unit::query()->whereKey($capacityUnitId)->exists()) {
            throw ValidationException::withMessages([
                'capacity_unit_id' => 'Selected capacity unit does not exist.',
            ]);
        }

        if ($maxWeightPerShelf !== null && (float) $maxWeightPerShelf <= 0) {
            throw ValidationException::withMessages([
                'max_weight_per_shelf' => 'Maximum weight per shelf must be greater than zero.',
            ]);
        }
    }

    private function checkDeletionBlockers(WarehouseRack $rack): ?string
    {
        if ($this->hasDependentRecords($rack->id)) {
            return 'Cannot delete this rack because stock or inventory transactions are linked to it.';
        }

        return null;
    }

    private function hasDependentRecords(int $rackId): bool
    {
        foreach (self::DEPENDENT_TABLES as $table) {
            if (! $this->tableAndColumnExist($table, 'rack_id')) {
                continue;
            }
            if (DB::table($table)->where('rack_id', $rackId)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function tableAndColumnExist(string $table, string $column): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, $column);
    }

    private function findMaxExistingCodeNumber(): int
    {
        $codes = WarehouseRack::query()
            ->where('rack_code', 'like', 'RCK-%')
            ->pluck('rack_code');

        $max = 0;
        foreach ($codes as $code) {
            if (preg_match('/^RCK-(\d+)$/i', (string) $code, $matches) === 1) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $max;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpperTrimmed(mixed $value): ?string
    {
        $trimmed = $this->nullableTrimmed($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }

    private function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 3, '.', '');
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? '';

        return in_array($sqlState, ['23000', '23505'], true);
    }

    private function mapUniqueViolation(QueryException $e): ValidationException
    {
        $message = $e->getMessage();

        if (str_contains($message, 'uq_warehouse_racks_code') || str_contains($message, 'uq_wh_rack_code')) {
            return ValidationException::withMessages([
                'rack_code' => 'This rack code is already in use.',
            ]);
        }

        if (str_contains($message, 'uq_wh_rack_norm_name')) {
            return ValidationException::withMessages([
                'rack_name' => 'A rack with this name already exists in the selected warehouse.',
            ]);
        }

        if (str_contains($message, 'uq_wr_loc_rack_number')) {
            return ValidationException::withMessages([
                'rack_number' => 'A rack with this rack number already exists in the selected storage location.',
            ]);
        }

        return ValidationException::withMessages([
            'rack_code' => 'A rack with these details already exists.',
        ]);
    }
}
