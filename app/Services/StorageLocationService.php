<?php

namespace App\Services;

use App\Enums\StorageLocationBulkAction;
use App\Enums\StorageLocationType;
use App\Models\StorageLocation;
use App\Models\StorageLocationActivityLog;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class StorageLocationService
{
    public const SEQUENCE_KEY = 'storage_location';

    public const MAX_DEPTH = 20;

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference storage_locations.id for stock or transactions.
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

        return sprintf('LOC-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Storage location code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('LOC-%03d', $next);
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
        $codes = StorageLocation::query()
            ->where('location_code', 'like', 'LOC-%')
            ->pluck('location_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^LOC-(\d+)$/', $code, $matches) === 1) {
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
        User $actor,
        bool $reconcileSequence = true,
        string $activityAction = 'created',
    ): StorageLocation {
        try {
            return DB::transaction(function () use ($data, $actor, $reconcileSequence, $activityAction): StorageLocation {
                $warehouseId = (int) ($data['warehouse_id'] ?? 0);
                $warehouse = Warehouse::query()->find($warehouseId);
                if ($warehouse === null) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Selected warehouse does not exist.',
                    ]);
                }
                if ($warehouse->status !== 'active') {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Cannot create a storage location in an inactive warehouse.',
                    ]);
                }

                $parentId = isset($data['parent_location_id']) && $data['parent_location_id'] !== ''
                    ? (int) $data['parent_location_id']
                    : null;

                $this->assertValidParent($warehouseId, $parentId, null);

                $name = trim((string) ($data['location_name'] ?? ''));
                $normalizedName = Warehouse::normalizeName($name);
                $this->assertUniqueName($warehouseId, $parentId, $normalizedName, null);

                $code = strtoupper(trim((string) ($data['location_code'] ?? '')));
                if ($code === '') {
                    $code = $this->generateNextCode();
                } else {
                    $this->assertUniqueCode($code, null);
                }

                $barcode = isset($data['location_barcode']) && trim((string) $data['location_barcode']) !== ''
                    ? trim((string) $data['location_barcode'])
                    : null;
                if ($barcode !== null) {
                    $this->assertUniqueBarcode($barcode, null);
                }

                $type = StorageLocationType::from((string) $data['location_type']);
                $flags = $this->extractAndValidateOperationFlags($type, $data);
                $capacity = $this->validateCapacity($data);

                $location = new StorageLocation();
                $location->warehouse_id = $warehouseId;
                $location->parent_location_id = $parentId;
                $location->parent_scope_id = $parentId ?? 0;
                $location->location_code = $code;
                $location->location_name = $name;
                $location->normalized_name = $normalizedName;
                $location->location_type = $type;
                $location->description = $this->nullableTrimmed($data['description'] ?? null);
                $location->zone_code = $this->nullableTrimmed($data['zone_code'] ?? null);
                $location->aisle = $this->nullableTrimmed($data['aisle'] ?? null);
                $location->row = $this->nullableTrimmed($data['row'] ?? null);
                $location->area_name = $this->nullableTrimmed($data['area_name'] ?? null);
                $location->location_barcode = $barcode;
                $location->qr_code = $this->nullableTrimmed($data['qr_code'] ?? null) ?? ('DESQOO:LOC:'.$code);

                foreach ($flags as $flag => $val) {
                    $location->{$flag} = $val;
                }

                $location->capacity_tracking = $capacity['capacity_tracking'];
                $location->maximum_capacity = $capacity['maximum_capacity'];
                $location->capacity_unit_id = $capacity['capacity_unit_id'];
                $location->display_order = (int) ($data['display_order'] ?? 0);
                $location->remarks = $this->nullableTrimmed($data['remarks'] ?? null);
                $location->status = (string) ($data['status'] ?? 'active');
                $location->created_by = $actor->id;
                $location->updated_by = $actor->id;
                $location->save();

                if ($reconcileSequence) {
                    $this->reconcileCodeSequence();
                }

                $this->logActivity(
                    $location,
                    $activityAction,
                    "Storage location \"{$location->location_name}\" ({$location->location_code}) was created.",
                    $actor,
                    ['location_code' => $location->location_code, 'warehouse_id' => $location->warehouse_id],
                );

                return $location->fresh(['warehouse', 'parent', 'capacityUnit', 'creator', 'updater']) ?? $location;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintException($e)) {
                throw ValidationException::withMessages([
                    'location_code' => 'A storage location with this code, name, or barcode already exists.',
                ]);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(StorageLocation $location, array $data, User $actor): StorageLocation
    {
        try {
            return DB::transaction(function () use ($location, $data, $actor): StorageLocation {
                $locked = StorageLocation::query()->lockForUpdate()->findOrFail($location->id);

                $warehouseId = array_key_exists('warehouse_id', $data)
                    ? (int) $data['warehouse_id']
                    : $locked->warehouse_id;

                if ($warehouseId !== $locked->warehouse_id) {
                    if ($locked->children()->exists()) {
                        throw ValidationException::withMessages([
                            'warehouse_id' => 'Cannot change warehouse while this storage location has child locations.',
                        ]);
                    }
                    if ($locked->racks()->exists()) {
                        throw ValidationException::withMessages([
                            'warehouse_id' => 'Cannot change warehouse while racks are assigned to this storage location.',
                        ]);
                    }
                    $newWarehouse = Warehouse::query()->find($warehouseId);
                    if ($newWarehouse === null || $newWarehouse->status !== 'active') {
                        throw ValidationException::withMessages([
                            'warehouse_id' => 'Selected warehouse must exist and be active.',
                        ]);
                    }
                }

                $parentId = array_key_exists('parent_location_id', $data)
                    ? ($data['parent_location_id'] !== null && $data['parent_location_id'] !== '' ? (int) $data['parent_location_id'] : null)
                    : $locked->parent_location_id;

                $this->assertValidParent($warehouseId, $parentId, $locked);

                $name = array_key_exists('location_name', $data)
                    ? trim((string) $data['location_name'])
                    : $locked->location_name;
                $normalizedName = Warehouse::normalizeName($name);
                $this->assertUniqueName($warehouseId, $parentId, $normalizedName, $locked->id);

                $code = array_key_exists('location_code', $data)
                    ? strtoupper(trim((string) $data['location_code']))
                    : $locked->location_code;
                $this->assertUniqueCode($code, $locked->id);

                $barcode = array_key_exists('location_barcode', $data)
                    ? $this->nullableTrimmed($data['location_barcode'])
                    : $locked->location_barcode;
                if ($barcode !== null) {
                    $this->assertUniqueBarcode($barcode, $locked->id);
                }

                $type = array_key_exists('location_type', $data)
                    ? StorageLocationType::from((string) $data['location_type'])
                    : $locked->location_type;

                $mergedForFlags = array_merge([
                    'allow_stock_receipt' => $locked->allow_stock_receipt,
                    'allow_stock_issue' => $locked->allow_stock_issue,
                    'allow_stock_transfer' => $locked->allow_stock_transfer,
                    'allow_production_issue' => $locked->allow_production_issue,
                    'allow_finished_goods' => $locked->allow_finished_goods,
                    'allow_mixed_items' => $locked->allow_mixed_items,
                ], $data);
                $flags = $this->extractAndValidateOperationFlags($type, $mergedForFlags);

                $mergedForCapacity = array_merge([
                    'capacity_tracking' => $locked->capacity_tracking,
                    'maximum_capacity' => $locked->maximum_capacity,
                    'capacity_unit_id' => $locked->capacity_unit_id,
                ], $data);
                $capacity = $this->validateCapacity($mergedForCapacity);

                $locked->warehouse_id = $warehouseId;
                $locked->parent_location_id = $parentId;
                $locked->parent_scope_id = $parentId ?? 0;
                $locked->location_code = $code;
                $locked->location_name = $name;
                $locked->normalized_name = $normalizedName;
                $locked->location_type = $type;

                if (array_key_exists('description', $data)) {
                    $locked->description = $this->nullableTrimmed($data['description']);
                }
                if (array_key_exists('zone_code', $data)) {
                    $locked->zone_code = $this->nullableTrimmed($data['zone_code']);
                }
                if (array_key_exists('aisle', $data)) {
                    $locked->aisle = $this->nullableTrimmed($data['aisle']);
                }
                if (array_key_exists('row', $data)) {
                    $locked->row = $this->nullableTrimmed($data['row']);
                }
                if (array_key_exists('area_name', $data)) {
                    $locked->area_name = $this->nullableTrimmed($data['area_name']);
                }
                $locked->location_barcode = $barcode;
                if (array_key_exists('qr_code', $data)) {
                    $locked->qr_code = $this->nullableTrimmed($data['qr_code']) ?? ('DESQOO:LOC:'.$code);
                } elseif ($locked->isDirty('location_code')) {
                    $locked->qr_code = 'DESQOO:LOC:'.$code;
                }

                foreach ($flags as $flag => $val) {
                    $locked->{$flag} = $val;
                }

                $locked->capacity_tracking = $capacity['capacity_tracking'];
                $locked->maximum_capacity = $capacity['maximum_capacity'];
                $locked->capacity_unit_id = $capacity['capacity_unit_id'];

                if (array_key_exists('display_order', $data)) {
                    $locked->display_order = (int) $data['display_order'];
                }
                if (array_key_exists('remarks', $data)) {
                    $locked->remarks = $this->nullableTrimmed($data['remarks']);
                }
                if (array_key_exists('status', $data)) {
                    $locked->status = (string) $data['status'];
                }

                $locked->updated_by = $actor->id;
                $locked->save();

                $this->reconcileCodeSequence();

                $this->logActivity(
                    $locked,
                    'updated',
                    "Storage location \"{$locked->location_name}\" ({$locked->location_code}) was updated.",
                    $actor,
                );

                return $locked->fresh(['warehouse', 'parent', 'capacityUnit', 'creator', 'updater']) ?? $locked;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintException($e)) {
                throw ValidationException::withMessages([
                    'location_code' => 'A storage location with this code, name, or barcode already exists.',
                ]);
            }

            throw $e;
        }
    }

    public function toggleStatus(StorageLocation $location, string $status, User $actor): StorageLocation
    {
        return DB::transaction(function () use ($location, $status, $actor): StorageLocation {
            $locked = StorageLocation::query()->lockForUpdate()->findOrFail($location->id);
            $previousStatus = $locked->status;

            $locked->status = $status;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $status === 'active' ? 'activated' : 'deactivated';
            $this->logActivity(
                $locked,
                $action,
                "Storage location \"{$locked->location_name}\" ({$locked->location_code}) was {$action} (was {$previousStatus}).",
                $actor,
                ['from' => $previousStatus, 'to' => $status],
            );

            return $locked->fresh(['warehouse', 'parent', 'capacityUnit', 'creator', 'updater']) ?? $locked;
        });
    }

    public function delete(StorageLocation $location, User $actor): void
    {
        DB::transaction(function () use ($location, $actor): void {
            $locked = StorageLocation::query()->lockForUpdate()->findOrFail($location->id);

            $this->assertCanDelete($locked);

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: list<array{id: int, code: string, reason: string}>}
     */
    public function bulkAction(StorageLocationBulkAction $action, array $ids, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));
        $processed = 0;
        $skipped = [];

        DB::transaction(function () use ($action, $uniqueIds, $actor, &$processed, &$skipped): void {
            $locations = StorageLocation::query()
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($locations as $location) {
                if ($action === StorageLocationBulkAction::Activate) {
                    if ($location->status === 'active') {
                        $skipped[] = [
                            'id' => $location->id,
                            'code' => $location->location_code,
                            'reason' => 'Already active.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($location, 'active', $actor);
                    $processed++;
                } elseif ($action === StorageLocationBulkAction::Deactivate) {
                    if ($location->status === 'inactive') {
                        $skipped[] = [
                            'id' => $location->id,
                            'code' => $location->location_code,
                            'reason' => 'Already inactive.',
                        ];

                        continue;
                    }
                    $this->toggleStatus($location, 'inactive', $actor);
                    $processed++;
                } elseif ($action === StorageLocationBulkAction::Delete) {
                    try {
                        $this->assertCanDelete($location);
                        $location->delete();
                        $processed++;
                    } catch (ValidationException $e) {
                        $messages = $e->errors();
                        $reason = $messages['storage_location'][0]
                            ?? $messages['delete'][0]
                            ?? 'Cannot delete this storage location.';
                        $skipped[] = [
                            'id' => $location->id,
                            'code' => $location->location_code,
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

    /**
     * Assign or create a rack under this storage location, enforcing same-warehouse constraint.
     *
     * @param  array<string, mixed>  $data
     */
    public function assignOrCreateRack(StorageLocation $location, array $data, User $actor): WarehouseRack
    {
        return DB::transaction(function () use ($location, $data, $actor): WarehouseRack {
            $locked = StorageLocation::query()->lockForUpdate()->findOrFail($location->id);

            if (! empty($data['rack_id'])) {
                $rack = WarehouseRack::query()->lockForUpdate()->find((int) $data['rack_id']);
                if ($rack === null) {
                    throw ValidationException::withMessages([
                        'rack_id' => 'Selected rack does not exist.',
                    ]);
                }
                if ($rack->warehouse_id !== $locked->warehouse_id) {
                    throw ValidationException::withMessages([
                        'rack_id' => 'Rack must belong to the same warehouse as the assigned storage location.',
                    ]);
                }

                $rack->master_storage_location_id = $locked->id;
                $rack->updated_by = $actor->id;
                $rack->save();

                $this->logActivity(
                    $locked,
                    'rack_assigned',
                    "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) was assigned to this storage location.",
                    $actor,
                    ['rack_id' => $rack->id, 'rack_code' => $rack->rack_code],
                );

                return $rack;
            }

            $rackName = trim((string) ($data['rack_name'] ?? ''));
            $rackCode = strtoupper(trim((string) ($data['rack_code'] ?? '')));

            if ($rackCode === '') {
                throw ValidationException::withMessages([
                    'rack_code' => 'Rack code is required.',
                ]);
            }

            $duplicateCode = WarehouseRack::query()
                ->where('warehouse_id', $locked->warehouse_id)
                ->where('rack_code', $rackCode)
                ->exists();
            if ($duplicateCode) {
                throw ValidationException::withMessages([
                    'rack_code' => 'A rack with this code already exists in the selected warehouse.',
                ]);
            }

            $normalizedName = Warehouse::normalizeName($rackName);
            $duplicateName = WarehouseRack::query()
                ->where('warehouse_id', $locked->warehouse_id)
                ->where('normalized_name', $normalizedName)
                ->exists();
            if ($duplicateName) {
                throw ValidationException::withMessages([
                    'rack_name' => 'A rack with this name already exists in the selected warehouse.',
                ]);
            }

            $rack = new WarehouseRack();
            $rack->warehouse_id = $locked->warehouse_id;
            $rack->master_storage_location_id = $locked->id;
            $rack->rack_code = $rackCode;
            $rack->rack_name = $rackName;
            $rack->normalized_name = $normalizedName;
            $rack->rack_type = (string) ($data['rack_type'] ?? 'rack');
            $rack->aisle = $this->nullableTrimmed($data['aisle'] ?? $locked->aisle);
            $rack->shelf_count = (int) ($data['shelf_count'] ?? 1);
            $rack->bin_count = (int) ($data['bin_count'] ?? 1);
            $rack->description = $this->nullableTrimmed($data['description'] ?? null);
            $rack->display_order = (int) ($data['display_order'] ?? 0);
            $rack->status = (string) ($data['status'] ?? 'active');
            $rack->created_by = $actor->id;
            $rack->updated_by = $actor->id;
            $rack->save();

            $this->logActivity(
                $locked,
                'rack_created',
                "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) was created in this storage location.",
                $actor,
                ['rack_id' => $rack->id, 'rack_code' => $rack->rack_code],
            );

            return $rack;
        });
    }

    public function unassignRack(StorageLocation $location, WarehouseRack $rack, User $actor): void
    {
        DB::transaction(function () use ($location, $rack, $actor): void {
            if ($rack->master_storage_location_id !== $location->id) {
                throw ValidationException::withMessages([
                    'rack' => 'This rack is not assigned to the specified storage location.',
                ]);
            }

            $rack->master_storage_location_id = null;
            $rack->updated_by = $actor->id;
            $rack->save();

            $this->logActivity(
                $location,
                'rack_unassigned',
                "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) was unassigned from this storage location.",
                $actor,
                ['rack_id' => $rack->id, 'rack_code' => $rack->rack_code],
            );
        });
    }

    /**
     * @return array{total: int, active: int, inactive: int, occupied: int}
     */
    public function getSummaryCounts(): array
    {
        $row = StorageLocation::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count")
            ->first();

        $occupied = $this->countOccupiedLocations();

        return [
            'total' => (int) ($row?->total ?? 0),
            'active' => (int) ($row?->active_count ?? 0),
            'inactive' => (int) ($row?->inactive_count ?? 0),
            'occupied' => $occupied,
        ];
    }

    /**
     * Real DB-backed stored items list (empty until inventory tables exist).
     *
     * @return list<array<string, mixed>>
     */
    public function getStoredItems(StorageLocation $location): array
    {
        if (! $this->tableExists('inventory_items')) {
            return [];
        }

        if (! Schema::hasColumn('inventory_items', 'storage_location_id')) {
            return [];
        }

        return DB::table('inventory_items')
            ->where('storage_location_id', $location->id)
            ->limit(100)
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    /**
     * Real DB-backed capacity utilization (0 until inventory tables exist).
     *
     * @return array{
     *   capacity_tracking: bool,
     *   maximum_capacity: ?string,
     *   capacity_unit: ?array{id: int, unit_code: string, unit_name: string, unit_symbol: string},
     *   current_utilization: float,
     *   available_capacity: ?float,
     *   utilization_percent: ?float,
     *   has_inventory_module: bool
     * }
     */
    public function getCapacityOverview(StorageLocation $location): array
    {
        $hasInventory = $this->tableExists('inventory_items')
            && Schema::hasColumn('inventory_items', 'storage_location_id');

        $currentUtilization = 0.0;
        if ($hasInventory && Schema::hasColumn('inventory_items', 'quantity')) {
            $currentUtilization = (float) DB::table('inventory_items')
                ->where('storage_location_id', $location->id)
                ->sum('quantity');
        }

        $max = $location->maximum_capacity !== null ? (float) $location->maximum_capacity : null;
        $available = ($location->capacity_tracking && $max !== null)
            ? max(0.0, round($max - $currentUtilization, 3))
            : null;
        $percent = ($location->capacity_tracking && $max !== null && $max > 0)
            ? round(min(100.0, ($currentUtilization / $max) * 100), 2)
            : null;

        return [
            'capacity_tracking' => (bool) $location->capacity_tracking,
            'maximum_capacity' => $location->maximum_capacity !== null ? (string) $location->maximum_capacity : null,
            'capacity_unit' => $location->capacityUnit !== null ? [
                'id' => $location->capacityUnit->id,
                'unit_code' => $location->capacityUnit->unit_code,
                'unit_name' => $location->capacityUnit->unit_name,
                'unit_symbol' => $location->capacityUnit->unit_symbol,
            ] : null,
            'current_utilization' => $currentUtilization,
            'available_capacity' => $available,
            'utilization_percent' => $percent,
            'has_inventory_module' => $hasInventory,
        ];
    }

    /**
     * Collect descendant IDs of a storage location to exclude from parent dropdowns.
     *
     * @return list<int>
     */
    public function getDescendantIds(StorageLocation $location): array
    {
        $all = StorageLocation::query()
            ->where('warehouse_id', $location->warehouse_id)
            ->get(['id', 'parent_location_id']);

        $byParent = [];
        foreach ($all as $row) {
            $pid = $row->parent_location_id ?? 0;
            $byParent[$pid][] = (int) $row->id;
        }

        $descendants = [];
        $queue = [$location->id];
        $visited = [$location->id => true];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($byParent[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $descendants[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $descendants;
    }

    public function isCodeAvailable(string $code, ?int $ignoreId = null): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }

        return ! StorageLocation::query()
            ->where('location_code', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function logActivity(
        StorageLocation $location,
        string $action,
        string $description,
        ?User $actor = null,
        ?array $metadata = null,
    ): StorageLocationActivityLog {
        return StorageLocationActivityLog::query()->create([
            'storage_location_id' => $location->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'performed_by' => $actor?->id,
            'created_at' => now(),
        ]);
    }

    private function assertValidParent(int $warehouseId, ?int $parentId, ?StorageLocation $self): void
    {
        if ($parentId === null) {
            return;
        }

        if ($self !== null && $parentId === $self->id) {
            throw ValidationException::withMessages([
                'parent_location_id' => 'A storage location cannot be its own parent.',
            ]);
        }

        $parent = StorageLocation::query()->find($parentId);
        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_location_id' => 'Selected parent storage location does not exist.',
            ]);
        }

        if ($parent->warehouse_id !== $warehouseId) {
            throw ValidationException::withMessages([
                'parent_location_id' => 'Parent storage location must belong to the same warehouse.',
            ]);
        }

        if ($self !== null) {
            $cursor = $parent;
            $depth = 0;
            while ($cursor !== null && $depth <= self::MAX_DEPTH) {
                if ($cursor->id === $self->id) {
                    throw ValidationException::withMessages([
                        'parent_location_id' => 'Circular parent-child hierarchy is not allowed.',
                    ]);
                }
                $cursor = $cursor->parent_location_id !== null
                    ? StorageLocation::query()->find($cursor->parent_location_id)
                    : null;
                $depth++;
            }
        }
    }

    private function assertUniqueCode(string $code, ?int $ignoreId): void
    {
        $exists = StorageLocation::query()
            ->where('location_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'location_code' => "Storage location code \"{$code}\" already exists.",
            ]);
        }
    }

    private function assertUniqueName(int $warehouseId, ?int $parentId, string $normalizedName, ?int $ignoreId): void
    {
        $parentScopeId = $parentId ?? 0;

        $exists = StorageLocation::query()
            ->where('warehouse_id', $warehouseId)
            ->where('parent_scope_id', $parentScopeId)
            ->where('normalized_name', $normalizedName)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'location_name' => 'A storage location with this name already exists in the selected warehouse and parent location.',
            ]);
        }
    }

    private function assertUniqueBarcode(string $barcode, ?int $ignoreId): void
    {
        $exists = StorageLocation::query()
            ->where('location_barcode', $barcode)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'location_barcode' => "Location barcode \"{$barcode}\" is already assigned to another storage location.",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    private function extractAndValidateOperationFlags(StorageLocationType $type, array $data): array
    {
        $flags = [
            'allow_stock_receipt' => (bool) ($data['allow_stock_receipt'] ?? true),
            'allow_stock_issue' => (bool) ($data['allow_stock_issue'] ?? true),
            'allow_stock_transfer' => (bool) ($data['allow_stock_transfer'] ?? true),
            'allow_production_issue' => (bool) ($data['allow_production_issue'] ?? false),
            'allow_finished_goods' => (bool) ($data['allow_finished_goods'] ?? false),
            'allow_mixed_items' => (bool) ($data['allow_mixed_items'] ?? true),
        ];

        $restricted = $type->restrictedFlags();
        $errors = [];

        foreach ($restricted as $flag) {
            if ($flags[$flag] === true) {
                $label = ucwords(str_replace('_', ' ', $flag));
                $errors[$flag] = "{$label} is not permitted for location type \"{$type->label()}\".";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $flags;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{capacity_tracking: bool, maximum_capacity: ?string, capacity_unit_id: ?int}
     */
    private function validateCapacity(array $data): array
    {
        $tracking = (bool) ($data['capacity_tracking'] ?? false);

        if (! $tracking) {
            return [
                'capacity_tracking' => false,
                'maximum_capacity' => null,
                'capacity_unit_id' => null,
            ];
        }

        $maxRaw = $data['maximum_capacity'] ?? null;
        if ($maxRaw === null || $maxRaw === '' || ! is_numeric($maxRaw) || (float) $maxRaw <= 0) {
            throw ValidationException::withMessages([
                'maximum_capacity' => 'Maximum capacity must be greater than 0 when capacity tracking is enabled.',
            ]);
        }

        $unitId = isset($data['capacity_unit_id']) && $data['capacity_unit_id'] !== ''
            ? (int) $data['capacity_unit_id']
            : null;

        if ($unitId === null) {
            throw ValidationException::withMessages([
                'capacity_unit_id' => 'Capacity unit is required when capacity tracking is enabled.',
            ]);
        }

        $unit = Unit::query()->find($unitId);
        if ($unit === null || $unit->status !== 'active') {
            throw ValidationException::withMessages([
                'capacity_unit_id' => 'Selected capacity unit must exist and be active.',
            ]);
        }

        return [
            'capacity_tracking' => true,
            'maximum_capacity' => number_format((float) $maxRaw, 3, '.', ''),
            'capacity_unit_id' => $unitId,
        ];
    }

    private function assertCanDelete(StorageLocation $location): void
    {
        if ($location->children()->exists()) {
            throw ValidationException::withMessages([
                'storage_location' => "Cannot delete \"{$location->location_name}\" because it has child storage locations.",
            ]);
        }

        if ($location->racks()->exists()) {
            throw ValidationException::withMessages([
                'storage_location' => "Cannot delete \"{$location->location_name}\" because racks are linked to it.",
            ]);
        }

        foreach (self::DEPENDENT_TABLES as $table) {
            if (! $this->tableExists($table)) {
                continue;
            }
            if (! Schema::hasColumn($table, 'storage_location_id')) {
                continue;
            }
            if (DB::table($table)->where('storage_location_id', $location->id)->exists()) {
                throw ValidationException::withMessages([
                    'storage_location' => "Cannot delete \"{$location->location_name}\" because stock or transaction records reference it.",
                ]);
            }
        }
    }

    private function countOccupiedLocations(): int
    {
        if ($this->tableExists('inventory_items') && Schema::hasColumn('inventory_items', 'storage_location_id')) {
            return (int) DB::table('inventory_items')
                ->whereNotNull('storage_location_id')
                ->distinct('storage_location_id')
                ->count('storage_location_id');
        }

        return 0;
    }

    private function tableExists(string $table): bool
    {
        self::$requestSchemaCache ??= new \WeakMap();
        $app = app();
        $cache = self::$requestSchemaCache[$app] ?? [];

        if (! array_key_exists($table, $cache)) {
            $cache[$table] = Schema::hasTable($table);
            self::$requestSchemaCache[$app] = $cache;
        }

        return $cache[$table];
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function isUniqueConstraintException(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19;
    }
}
