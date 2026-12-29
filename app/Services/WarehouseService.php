<?php

namespace App\Services;

use App\Enums\WarehouseBulkAction;
use App\Enums\WarehouseType;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseActivityLog;
use App\Models\WarehouseRack;
use App\Models\WarehouseStorageLocation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public const SEQUENCE_KEY = 'warehouse';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference warehouses.id for stock or transactions.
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

        return sprintf('WH-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Warehouse code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('WH-%03d', $next);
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
        $codes = Warehouse::query()
            ->where('warehouse_code', 'like', 'WH-%')
            ->pluck('warehouse_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^WH-(\d+)$/', $code, $matches) === 1) {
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
    ): Warehouse {
        try {
            return DB::transaction(function () use ($data, $actor, $reconcileSequence, $activityAction): Warehouse {
                $name = trim((string) ($data['warehouse_name'] ?? ''));
                $normalizedName = Warehouse::normalizeName($name);
                $this->assertUniqueName($normalizedName, null);

                $status = (string) ($data['status'] ?? 'active');
                $isDefault = (bool) ($data['is_default'] ?? false);

                if ($isDefault && $status !== 'active') {
                    throw ValidationException::withMessages([
                        'is_default' => 'An inactive warehouse cannot be set as the default warehouse.',
                    ]);
                }

                $code = isset($data['warehouse_code']) && trim((string) $data['warehouse_code']) !== ''
                    ? strtoupper(trim((string) $data['warehouse_code']))
                    : $this->generateNextCode($reconcileSequence);

                $this->assertValidAndUniqueCode($code);

                if ($isDefault) {
                    $this->clearExistingDefault(null, $actor);
                }

                $warehouseType = $data['warehouse_type'] instanceof WarehouseType
                    ? $data['warehouse_type']->value
                    : (string) ($data['warehouse_type'] ?? WarehouseType::General->value);

                $warehouse = new Warehouse([
                    'warehouse_code' => $code,
                    'warehouse_name' => $name,
                    'warehouse_type' => $warehouseType,
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'address_line_1' => $this->nullableTrim($data['address_line_1'] ?? null),
                    'address_line_2' => $this->nullableTrim($data['address_line_2'] ?? null),
                    'country' => $this->nullableTrim($data['country'] ?? null),
                    'state' => $this->nullableTrim($data['state'] ?? null),
                    'district' => $this->nullableTrim($data['district'] ?? null),
                    'city' => $this->nullableTrim($data['city'] ?? null),
                    'pin_code' => $this->nullableTrim($data['pin_code'] ?? null),
                    'contact_person' => $this->nullableTrim($data['contact_person'] ?? null),
                    'contact_number' => $this->nullableTrim($data['contact_number'] ?? null),
                    'email' => $this->nullableTrim($data['email'] ?? null),
                    'allow_stock_receipt' => array_key_exists('allow_stock_receipt', $data) ? (bool) $data['allow_stock_receipt'] : true,
                    'allow_stock_issue' => array_key_exists('allow_stock_issue', $data) ? (bool) $data['allow_stock_issue'] : true,
                    'allow_stock_transfer' => array_key_exists('allow_stock_transfer', $data) ? (bool) $data['allow_stock_transfer'] : true,
                    'allow_production_issue' => (bool) ($data['allow_production_issue'] ?? false),
                    'allow_finished_goods_storage' => (bool) ($data['allow_finished_goods_storage'] ?? false),
                    'allow_negative_stock' => (bool) ($data['allow_negative_stock'] ?? false),
                    'is_default' => $isDefault,
                    'track_storage_locations' => (bool) ($data['track_storage_locations'] ?? false),
                    'track_rack_shelf_bin' => (bool) ($data['track_rack_shelf_bin'] ?? false),
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'remarks' => $this->nullableTrim($data['remarks'] ?? null),
                    'status' => $status,
                ]);
                $warehouse->forceFill([
                    'normalized_name' => $normalizedName,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $warehouse->save();

                $this->logActivity(
                    $warehouse,
                    $activityAction,
                    $activityAction === 'imported'
                        ? "Warehouse \"{$warehouse->warehouse_name}\" ({$warehouse->warehouse_code}) was imported."
                        : "Warehouse \"{$warehouse->warehouse_name}\" ({$warehouse->warehouse_code}) was created.",
                    null,
                    $this->snapshotWarehouse($warehouse),
                    $actor,
                );

                if ($reconcileSequence) {
                    $this->reconcileCodeSequence();
                }

                return $warehouse->load(['creator', 'updater'])
                    ->loadCount(['storageLocations', 'racks']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'warehouse_code' => 'A warehouse with the same code or name already exists.',
                ]);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Warehouse $warehouse, array $data, User $actor): Warehouse
    {
        try {
            return DB::transaction(function () use ($warehouse, $data, $actor): Warehouse {
                $locked = Warehouse::query()->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
                $oldSnapshot = $this->snapshotWarehouse($locked);

                $name = trim((string) ($data['warehouse_name'] ?? $locked->warehouse_name));
                $normalizedName = Warehouse::normalizeName($name);
                $this->assertUniqueName($normalizedName, $locked->id);

                $nextStatus = (string) ($data['status'] ?? $locked->status);
                $nextIsDefault = array_key_exists('is_default', $data)
                    ? (bool) $data['is_default']
                    : (bool) $locked->is_default;

                if ($nextIsDefault && $nextStatus !== 'active') {
                    throw ValidationException::withMessages([
                        'is_default' => 'An inactive warehouse cannot be set as the default warehouse.',
                    ]);
                }

                if ($nextIsDefault && ! $locked->is_default) {
                    $this->clearExistingDefault($locked->id, $actor);
                }

                $warehouseType = array_key_exists('warehouse_type', $data)
                    ? ($data['warehouse_type'] instanceof WarehouseType ? $data['warehouse_type']->value : (string) $data['warehouse_type'])
                    : ($locked->warehouse_type?->value ?? WarehouseType::General->value);

                $locked->fill([
                    'warehouse_name' => $name,
                    'warehouse_type' => $warehouseType,
                    'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $locked->description,
                    'address_line_1' => array_key_exists('address_line_1', $data) ? $this->nullableTrim($data['address_line_1']) : $locked->address_line_1,
                    'address_line_2' => array_key_exists('address_line_2', $data) ? $this->nullableTrim($data['address_line_2']) : $locked->address_line_2,
                    'country' => array_key_exists('country', $data) ? $this->nullableTrim($data['country']) : $locked->country,
                    'state' => array_key_exists('state', $data) ? $this->nullableTrim($data['state']) : $locked->state,
                    'district' => array_key_exists('district', $data) ? $this->nullableTrim($data['district']) : $locked->district,
                    'city' => array_key_exists('city', $data) ? $this->nullableTrim($data['city']) : $locked->city,
                    'pin_code' => array_key_exists('pin_code', $data) ? $this->nullableTrim($data['pin_code']) : $locked->pin_code,
                    'contact_person' => array_key_exists('contact_person', $data) ? $this->nullableTrim($data['contact_person']) : $locked->contact_person,
                    'contact_number' => array_key_exists('contact_number', $data) ? $this->nullableTrim($data['contact_number']) : $locked->contact_number,
                    'email' => array_key_exists('email', $data) ? $this->nullableTrim($data['email']) : $locked->email,
                    'allow_stock_receipt' => array_key_exists('allow_stock_receipt', $data) ? (bool) $data['allow_stock_receipt'] : $locked->allow_stock_receipt,
                    'allow_stock_issue' => array_key_exists('allow_stock_issue', $data) ? (bool) $data['allow_stock_issue'] : $locked->allow_stock_issue,
                    'allow_stock_transfer' => array_key_exists('allow_stock_transfer', $data) ? (bool) $data['allow_stock_transfer'] : $locked->allow_stock_transfer,
                    'allow_production_issue' => array_key_exists('allow_production_issue', $data) ? (bool) $data['allow_production_issue'] : $locked->allow_production_issue,
                    'allow_finished_goods_storage' => array_key_exists('allow_finished_goods_storage', $data) ? (bool) $data['allow_finished_goods_storage'] : $locked->allow_finished_goods_storage,
                    'allow_negative_stock' => array_key_exists('allow_negative_stock', $data) ? (bool) $data['allow_negative_stock'] : $locked->allow_negative_stock,
                    'is_default' => $nextIsDefault,
                    'track_storage_locations' => array_key_exists('track_storage_locations', $data) ? (bool) $data['track_storage_locations'] : $locked->track_storage_locations,
                    'track_rack_shelf_bin' => array_key_exists('track_rack_shelf_bin', $data) ? (bool) $data['track_rack_shelf_bin'] : $locked->track_rack_shelf_bin,
                    'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                    'remarks' => array_key_exists('remarks', $data) ? $this->nullableTrim($data['remarks']) : $locked->remarks,
                    'status' => $nextStatus,
                ]);
                $locked->forceFill([
                    'normalized_name' => $normalizedName,
                    'updated_by' => $actor->id,
                ]);
                $locked->save();

                $newSnapshot = $this->snapshotWarehouse($locked);
                $changedKeys = $this->diffKeys($oldSnapshot, $newSnapshot);

                if ($changedKeys !== []) {
                    $this->logActivity(
                        $locked,
                        'updated',
                        'Updated warehouse fields: '.implode(', ', $changedKeys).'.',
                        array_intersect_key($oldSnapshot, array_flip($changedKeys)),
                        array_intersect_key($newSnapshot, array_flip($changedKeys)),
                        $actor,
                    );
                }

                return ($locked->fresh(['creator', 'updater']) ?? $locked)
                    ->loadCount(['storageLocations', 'racks']);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'warehouse_name' => 'A warehouse with the same name already exists.',
                ]);
            }
            throw $e;
        }
    }

    public function toggleStatus(Warehouse $warehouse, string $status, User $actor): Warehouse
    {
        return DB::transaction(function () use ($warehouse, $status, $actor): Warehouse {
            $locked = Warehouse::query()->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();

            if ($status === 'inactive' && $locked->is_default) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot deactivate the default warehouse. Assign another default warehouse first.',
                ]);
            }

            $oldStatus = $locked->status;
            if ($oldStatus !== $status) {
                $locked->status = $status;
                $locked->forceFill(['updated_by' => $actor->id]);
                $locked->save();

                $this->logActivity(
                    $locked,
                    'status_changed',
                    "Warehouse status changed from {$oldStatus} to {$status}.",
                    ['status' => $oldStatus],
                    ['status' => $status],
                    $actor,
                );
            }

            return ($locked->fresh(['creator', 'updater']) ?? $locked)
                ->loadCount(['storageLocations', 'racks']);
        });
    }

    public function delete(Warehouse $warehouse): void
    {
        DB::transaction(function () use ($warehouse): void {
            $locked = Warehouse::query()->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();

            $linkedCount = $this->countLinkedRecords($locked);
            if ($linkedCount > 0) {
                throw ValidationException::withMessages([
                    'warehouse' => "Cannot delete warehouse \"{$locked->warehouse_name}\" because stock or transaction records are linked to it.",
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{tone: string, message: string, processed_count: int, skipped_count: int}
     */
    public function bulkAction(WarehouseBulkAction $action, array $ids, User $actor): array
    {
        $warehouses = Warehouse::query()->whereIn('id', $ids)->get();
        $processed = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($warehouses as $warehouse) {
            try {
                if ($action === WarehouseBulkAction::Activate) {
                    if ($warehouse->status !== 'active') {
                        $this->toggleStatus($warehouse, 'active', $actor);
                        $processed++;
                    }
                } elseif ($action === WarehouseBulkAction::Deactivate) {
                    if ($warehouse->status !== 'inactive') {
                        $this->toggleStatus($warehouse, 'inactive', $actor);
                        $processed++;
                    }
                } elseif ($action === WarehouseBulkAction::Delete) {
                    $this->delete($warehouse);
                    $processed++;
                }
            } catch (ValidationException $e) {
                $skipped++;
                $msg = collect($e->errors())->flatten()->first();
                if (is_string($msg) && count($reasons) < 3) {
                    $reasons[] = $msg;
                }
            }
        }

        if ($processed === 0 && $skipped > 0) {
            return [
                'tone' => 'error',
                'message' => $reasons[0] ?? 'No selected warehouses could be processed.',
                'processed_count' => 0,
                'skipped_count' => $skipped,
            ];
        }

        $verb = match ($action) {
            WarehouseBulkAction::Activate => 'activated',
            WarehouseBulkAction::Deactivate => 'deactivated',
            WarehouseBulkAction::Delete => 'deleted',
        };

        $message = "{$processed} warehouse(s) {$verb} successfully.";
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (".($reasons[0] ?? 'constraints apply').').';
        }

        return [
            'tone' => $skipped > 0 ? 'warning' : 'success',
            'message' => $message,
            'processed_count' => $processed,
            'skipped_count' => $skipped,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createStorageLocation(Warehouse $warehouse, array $data, User $actor): WarehouseStorageLocation
    {
        return DB::transaction(function () use ($warehouse, $data, $actor): WarehouseStorageLocation {
            $code = strtoupper(trim((string) $data['location_code']));
            $name = trim((string) $data['location_name']);
            $normalizedName = Warehouse::normalizeName($name);

            if (WarehouseStorageLocation::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('location_code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'location_code' => 'A storage location with this code already exists in this warehouse.',
                ]);
            }

            if (WarehouseStorageLocation::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('normalized_name', $normalizedName)
                ->exists()) {
                throw ValidationException::withMessages([
                    'location_name' => 'A storage location with this name already exists in this warehouse.',
                ]);
            }

            $location = new WarehouseStorageLocation([
                'warehouse_id' => $warehouse->id,
                'location_code' => $code,
                'location_name' => $name,
                'location_type' => trim((string) ($data['location_type'] ?? 'zone')),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $location->forceFill([
                'normalized_name' => $normalizedName,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $location->save();

            $this->logActivity(
                $warehouse,
                'storage_location_created',
                "Added storage location \"{$location->location_name}\" ({$location->location_code}).",
                null,
                [
                    'location_code' => $location->location_code,
                    'location_name' => $location->location_name,
                    'location_type' => $location->location_type,
                    'status' => $location->status,
                ],
                $actor,
            );

            return $location->loadCount('racks');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStorageLocation(
        Warehouse $warehouse,
        WarehouseStorageLocation $location,
        array $data,
        User $actor,
    ): WarehouseStorageLocation {
        if ($location->warehouse_id !== $warehouse->id) {
            throw ValidationException::withMessages([
                'location' => 'The storage location does not belong to the specified warehouse.',
            ]);
        }

        return DB::transaction(function () use ($warehouse, $location, $data, $actor): WarehouseStorageLocation {
            $code = strtoupper(trim((string) ($data['location_code'] ?? $location->location_code)));
            $name = trim((string) ($data['location_name'] ?? $location->location_name));
            $normalizedName = Warehouse::normalizeName($name);

            if (WarehouseStorageLocation::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('location_code', $code)
                ->where('id', '!=', $location->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'location_code' => 'A storage location with this code already exists in this warehouse.',
                ]);
            }

            if (WarehouseStorageLocation::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('normalized_name', $normalizedName)
                ->where('id', '!=', $location->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'location_name' => 'A storage location with this name already exists in this warehouse.',
                ]);
            }

            $oldStatus = $location->status;
            $location->fill([
                'location_code' => $code,
                'location_name' => $name,
                'location_type' => trim((string) ($data['location_type'] ?? $location->location_type)),
                'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $location->description,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $location->display_order,
                'status' => (string) ($data['status'] ?? $location->status),
            ]);
            $location->forceFill([
                'normalized_name' => $normalizedName,
                'updated_by' => $actor->id,
            ]);
            $location->save();

            $this->logActivity(
                $warehouse,
                'storage_location_updated',
                "Updated storage location \"{$location->location_name}\" ({$location->location_code}).",
                ['status' => $oldStatus],
                ['status' => $location->status, 'location_name' => $location->location_name],
                $actor,
            );

            return $location->loadCount('racks');
        });
    }

    public function deleteStorageLocation(Warehouse $warehouse, WarehouseStorageLocation $location, User $actor): void
    {
        if ($location->warehouse_id !== $warehouse->id) {
            throw ValidationException::withMessages([
                'location' => 'The storage location does not belong to the specified warehouse.',
            ]);
        }

        DB::transaction(function () use ($warehouse, $location, $actor): void {
            if ($location->racks()->exists()) {
                throw ValidationException::withMessages([
                    'location' => 'Cannot delete storage location because racks are assigned to it.',
                ]);
            }

            $code = $location->location_code;
            $name = $location->location_name;
            $location->delete();

            $this->logActivity(
                $warehouse,
                'storage_location_deleted',
                "Deleted storage location \"{$name}\" ({$code}).",
                ['location_code' => $code, 'location_name' => $name],
                null,
                $actor,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRack(Warehouse $warehouse, array $data, User $actor): WarehouseRack
    {
        return DB::transaction(function () use ($warehouse, $data, $actor): WarehouseRack {
            $code = strtoupper(trim((string) $data['rack_code']));
            $name = trim((string) $data['rack_name']);
            $normalizedName = Warehouse::normalizeName($name);
            $storageLocationId = isset($data['storage_location_id']) && $data['storage_location_id'] !== ''
                ? (int) $data['storage_location_id']
                : null;

            $this->assertValidRackLocation($warehouse, $storageLocationId);

            if (WarehouseRack::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('rack_code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'rack_code' => 'A rack with this code already exists in this warehouse.',
                ]);
            }

            if (WarehouseRack::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('normalized_name', $normalizedName)
                ->exists()) {
                throw ValidationException::withMessages([
                    'rack_name' => 'A rack with this name already exists in this warehouse.',
                ]);
            }

            $rack = new WarehouseRack([
                'warehouse_id' => $warehouse->id,
                'storage_location_id' => $storageLocationId,
                'rack_code' => $code,
                'rack_name' => $name,
                'rack_type' => trim((string) ($data['rack_type'] ?? 'rack')),
                'aisle' => $this->nullableTrim($data['aisle'] ?? null),
                'shelf_count' => max(1, (int) ($data['shelf_count'] ?? 1)),
                'bin_count' => max(1, (int) ($data['bin_count'] ?? 1)),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $rack->forceFill([
                'normalized_name' => $normalizedName,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $rack->save();

            $this->logActivity(
                $warehouse,
                'rack_created',
                "Added rack \"{$rack->rack_name}\" ({$rack->rack_code}).",
                null,
                [
                    'rack_code' => $rack->rack_code,
                    'rack_name' => $rack->rack_name,
                    'storage_location_id' => $rack->storage_location_id,
                    'status' => $rack->status,
                ],
                $actor,
            );

            return $rack->load('storageLocation');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRack(
        Warehouse $warehouse,
        WarehouseRack $rack,
        array $data,
        User $actor,
    ): WarehouseRack {
        if ($rack->warehouse_id !== $warehouse->id) {
            throw ValidationException::withMessages([
                'rack' => 'The rack does not belong to the specified warehouse.',
            ]);
        }

        return DB::transaction(function () use ($warehouse, $rack, $data, $actor): WarehouseRack {
            $code = strtoupper(trim((string) ($data['rack_code'] ?? $rack->rack_code)));
            $name = trim((string) ($data['rack_name'] ?? $rack->rack_name));
            $normalizedName = Warehouse::normalizeName($name);
            $storageLocationId = array_key_exists('storage_location_id', $data)
                ? ($data['storage_location_id'] !== null && $data['storage_location_id'] !== '' ? (int) $data['storage_location_id'] : null)
                : $rack->storage_location_id;

            $this->assertValidRackLocation($warehouse, $storageLocationId);

            if (WarehouseRack::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('rack_code', $code)
                ->where('id', '!=', $rack->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'rack_code' => 'A rack with this code already exists in this warehouse.',
                ]);
            }

            if (WarehouseRack::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('normalized_name', $normalizedName)
                ->where('id', '!=', $rack->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'rack_name' => 'A rack with this name already exists in this warehouse.',
                ]);
            }

            $rack->fill([
                'storage_location_id' => $storageLocationId,
                'rack_code' => $code,
                'rack_name' => $name,
                'rack_type' => trim((string) ($data['rack_type'] ?? $rack->rack_type)),
                'aisle' => array_key_exists('aisle', $data) ? $this->nullableTrim($data['aisle']) : $rack->aisle,
                'shelf_count' => array_key_exists('shelf_count', $data) ? max(1, (int) $data['shelf_count']) : $rack->shelf_count,
                'bin_count' => array_key_exists('bin_count', $data) ? max(1, (int) $data['bin_count']) : $rack->bin_count,
                'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $rack->description,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $rack->display_order,
                'status' => (string) ($data['status'] ?? $rack->status),
            ]);
            $rack->forceFill([
                'normalized_name' => $normalizedName,
                'updated_by' => $actor->id,
            ]);
            $rack->save();

            $this->logActivity(
                $warehouse,
                'rack_updated',
                "Updated rack \"{$rack->rack_name}\" ({$rack->rack_code}).",
                null,
                [
                    'rack_code' => $rack->rack_code,
                    'rack_name' => $rack->rack_name,
                    'storage_location_id' => $rack->storage_location_id,
                    'status' => $rack->status,
                ],
                $actor,
            );

            return $rack->load('storageLocation');
        });
    }

    public function deleteRack(Warehouse $warehouse, WarehouseRack $rack, User $actor): void
    {
        if ($rack->warehouse_id !== $warehouse->id) {
            throw ValidationException::withMessages([
                'rack' => 'The rack does not belong to the specified warehouse.',
            ]);
        }

        DB::transaction(function () use ($warehouse, $rack, $actor): void {
            $code = $rack->rack_code;
            $name = $rack->rack_name;
            $rack->delete();

            $this->logActivity(
                $warehouse,
                'rack_deleted',
                "Deleted rack \"{$name}\" ({$code}).",
                ['rack_code' => $code, 'rack_name' => $name],
                null,
                $actor,
            );
        });
    }

    /**
     * @return array{total: int, active: int, inactive: int, stored_items: int}
     */
    public function getSummaryCounts(): array
    {
        $counts = Warehouse::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count")
            ->first();

        return [
            'total' => (int) ($counts?->total ?? 0),
            'active' => (int) ($counts?->active_count ?? 0),
            'inactive' => (int) ($counts?->inactive_count ?? 0),
            'stored_items' => $this->countTotalStoredItems(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getStockOverview(Warehouse $warehouse): array
    {
        if ($this->hasTableCached('stock_ledgers')) {
            return DB::table('stock_ledgers')
                ->where('warehouse_id', $warehouse->id)
                ->limit(100)
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all();
        }

        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getStockMovements(Warehouse $warehouse): array
    {
        if ($this->hasTableCached('stock_movements')) {
            return DB::table('stock_movements')
                ->where('warehouse_id', $warehouse->id)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all();
        }

        return [];
    }

    public function countLinkedRecords(Warehouse $warehouse): int
    {
        $count = 0;

        foreach (self::DEPENDENT_TABLES as $table) {
            if ($this->hasTableCached($table) && Schema::hasColumn($table, 'warehouse_id')) {
                $count += DB::table($table)->where('warehouse_id', $warehouse->id)->count();
            }
        }

        return $count;
    }

    private function countTotalStoredItems(): int
    {
        if ($this->hasTableCached('stock_ledgers') && Schema::hasColumn('stock_ledgers', 'quantity')) {
            return (int) DB::table('stock_ledgers')
                ->where('quantity', '>', 0)
                ->count();
        }

        if ($this->hasTableCached('inventory_items') && Schema::hasColumn('inventory_items', 'quantity')) {
            return (int) DB::table('inventory_items')
                ->where('quantity', '>', 0)
                ->count();
        }

        return 0;
    }

    private function assertValidRackLocation(Warehouse $warehouse, ?int $storageLocationId): void
    {
        if ($storageLocationId === null) {
            return;
        }

        $location = WarehouseStorageLocation::query()->find($storageLocationId);
        if ($location === null || $location->warehouse_id !== $warehouse->id) {
            throw ValidationException::withMessages([
                'storage_location_id' => 'Selected storage location does not belong to this warehouse.',
            ]);
        }

        if ($location->status !== 'active') {
            throw ValidationException::withMessages([
                'storage_location_id' => 'Selected storage location is inactive.',
            ]);
        }
    }

    private function clearExistingDefault(?int $excludeId, User $actor): void
    {
        $existingDefaults = Warehouse::query()
            ->where('is_default', true)
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->lockForUpdate()
            ->get();

        foreach ($existingDefaults as $existing) {
            $existing->is_default = false;
            $existing->forceFill(['updated_by' => $actor->id]);
            $existing->save();

            $this->logActivity(
                $existing,
                'updated',
                'Default warehouse flag cleared because another warehouse was marked as default.',
                ['is_default' => true],
                ['is_default' => false],
                $actor,
            );
        }
    }

    private function assertUniqueName(string $normalizedName, ?int $ignoreId): void
    {
        $exists = Warehouse::query()
            ->where('normalized_name', $normalizedName)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'warehouse_name' => 'A warehouse with this name already exists.',
            ]);
        }
    }

    private function assertValidAndUniqueCode(string $code): void
    {
        if (strlen($code) > 30 || preg_match('/^[A-Z0-9][A-Z0-9_-]*$/', $code) !== 1) {
            throw ValidationException::withMessages([
                'warehouse_code' => 'Warehouse code must start with a letter or number and contain only uppercase letters, numbers, hyphens, or underscores.',
            ]);
        }

        if (preg_match('/^WH-(\d+)$/', $code, $matches) === 1) {
            if (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000) {
                throw ValidationException::withMessages([
                    'warehouse_code' => 'The WH- numeric suffix must be less than 90000000.',
                ]);
            }
        }

        if (Warehouse::query()->where('warehouse_code', $code)->exists()) {
            throw ValidationException::withMessages([
                'warehouse_code' => 'This warehouse code is already in use.',
            ]);
        }
    }

    private function logActivity(
        Warehouse $warehouse,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
        User $actor,
    ): void {
        WarehouseActivityLog::query()->create([
            'warehouse_id' => $warehouse->id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'performed_by' => $actor->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotWarehouse(Warehouse $warehouse): array
    {
        return [
            'warehouse_code' => $warehouse->warehouse_code,
            'warehouse_name' => $warehouse->warehouse_name,
            'warehouse_type' => $warehouse->warehouse_type?->value ?? $warehouse->getRawOriginal('warehouse_type'),
            'status' => $warehouse->status,
            'is_default' => (bool) $warehouse->is_default,
            'allow_negative_stock' => (bool) $warehouse->allow_negative_stock,
            'allow_stock_receipt' => (bool) $warehouse->allow_stock_receipt,
            'allow_stock_issue' => (bool) $warehouse->allow_stock_issue,
            'allow_stock_transfer' => (bool) $warehouse->allow_stock_transfer,
            'allow_production_issue' => (bool) $warehouse->allow_production_issue,
            'allow_finished_goods_storage' => (bool) $warehouse->allow_finished_goods_storage,
            'track_storage_locations' => (bool) $warehouse->track_storage_locations,
            'track_rack_shelf_bin' => (bool) $warehouse->track_rack_shelf_bin,
            'city' => $warehouse->city,
            'state' => $warehouse->state,
            'country' => $warehouse->country,
            'contact_person' => $warehouse->contact_person,
            'display_order' => (int) $warehouse->display_order,
        ];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<string>
     */
    private function diffKeys(array $old, array $new): array
    {
        $changed = [];
        foreach ($new as $key => $val) {
            if (($old[$key] ?? null) !== $val) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $code = $e->errorInfo[1] ?? null;

        return $code === 1062 || str_contains(strtolower($e->getMessage()), 'unique');
    }

    private function hasTableCached(string $table): bool
    {
        $conn = DB::connection();
        if (self::$requestSchemaCache === null) {
            self::$requestSchemaCache = new \WeakMap;
        }
        $cache = self::$requestSchemaCache[$conn] ?? [];
        if (! array_key_exists($table, $cache)) {
            $cache[$table] = Schema::hasTable($table);
            self::$requestSchemaCache[$conn] = $cache;
        }

        return $cache[$table];
    }
}
