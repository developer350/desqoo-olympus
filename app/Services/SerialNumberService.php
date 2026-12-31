<?php

namespace App\Services;

use App\Enums\SerialLifecycleStatus;
use App\Enums\SerialNumberBulkAction;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\SerialNumberActivityLog;
use App\Models\SerialNumberAttachment;
use App\Models\SerialNumberStatusHistory;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SerialNumberService
{
    private const SEQUENCE_KEY = 'serial_numbers';

    private const MAX_SEQUENCE_NUMBER = 999999999;

    public function previewNextCode(): string
    {
        $sequence = DB::table('code_sequences')
            ->where('key', self::SEQUENCE_KEY)
            ->first();

        $maxExisting = $this->findMaxExistingCodeNumber();
        $current = $sequence !== null ? (int) $sequence->last_number : 0;

        return sprintf('SN-%04d', max($current, $maxExisting) + 1);
    }

    public function generateNextCode(): string
    {
        return DB::transaction(function (): string {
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
            $next = max($current, $maxExisting) + 1;

            if ($next > self::MAX_SEQUENCE_NUMBER) {
                throw new \RuntimeException('Serial number sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('SN-%04d', $next);
        });
    }

    private function findMaxExistingCodeNumber(): int
    {
        $codes = SerialNumber::query()
            ->where('serial_code', 'like', 'SN-%')
            ->pluck('serial_code');

        $max = 0;
        foreach ($codes as $code) {
            if (preg_match('/^SN-(\d+)$/i', (string) $code, $matches) === 1) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $max;
    }

    /**
     * @return array{
     *   total: int,
     *   available: int,
     *   reserved: int,
     *   in_production: int,
     *   dispatched: int,
     *   damaged: int
     * }
     */
    public function getSummaryCounts(): array
    {
        $row = SerialNumber::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN lifecycle_status = ? THEN 1 ELSE 0 END) as available', [SerialLifecycleStatus::Available->value])
            ->selectRaw('SUM(CASE WHEN lifecycle_status = ? THEN 1 ELSE 0 END) as reserved', [SerialLifecycleStatus::Reserved->value])
            ->selectRaw('SUM(CASE WHEN lifecycle_status = ? THEN 1 ELSE 0 END) as in_production', [SerialLifecycleStatus::InProduction->value])
            ->selectRaw('SUM(CASE WHEN lifecycle_status = ? THEN 1 ELSE 0 END) as dispatched', [SerialLifecycleStatus::Dispatched->value])
            ->selectRaw('SUM(CASE WHEN lifecycle_status = ? THEN 1 ELSE 0 END) as damaged', [SerialLifecycleStatus::Damaged->value])
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'available' => (int) ($row?->available ?? 0),
            'reserved' => (int) ($row?->reserved ?? 0),
            'in_production' => (int) ($row?->in_production ?? 0),
            'dispatched' => (int) ($row?->dispatched ?? 0),
            'damaged' => (int) ($row?->damaged ?? 0),
        ];
    }

    /**
     * @return array{available: bool, normalized: string}
     */
    public function checkSerialAvailability(string $serialNumber, ?int $ignoreId = null): array
    {
        $normalized = SerialNumber::normalizeSerial($serialNumber);
        if ($normalized === '') {
            return ['available' => false, 'normalized' => ''];
        }

        $exists = SerialNumber::query()
            ->where('normalized_serial_number', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return [
            'available' => ! $exists,
            'normalized' => $normalized,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SerialNumber
    {
        $this->validateUniqueIdentifiers($data, null);
        $this->validateItemForSerial($data, null);
        $this->validateLocationAndStockStatus($data, null);

        $initialLifecycle = isset($data['lifecycle_status']) && $data['lifecycle_status'] !== ''
            ? SerialLifecycleStatus::from((string) $data['lifecycle_status'])
            : SerialLifecycleStatus::Created;

        if (! in_array($initialLifecycle, SerialLifecycleStatus::allowedInitialStates(), true)) {
            throw ValidationException::withMessages([
                'lifecycle_status' => 'Initial lifecycle status must be Created, Awaiting Receipt, or Under Inspection.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $initialLifecycle): SerialNumber {
            $serial = new SerialNumber();
            $serial->serial_code = $this->generateNextCode();
            $serial->fill([
                'serial_number' => trim((string) $data['serial_number']),
                'item_id' => (int) $data['item_id'],
                'internal_reference' => $this->nullIfBlank($data['internal_reference'] ?? null),
                'description' => $this->nullIfBlank($data['description'] ?? null),
                'remarks' => $this->nullIfBlank($data['remarks'] ?? null),
                'lifecycle_status' => $initialLifecycle->value,
                'warehouse_id' => $this->intOrNull($data['warehouse_id'] ?? null),
                'storage_location_id' => $this->intOrNull($data['storage_location_id'] ?? null),
                'rack_id' => $this->intOrNull($data['rack_id'] ?? null),
                'stock_status_id' => $this->intOrNull($data['stock_status_id'] ?? null),
            ]);
            $serial->created_by = $actor->id;
            $serial->updated_by = $actor->id;
            $serial->save();

            SerialNumberStatusHistory::query()->create([
                'serial_number_id' => $serial->id,
                'from_lifecycle_status' => null,
                'to_lifecycle_status' => $serial->lifecycle_status->value,
                'from_warehouse_id' => null,
                'to_warehouse_id' => $serial->warehouse_id,
                'from_storage_location_id' => null,
                'to_storage_location_id' => $serial->storage_location_id,
                'from_rack_id' => null,
                'to_rack_id' => $serial->rack_id,
                'from_stock_status_id' => null,
                'to_stock_status_id' => $serial->stock_status_id,
                'reason' => 'Initial serial number registration',
                'remarks' => $serial->remarks,
                'reference_type' => 'master_create',
                'reference_id' => $serial->id,
                'changed_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->logActivity(
                $serial,
                'created',
                "Serial number \"{$serial->serial_number}\" created with lifecycle status {$serial->lifecycle_status->label()}.",
                null,
                $this->snapshot($serial),
                $actor,
            );

            return $serial->fresh([
                'item.category',
                'item.itemType',
                'item.stockUom',
                'warehouse',
                'storageLocation',
                'rack',
                'stockStatus',
                'creator',
                'updater',
            ]) ?? $serial;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SerialNumber $serialNumber, array $data, User $actor): SerialNumber
    {
        $this->validateUniqueIdentifiers($data, $serialNumber);
        $this->validateItemForSerial($data, $serialNumber);
        $this->validateLocationAndStockStatus($data, $serialNumber);

        return DB::transaction(function () use ($serialNumber, $data, $actor): SerialNumber {
            $oldValues = $this->snapshot($serialNumber);
            $oldWarehouseId = $serialNumber->warehouse_id;
            $oldLocationId = $serialNumber->storage_location_id;
            $oldRackId = $serialNumber->rack_id;
            $oldStockStatusId = $serialNumber->stock_status_id;

            $serialNumber->fill([
                'serial_number' => trim((string) $data['serial_number']),
                'item_id' => (int) $data['item_id'],
                'internal_reference' => $this->nullIfBlank($data['internal_reference'] ?? null),
                'description' => $this->nullIfBlank($data['description'] ?? null),
                'remarks' => $this->nullIfBlank($data['remarks'] ?? null),
                'warehouse_id' => $this->intOrNull($data['warehouse_id'] ?? null),
                'storage_location_id' => $this->intOrNull($data['storage_location_id'] ?? null),
                'rack_id' => $this->intOrNull($data['rack_id'] ?? null),
                'stock_status_id' => $this->intOrNull($data['stock_status_id'] ?? null),
            ]);
            $serialNumber->updated_by = $actor->id;
            $serialNumber->save();

            $locationChanged = $oldWarehouseId !== $serialNumber->warehouse_id
                || $oldLocationId !== $serialNumber->storage_location_id
                || $oldRackId !== $serialNumber->rack_id
                || $oldStockStatusId !== $serialNumber->stock_status_id;

            if ($locationChanged) {
                SerialNumberStatusHistory::query()->create([
                    'serial_number_id' => $serialNumber->id,
                    'from_lifecycle_status' => $serialNumber->lifecycle_status->value,
                    'to_lifecycle_status' => $serialNumber->lifecycle_status->value,
                    'from_warehouse_id' => $oldWarehouseId,
                    'to_warehouse_id' => $serialNumber->warehouse_id,
                    'from_storage_location_id' => $oldLocationId,
                    'to_storage_location_id' => $serialNumber->storage_location_id,
                    'from_rack_id' => $oldRackId,
                    'to_rack_id' => $serialNumber->rack_id,
                    'from_stock_status_id' => $oldStockStatusId,
                    'to_stock_status_id' => $serialNumber->stock_status_id,
                    'reason' => 'Location / stock status updated',
                    'remarks' => $serialNumber->remarks,
                    'reference_type' => 'location_update',
                    'reference_id' => $serialNumber->id,
                    'changed_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            $newValues = $this->snapshot($serialNumber);
            $diffOld = [];
            $diffNew = [];
            foreach ($newValues as $key => $val) {
                if (($oldValues[$key] ?? null) !== $val) {
                    $diffOld[$key] = $oldValues[$key] ?? null;
                    $diffNew[$key] = $val;
                }
            }

            $this->logActivity(
                $serialNumber,
                'updated',
                "Serial number \"{$serialNumber->serial_number}\" updated.",
                $diffOld !== [] ? $diffOld : null,
                $diffNew !== [] ? $diffNew : null,
                $actor,
            );

            return $serialNumber->fresh([
                'item.category',
                'item.itemType',
                'item.stockUom',
                'warehouse',
                'storageLocation',
                'rack',
                'stockStatus',
                'creator',
                'updater',
            ]) ?? $serialNumber;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function transitionLifecycle(SerialNumber $serialNumber, array $data, User $actor): SerialNumber
    {
        $current = $serialNumber->lifecycle_status;
        $target = SerialLifecycleStatus::from((string) $data['lifecycle_status']);

        if ($current === $target) {
            throw ValidationException::withMessages([
                'lifecycle_status' => "Serial number is already in {$current->label()} status.",
            ]);
        }

        if (! $current->canManuallyTransitionTo($target)) {
            $reason = $current->isTransactionControlled()
                ? "Status \"{$current->label()}\" is transaction-controlled and cannot be manually changed in Serial Number Master."
                : "Cannot transition from \"{$current->label()}\" to \"{$target->label()}\" manually.";

            throw ValidationException::withMessages([
                'lifecycle_status' => $reason,
            ]);
        }

        $locationPayload = [
            'warehouse_id' => array_key_exists('warehouse_id', $data) ? $data['warehouse_id'] : $serialNumber->warehouse_id,
            'storage_location_id' => array_key_exists('storage_location_id', $data) ? $data['storage_location_id'] : $serialNumber->storage_location_id,
            'rack_id' => array_key_exists('rack_id', $data) ? $data['rack_id'] : $serialNumber->rack_id,
            'stock_status_id' => array_key_exists('stock_status_id', $data) ? $data['stock_status_id'] : $serialNumber->stock_status_id,
        ];

        $this->validateLocationAndStockStatus($locationPayload, $serialNumber);

        return DB::transaction(function () use ($serialNumber, $current, $target, $locationPayload, $data, $actor): SerialNumber {
            $oldValues = $this->snapshot($serialNumber);
            $oldWarehouseId = $serialNumber->warehouse_id;
            $oldLocationId = $serialNumber->storage_location_id;
            $oldRackId = $serialNumber->rack_id;
            $oldStockStatusId = $serialNumber->stock_status_id;

            $serialNumber->lifecycle_status = $target;
            $serialNumber->warehouse_id = $this->intOrNull($locationPayload['warehouse_id']);
            $serialNumber->storage_location_id = $this->intOrNull($locationPayload['storage_location_id']);
            $serialNumber->rack_id = $this->intOrNull($locationPayload['rack_id']);
            $serialNumber->stock_status_id = $this->intOrNull($locationPayload['stock_status_id']);
            $serialNumber->updated_by = $actor->id;
            $serialNumber->save();

            SerialNumberStatusHistory::query()->create([
                'serial_number_id' => $serialNumber->id,
                'from_lifecycle_status' => $current->value,
                'to_lifecycle_status' => $target->value,
                'from_warehouse_id' => $oldWarehouseId,
                'to_warehouse_id' => $serialNumber->warehouse_id,
                'from_storage_location_id' => $oldLocationId,
                'to_storage_location_id' => $serialNumber->storage_location_id,
                'from_rack_id' => $oldRackId,
                'to_rack_id' => $serialNumber->rack_id,
                'from_stock_status_id' => $oldStockStatusId,
                'to_stock_status_id' => $serialNumber->stock_status_id,
                'reason' => $this->nullIfBlank($data['reason'] ?? null) ?? "Lifecycle transitioned to {$target->label()}",
                'remarks' => $this->nullIfBlank($data['remarks'] ?? null),
                'reference_type' => 'manual_transition',
                'reference_id' => $serialNumber->id,
                'changed_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->logActivity(
                $serialNumber,
                'lifecycle_transitioned',
                "Lifecycle status changed from {$current->label()} to {$target->label()}.",
                ['lifecycle_status' => $current->value, 'current_quantity' => $oldValues['current_quantity']],
                ['lifecycle_status' => $target->value, 'current_quantity' => $serialNumber->current_quantity],
                $actor,
            );

            return $serialNumber->fresh([
                'item.category',
                'item.itemType',
                'item.stockUom',
                'warehouse',
                'storageLocation',
                'rack',
                'stockStatus',
                'creator',
                'updater',
            ]) ?? $serialNumber;
        });
    }

    public function delete(SerialNumber $serialNumber, User $actor): void
    {
        if ($serialNumber->hasLinkedHistoryOrTransactions()) {
            throw ValidationException::withMessages([
                'serial_number' => 'Cannot delete a serial number that has lifecycle/location history or transaction references. Deactivate it instead.',
            ]);
        }

        DB::transaction(function () use ($serialNumber): void {
            foreach ($serialNumber->attachments()->get() as $attachment) {
                if ($attachment->file_path !== '') {
                    Storage::disk('local')->delete($attachment->file_path);
                }
            }

            $serialNumber->delete();
        });
    }

    /**
     * @param  array<int, int>  $ids
     * @return array{affected: int, skipped: int, message: string}
     */
    public function bulkAction(SerialNumberBulkAction $action, array $ids, User $actor): array
    {
        $records = SerialNumber::query()->whereIn('id', $ids)->get();
        $affected = 0;
        $skipped = 0;

        foreach ($records as $serial) {
            if ($action === SerialNumberBulkAction::Delete) {
                if ($serial->hasLinkedHistoryOrTransactions()) {
                    $skipped++;
                } else {
                    $this->delete($serial, $actor);
                    $affected++;
                }
            }
        }

        $verb = 'deleted';

        return [
            'affected' => $affected,
            'skipped' => $skipped,
            'message' => "{$affected} serial number(s) {$verb}".($skipped > 0 ? ", {$skipped} skipped." : '.'),
        ];
    }

    public function storeAttachment(SerialNumber $serialNumber, UploadedFile $file, User $actor): SerialNumberAttachment
    {
        $storedPath = $file->store('serial-numbers/attachments/'.$serialNumber->id, 'local');

        return DB::transaction(function () use ($serialNumber, $file, $storedPath, $actor): SerialNumberAttachment {
            $attachment = SerialNumberAttachment::query()->create([
                'serial_number_id' => $serialNumber->id,
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $storedPath,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => (int) ($file->getSize() ?? 0),
                'uploaded_by' => $actor->id,
            ]);

            $this->logActivity(
                $serialNumber,
                'attachment_uploaded',
                "Attachment \"{$attachment->file_name}\" uploaded.",
                null,
                ['attachment' => $attachment->file_name],
                $actor,
            );

            return $attachment->load('uploader');
        });
    }

    public function deleteAttachment(SerialNumber $serialNumber, SerialNumberAttachment $attachment, User $actor): void
    {
        DB::transaction(function () use ($serialNumber, $attachment, $actor): void {
            $name = $attachment->file_name;
            $path = $attachment->file_path;
            $attachment->delete();

            if ($path !== '') {
                Storage::disk('local')->delete($path);
            }

            $this->logActivity(
                $serialNumber,
                'attachment_deleted',
                "Attachment \"{$name}\" removed.",
                ['attachment' => $name],
                null,
                $actor,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateUniqueIdentifiers(array $data, ?SerialNumber $existing): void
    {
        $rawSerial = trim((string) ($data['serial_number'] ?? ''));
        $normalized = SerialNumber::normalizeSerial($rawSerial);

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'serial_number' => 'Serial number is required.',
            ]);
        }

        $serialExists = SerialNumber::query()
            ->where('normalized_serial_number', $normalized)
            ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();

        if ($serialExists) {
            throw ValidationException::withMessages([
                'serial_number' => 'This serial number already exists in the system.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateItemForSerial(array $data, ?SerialNumber $existing): Item
    {
        $itemId = (int) ($data['item_id'] ?? 0);
        $item = Item::query()->find($itemId);

        if ($item === null) {
            throw ValidationException::withMessages([
                'item_id' => 'Selected item does not exist.',
            ]);
        }

        if ($existing !== null && $existing->item_id !== $item->id && $existing->hasLinkedHistoryOrTransactions()) {
            throw ValidationException::withMessages([
                'item_id' => 'Cannot reassign a serial number to a different item once it has lifecycle history or transactions.',
            ]);
        }

        $changingItem = $existing === null || $existing->item_id !== $item->id;
        if ($changingItem && $item->status !== 'active') {
            throw ValidationException::withMessages([
                'item_id' => 'Inactive item cannot be selected for a serial number.',
            ]);
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateLocationAndStockStatus(array $data, ?SerialNumber $existing): void
    {
        $warehouseId = $this->intOrNull($data['warehouse_id'] ?? null);
        $locationId = $this->intOrNull($data['storage_location_id'] ?? null);
        $rackId = $this->intOrNull($data['rack_id'] ?? null);
        $stockStatusId = $this->intOrNull($data['stock_status_id'] ?? null);

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()->find($warehouseId);
            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Selected warehouse does not exist.',
                ]);
            }
            $changingWh = $existing === null || $existing->warehouse_id !== $warehouse->id;
            if ($changingWh && ! $warehouse->isActive()) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Inactive warehouse cannot be selected.',
                ]);
            }
        }

        if ($locationId !== null) {
            if ($warehouseId === null) {
                throw ValidationException::withMessages([
                    'storage_location_id' => 'Select a warehouse before selecting a storage location.',
                ]);
            }

            $location = StorageLocation::query()->find($locationId);
            if ($location === null) {
                throw ValidationException::withMessages([
                    'storage_location_id' => 'Selected storage location does not exist.',
                ]);
            }
            $changingLoc = $existing === null || $existing->storage_location_id !== $location->id;
            if ($changingLoc && $location->status !== 'active') {
                throw ValidationException::withMessages([
                    'storage_location_id' => 'Inactive storage location cannot be selected.',
                ]);
            }
            if ($location->warehouse_id !== $warehouseId) {
                throw ValidationException::withMessages([
                    'storage_location_id' => 'Selected storage location does not belong to the selected warehouse.',
                ]);
            }
        }

        if ($rackId !== null) {
            if ($warehouseId === null) {
                throw ValidationException::withMessages([
                    'rack_id' => 'Select a warehouse before selecting a rack.',
                ]);
            }

            $rack = WarehouseRack::query()->find($rackId);
            if ($rack === null) {
                throw ValidationException::withMessages([
                    'rack_id' => 'Selected rack does not exist.',
                ]);
            }
            $changingRack = $existing === null || $existing->rack_id !== $rack->id;
            if ($changingRack && $rack->status !== 'active') {
                throw ValidationException::withMessages([
                    'rack_id' => 'Inactive rack cannot be selected.',
                ]);
            }
            if ($rack->warehouse_id !== $warehouseId) {
                throw ValidationException::withMessages([
                    'rack_id' => 'Selected rack does not belong to the selected warehouse.',
                ]);
            }
            if ($locationId !== null && $rack->master_storage_location_id !== $locationId) {
                throw ValidationException::withMessages([
                    'rack_id' => 'Selected rack does not belong to the selected storage location.',
                ]);
            }
        }

        if ($stockStatusId !== null) {
            $stockStatus = StockStatus::query()->find($stockStatusId);
            if ($stockStatus === null) {
                throw ValidationException::withMessages([
                    'stock_status_id' => 'Selected stock status does not exist.',
                ]);
            }
            $changingSs = $existing === null || $existing->stock_status_id !== $stockStatus->id;
            if ($changingSs && $stockStatus->status !== 'active') {
                throw ValidationException::withMessages([
                    'stock_status_id' => 'Inactive stock status cannot be selected.',
                ]);
            }
        }
    }

    private function nullIfBlank(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(SerialNumber $serial): array
    {
        return [
            'serial_code' => $serial->serial_code,
            'serial_number' => $serial->serial_number,
            'item_id' => $serial->item_id,
            'internal_reference' => $serial->internal_reference,
            'lifecycle_status' => $serial->lifecycle_status->value,
            'warehouse_id' => $serial->warehouse_id,
            'storage_location_id' => $serial->storage_location_id,
            'rack_id' => $serial->rack_id,
            'stock_status_id' => $serial->stock_status_id,
            'current_quantity' => (string) $serial->current_quantity,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function logActivity(
        SerialNumber $serial,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
        User $actor,
    ): void {
        $req = request();

        SerialNumberActivityLog::query()->create([
            'serial_number_id' => $serial->id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'performed_by' => $actor->id,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() !== null ? mb_substr((string) $req->userAgent(), 0, 500) : null,
            'created_at' => now(),
        ]);
    }
}
