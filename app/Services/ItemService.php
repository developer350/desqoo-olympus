<?php

namespace App\Services;

use App\Enums\ItemBulkAction;
use App\Models\Item;
use App\Models\ItemActivityLog;
use App\Models\ItemAttachment;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ItemService
{
    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference items.id.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'stock_balances',
        'stock_ledgers',
        'stock_movements',
        'stock_transactions',
        'batch_numbers',
        'serial_numbers',
        'production_orders',
        'purchase_order_items',
        'goods_receipt_notes',
        'material_issues',
        'stock_transfers',
        'stock_adjustments',
        'dispatch_items',
    ];

    /**
     * @var array<string, string>
     */
    private const TYPE_PREFIX_MAP = [
        'raw_material' => 'RM',
        'component' => 'CMP',
        'consumable' => 'CON',
        'semi_finished' => 'SFG',
        'finished_good' => 'FG',
        'spare_part' => 'SP',
        'packing_material' => 'PM',
        'scrap' => 'SCM',
    ];

    /**
     * @var array<string, string>
     */
    private const NAME_PREFIX_MAP = [
        'raw material' => 'RM',
        'raw materials' => 'RM',
        'component' => 'CMP',
        'components' => 'CMP',
        'consumable' => 'CON',
        'consumables' => 'CON',
        'semi-finished goods' => 'SFG',
        'semi finished goods' => 'SFG',
        'finished goods' => 'FG',
        'finished good' => 'FG',
        'spare parts' => 'SP',
        'spare part' => 'SP',
        'packing material' => 'PM',
        'packing materials' => 'PM',
        'scrap material' => 'SCM',
        'scrap materials' => 'SCM',
    ];

    /** @var \WeakMap<object, array<string, bool>>|null */
    private static ?\WeakMap $requestSchemaCache = null;

    public function resolvePrefixForItemType(?ItemType $itemType): string
    {
        if ($itemType === null) {
            return 'ITM';
        }

        $systemKey = strtolower(trim((string) ($itemType->system_key ?? '')));
        if ($systemKey !== '' && isset(self::TYPE_PREFIX_MAP[$systemKey])) {
            return self::TYPE_PREFIX_MAP[$systemKey];
        }

        $normalized = ItemType::normalizeName((string) $itemType->item_type_name);
        if (isset(self::NAME_PREFIX_MAP[$normalized])) {
            return self::NAME_PREFIX_MAP[$normalized];
        }

        return 'ITM';
    }

    public function previewNextCode(?ItemType $itemType = null): string
    {
        $prefix = $this->resolvePrefixForItemType($itemType);
        $sequenceKey = 'item_'.$prefix;

        $sequence = DB::table('code_sequences')
            ->where('key', $sequenceKey)
            ->first();

        $maxExisting = $this->findMaxExistingCodeNumber($prefix);
        $current = $sequence !== null ? (int) $sequence->last_number : 0;

        return sprintf('%s-%04d', $prefix, max($current, $maxExisting) + 1);
    }

    public function generateNextCode(?ItemType $itemType = null, bool $scanExisting = true): string
    {
        $prefix = $this->resolvePrefixForItemType($itemType);
        $sequenceKey = 'item_'.$prefix;

        return DB::transaction(function () use ($prefix, $sequenceKey, $scanExisting): string {
            DB::table('code_sequences')->insertOrIgnore([
                'key' => $sequenceKey,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('code_sequences')
                ->where('key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            $maxExisting = $scanExisting ? $this->findMaxExistingCodeNumber($prefix) : 0;
            $current = $sequence !== null ? (int) $sequence->last_number : 0;
            $next = max($current, $maxExisting) + 1;

            if ($next > self::MAX_SEQUENCE_NUMBER) {
                throw new \RuntimeException('Item code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', $sequenceKey)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('%s-%04d', $prefix, $next);
        });
    }

    public function reconcileCodeSequences(): void
    {
        $prefixes = array_unique(array_merge(array_values(self::TYPE_PREFIX_MAP), ['ITM']));

        DB::transaction(function () use ($prefixes): void {
            foreach ($prefixes as $prefix) {
                $sequenceKey = 'item_'.$prefix;

                DB::table('code_sequences')->insertOrIgnore([
                    'key' => $sequenceKey,
                    'last_number' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $sequence = DB::table('code_sequences')
                    ->where('key', $sequenceKey)
                    ->lockForUpdate()
                    ->first();

                $maxExisting = $this->findMaxExistingCodeNumber($prefix);
                $current = $sequence !== null ? (int) $sequence->last_number : 0;

                if ($maxExisting > $current) {
                    DB::table('code_sequences')
                        ->where('key', $sequenceKey)
                        ->update([
                            'last_number' => $maxExisting,
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }

    private function findMaxExistingCodeNumber(string $prefix): int
    {
        $codes = Item::query()
            ->where('item_code', 'like', $prefix.'-%')
            ->pluck('item_code');

        $max = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/';
        foreach ($codes as $code) {
            if (is_string($code) && preg_match($pattern, $code, $matches) === 1) {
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
        ?UploadedFile $imageFile = null,
        string $source = 'manual',
    ): Item {
        $uploadedImagePath = null;
        if ($imageFile !== null) {
            $uploadedImagePath = $this->storeImageFile($imageFile);
        }

        try {
            $item = DB::transaction(function () use ($data, $actor, $uploadedImagePath, $source): Item {
                [$category, $itemType] = $this->validateReferences($data, null);
                $normalizedData = $this->normalizeAndValidateBusinessRules($data, $itemType, null);

                $explicitCode = isset($data['item_code']) && trim((string) $data['item_code']) !== ''
                    ? strtoupper(trim((string) $data['item_code']))
                    : null;

                $code = $explicitCode ?? $this->generateNextCode($itemType);

                if ($explicitCode !== null && Item::query()->where('item_code', $explicitCode)->exists()) {
                    throw ValidationException::withMessages([
                        'item_code' => "Item code \"{$explicitCode}\" already exists.",
                    ]);
                }

                $this->assertUniqueName($normalizedData['item_name'], null);

                $item = new Item($normalizedData);
                $item->item_code = $code;
                $item->item_category_id = $category->id;
                $item->item_type_id = $itemType->id;
                $item->item_image = $uploadedImagePath;
                $item->created_by = $actor->id;
                $item->updated_by = $actor->id;
                $item->save();

                $this->logActivity(
                    $item,
                    $source === 'import' ? 'imported' : 'created',
                    $source === 'import'
                        ? "Item \"{$item->item_name}\" ({$item->item_code}) imported."
                        : "Item \"{$item->item_name}\" ({$item->item_code}) created.",
                    [
                        'source' => $source,
                        'item_code' => $item->item_code,
                        'item_type' => $itemType->item_type_name,
                        'category' => $category->category_name,
                        'status' => $item->status,
                    ],
                    $actor,
                );

                return $item;
            });

            if ($explicitCode ?? false) {
                $this->reconcileCodeSequences();
            }

            return $item->fresh([
                'category',
                'itemType',
                'stockUom',
                'purchaseUom',
                'productionUom',
                'salesUom',
                'defaultStockStatus',
                'defaultWarehouse',
                'defaultStorageLocation',
                'defaultRack',
                'creator',
                'updater',
            ]) ?? $item;
        } catch (\Throwable $e) {
            if ($uploadedImagePath !== null) {
                Storage::disk('public')->delete($uploadedImagePath);
            }

            if ($e instanceof QueryException) {
                $this->rethrowUniqueViolation($e);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Item $item,
        array $data,
        User $actor,
        ?UploadedFile $imageFile = null,
        bool $removeImage = false,
    ): Item {
        $oldImagePath = $item->item_image;
        $newImagePath = $oldImagePath;
        $uploadedPath = null;

        if ($imageFile !== null) {
            $uploadedPath = $this->storeImageFile($imageFile);
            $newImagePath = $uploadedPath;
        } elseif ($removeImage) {
            $newImagePath = null;
        }

        try {
            $updated = DB::transaction(function () use ($item, $data, $actor, $newImagePath): Item {
                $locked = Item::query()->lockForUpdate()->findOrFail($item->id);

                [$category, $itemType] = $this->validateReferences($data, $locked);
                $normalizedData = $this->normalizeAndValidateBusinessRules($data, $itemType, $locked);

                $this->assertUniqueName($normalizedData['item_name'], $locked);

                // Item code is immutable after creation
                unset($normalizedData['item_code']);

                $oldStatus = $locked->status;
                $oldConfigSnapshot = $this->configurationSnapshot($locked);

                $locked->fill($normalizedData);
                $locked->item_category_id = $category->id;
                $locked->item_type_id = $itemType->id;
                $locked->item_image = $newImagePath;
                $locked->updated_by = $actor->id;

                $dirty = $locked->getDirty();
                $locked->save();

                $newConfigSnapshot = $this->configurationSnapshot($locked);
                $configChanged = $oldConfigSnapshot !== $newConfigSnapshot;

                if ($oldStatus !== $locked->status) {
                    $action = $locked->status === 'active' ? 'activated' : 'deactivated';
                    $this->logActivity(
                        $locked,
                        $action,
                        "Item \"{$locked->item_name}\" ({$locked->item_code}) {$action}.",
                        ['from' => $oldStatus, 'to' => $locked->status],
                        $actor,
                    );
                }

                if ($configChanged) {
                    $this->logActivity(
                        $locked,
                        'configuration_changed',
                        "Item configuration updated for \"{$locked->item_name}\" ({$locked->item_code}).",
                        [
                            'changed_fields' => array_keys($dirty),
                        ],
                        $actor,
                    );
                } elseif ($dirty !== []) {
                    $this->logActivity(
                        $locked,
                        'updated',
                        "Item \"{$locked->item_name}\" ({$locked->item_code}) updated.",
                        [
                            'changed_fields' => array_keys($dirty),
                        ],
                        $actor,
                    );
                }

                return $locked;
            });

            if ($oldImagePath !== null && $oldImagePath !== $newImagePath) {
                Storage::disk('public')->delete($oldImagePath);
            }

            return $updated->fresh([
                'category',
                'itemType',
                'stockUom',
                'purchaseUom',
                'productionUom',
                'salesUom',
                'defaultStockStatus',
                'defaultWarehouse',
                'defaultStorageLocation',
                'defaultRack',
                'creator',
                'updater',
            ]) ?? $updated;
        } catch (\Throwable $e) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }

            if ($e instanceof QueryException) {
                $this->rethrowUniqueViolation($e);
            }

            throw $e;
        }
    }

    public function toggleStatus(Item $item, string $status, User $actor): Item
    {
        return DB::transaction(function () use ($item, $status, $actor): Item {
            $locked = Item::query()->lockForUpdate()->findOrFail($item->id);
            $oldStatus = $locked->status;

            if ($oldStatus === $status) {
                return $locked;
            }

            $locked->status = $status;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $status === 'active' ? 'activated' : 'deactivated';
            $this->logActivity(
                $locked,
                $action,
                "Item \"{$locked->item_name}\" ({$locked->item_code}) {$action}.",
                ['from' => $oldStatus, 'to' => $status],
                $actor,
            );

            return $locked;
        });
    }

    public function delete(Item $item, User $actor): void
    {
        $blocker = $this->deletionBlocker($item);
        if ($blocker !== null) {
            throw ValidationException::withMessages([
                'item' => $blocker,
            ]);
        }

        $imagePath = $item->item_image;
        $attachmentPaths = $item->attachments()->pluck('file_path')->all();

        DB::transaction(function () use ($item): void {
            $locked = Item::query()->lockForUpdate()->findOrFail($item->id);
            $blocker = $this->deletionBlocker($locked);
            if ($blocker !== null) {
                throw ValidationException::withMessages([
                    'item' => $blocker,
                ]);
            }

            $locked->delete();
        });

        if ($imagePath !== null) {
            Storage::disk('public')->delete($imagePath);
        }

        foreach ($attachmentPaths as $path) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array{
     *   action: string,
     *   processed: int,
     *   skipped: int,
     *   results: list<array{id: int, status: string, reason?: string}>
     * }
     */
    public function bulkAction(ItemBulkAction $action, array $ids, User $actor): array
    {
        $items = Item::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $processed = 0;
        $skipped = 0;
        $results = [];

        foreach ($ids as $id) {
            $item = $items->get($id);
            if ($item === null) {
                $skipped++;
                $results[] = ['id' => $id, 'status' => 'skipped', 'reason' => 'Item not found.'];

                continue;
            }

            try {
                if ($action === ItemBulkAction::Activate) {
                    $this->toggleStatus($item, 'active', $actor);
                    $processed++;
                    $results[] = ['id' => $id, 'status' => 'processed'];
                } elseif ($action === ItemBulkAction::Deactivate) {
                    $this->toggleStatus($item, 'inactive', $actor);
                    $processed++;
                    $results[] = ['id' => $id, 'status' => 'processed'];
                } elseif ($action === ItemBulkAction::Delete) {
                    $this->delete($item, $actor);
                    $processed++;
                    $results[] = ['id' => $id, 'status' => 'processed'];
                }
            } catch (ValidationException $e) {
                $skipped++;
                $firstError = collect($e->errors())->flatten()->first();
                $results[] = [
                    'id' => $id,
                    'status' => 'skipped',
                    'reason' => is_string($firstError) ? $firstError : 'Action blocked.',
                ];
            }
        }

        return [
            'action' => $action->value,
            'processed' => $processed,
            'skipped' => $skipped,
            'results' => $results,
        ];
    }

    /**
     * @param  array{document_type?: string, title?: string|null, remarks?: string|null}  $meta
     */
    public function addAttachment(Item $item, UploadedFile $file, array $meta, User $actor): ItemAttachment
    {
        $storedPath = $file->store('items/'.$item->id.'/attachments', 'local');
        if ($storedPath === false) {
            throw new \RuntimeException('Failed to store attachment file.');
        }

        try {
            return DB::transaction(function () use ($item, $file, $meta, $storedPath, $actor): ItemAttachment {
                $attachment = $item->attachments()->create([
                    'document_type' => (string) ($meta['document_type'] ?? 'supporting_document'),
                    'title' => isset($meta['title']) && trim((string) $meta['title']) !== '' ? trim((string) $meta['title']) : null,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize() ?: 0,
                    'remarks' => isset($meta['remarks']) && trim((string) $meta['remarks']) !== '' ? trim((string) $meta['remarks']) : null,
                    'uploaded_by' => $actor->id,
                ]);

                $this->logActivity(
                    $item,
                    'document_uploaded',
                    "Document \"{$attachment->file_name}\" uploaded.",
                    [
                        'attachment_id' => $attachment->id,
                        'document_type' => $attachment->document_type,
                        'file_name' => $attachment->file_name,
                    ],
                    $actor,
                );

                return $attachment->load('uploader');
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);
            throw $e;
        }
    }

    public function removeAttachment(Item $item, ItemAttachment $attachment, User $actor): void
    {
        if ($attachment->item_id !== $item->id) {
            throw ValidationException::withMessages([
                'attachment' => 'Attachment does not belong to this item.',
            ]);
        }

        $filePath = $attachment->file_path;
        $fileName = $attachment->file_name;
        $attachmentId = $attachment->id;

        DB::transaction(function () use ($item, $attachment, $fileName, $attachmentId, $actor): void {
            $attachment->delete();

            $this->logActivity(
                $item,
                'document_removed',
                "Document \"{$fileName}\" removed.",
                [
                    'attachment_id' => $attachmentId,
                    'file_name' => $fileName,
                ],
                $actor,
            );
        });

        Storage::disk('local')->delete($filePath);
    }

    public function deletionBlocker(Item $item): ?string
    {
        foreach (self::DEPENDENT_TABLES as $table) {
            if ($this->tableExists($table) && Schema::hasColumn($table, 'item_id')) {
                $exists = DB::table($table)->where('item_id', $item->id)->exists();
                if ($exists) {
                    return 'Cannot delete this item because it is linked to stock balances or inventory/production transactions. Deactivate it instead.';
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *   total: int,
     *   active: int,
     *   raw_materials: int,
     *   components: int,
     *   finished_goods: int,
     *   batch_tracked: int
     * }
     */
    public function getSummaryCounts(): array
    {
        return [
            'total' => Item::query()->count(),
            'active' => Item::query()->where('status', 'active')->count(),
            'raw_materials' => Item::query()
                ->whereHas('itemType', fn ($q) => $q->where('system_key', 'raw_material')
                    ->orWhere('normalized_name', 'raw material'))
                ->count(),
            'components' => Item::query()
                ->whereHas('itemType', fn ($q) => $q->where('system_key', 'component')
                    ->orWhere('normalized_name', 'component'))
                ->count(),
            'finished_goods' => Item::query()
                ->whereHas('itemType', fn ($q) => $q->where('system_key', 'finished_good')
                    ->orWhere('normalized_name', 'finished goods'))
                ->count(),
            'batch_tracked' => Item::query()->where('track_batch_lot', true)->count(),
        ];
    }

    /**
     * Real stock overview backed only by actual inventory tables if they exist.
     *
     * @return array{
     *   integrated: bool,
     *   total_stock: string,
     *   available_stock: string,
     *   reserved_stock: string,
     *   quality_hold_stock: string,
     *   rejected_stock: string,
     *   damaged_stock: string,
     *   warehouses: list<array<string, mixed>>,
     *   locations: list<array<string, mixed>>
     * }
     */
    public function getStockOverview(Item $item): array
    {
        if (! $this->tableExists('stock_balances') || ! Schema::hasColumn('stock_balances', 'item_id')) {
            return [
                'integrated' => false,
                'total_stock' => '0',
                'available_stock' => '0',
                'reserved_stock' => '0',
                'quality_hold_stock' => '0',
                'rejected_stock' => '0',
                'damaged_stock' => '0',
                'warehouses' => [],
                'locations' => [],
            ];
        }

        // Future integration point when stock_balances table exists
        return [
            'integrated' => true,
            'total_stock' => '0',
            'available_stock' => '0',
            'reserved_stock' => '0',
            'quality_hold_stock' => '0',
            'rejected_stock' => '0',
            'damaged_stock' => '0',
            'warehouses' => [],
            'locations' => [],
        ];
    }

    /**
     * @param  Collection<int, Item>  $items
     */
    public function attachCurrentStock(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        if (! $this->tableExists('stock_balances') || ! Schema::hasColumn('stock_balances', 'item_id')) {
            foreach ($items as $item) {
                $item->setAttribute('current_stock', null);
            }

            return;
        }

        $totals = DB::table('stock_balances')
            ->selectRaw('item_id, SUM(quantity) as total_qty')
            ->whereIn('item_id', $items->pluck('id')->all())
            ->groupBy('item_id')
            ->pluck('total_qty', 'item_id');

        foreach ($items as $item) {
            $item->setAttribute('current_stock', $totals[$item->id] ?? '0');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ItemCategory, 1: ItemType}
     */
    private function validateReferences(array $data, ?Item $existing): array
    {
        $categoryId = (int) ($data['item_category_id'] ?? 0);
        $category = ItemCategory::query()->find($categoryId);
        if ($category === null) {
            throw ValidationException::withMessages([
                'item_category_id' => 'Selected item category does not exist.',
            ]);
        }

        $changingCategory = $existing === null || $existing->item_category_id !== $category->id;
        if ($changingCategory && ! $category->isActive()) {
            throw ValidationException::withMessages([
                'item_category_id' => 'Inactive item category cannot be selected.',
            ]);
        }

        $itemTypeId = (int) ($data['item_type_id'] ?? 0);
        $itemType = ItemType::query()->find($itemTypeId);
        if ($itemType === null) {
            throw ValidationException::withMessages([
                'item_type_id' => 'Selected item type does not exist.',
            ]);
        }

        $changingType = $existing === null || $existing->item_type_id !== $itemType->id;
        if ($changingType && ! $itemType->isActive()) {
            throw ValidationException::withMessages([
                'item_type_id' => 'Inactive item type cannot be selected.',
            ]);
        }

        // Validate UOM references
        foreach (['stock_uom_id', 'purchase_uom_id', 'production_uom_id', 'sales_uom_id'] as $uomField) {
            $uomId = isset($data[$uomField]) && $data[$uomField] !== '' ? (int) $data[$uomField] : null;
            if ($uomId === null) {
                continue;
            }

            $uom = Unit::query()->find($uomId);
            if ($uom === null) {
                throw ValidationException::withMessages([
                    $uomField => 'Selected UOM does not exist.',
                ]);
            }

            $changingUom = $existing === null || $existing->getAttribute($uomField) !== $uom->id;
            if ($changingUom && ! $uom->isActive()) {
                throw ValidationException::withMessages([
                    $uomField => 'Inactive UOM cannot be selected.',
                ]);
            }
        }

        // Validate Default Stock Status
        $stockStatusId = isset($data['default_stock_status_id']) && $data['default_stock_status_id'] !== ''
            ? (int) $data['default_stock_status_id']
            : null;
        if ($stockStatusId !== null) {
            $stockStatus = StockStatus::query()->find($stockStatusId);
            if ($stockStatus === null) {
                throw ValidationException::withMessages([
                    'default_stock_status_id' => 'Selected stock status does not exist.',
                ]);
            }

            $changingStatus = $existing === null || $existing->default_stock_status_id !== $stockStatus->id;
            if ($changingStatus && ! $stockStatus->isActive()) {
                throw ValidationException::withMessages([
                    'default_stock_status_id' => 'Inactive stock status cannot be selected.',
                ]);
            }
        }

        // Validate Warehouse -> Storage Location -> Rack hierarchy
        $warehouseId = isset($data['default_warehouse_id']) && $data['default_warehouse_id'] !== ''
            ? (int) $data['default_warehouse_id']
            : null;
        $locationId = isset($data['default_storage_location_id']) && $data['default_storage_location_id'] !== ''
            ? (int) $data['default_storage_location_id']
            : null;
        $rackId = isset($data['default_rack_id']) && $data['default_rack_id'] !== ''
            ? (int) $data['default_rack_id']
            : null;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()->find($warehouseId);
            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'default_warehouse_id' => 'Selected warehouse does not exist.',
                ]);
            }
            $changingWh = $existing === null || $existing->default_warehouse_id !== $warehouse->id;
            if ($changingWh && ! $warehouse->isActive()) {
                throw ValidationException::withMessages([
                    'default_warehouse_id' => 'Inactive warehouse cannot be selected.',
                ]);
            }
        }

        if ($locationId !== null) {
            if ($warehouseId === null) {
                throw ValidationException::withMessages([
                    'default_storage_location_id' => 'Select a default warehouse before selecting a storage location.',
                ]);
            }

            $location = StorageLocation::query()->find($locationId);
            if ($location === null) {
                throw ValidationException::withMessages([
                    'default_storage_location_id' => 'Selected storage location does not exist.',
                ]);
            }
            $changingLoc = $existing === null || $existing->default_storage_location_id !== $location->id;
            if ($changingLoc && $location->status !== 'active') {
                throw ValidationException::withMessages([
                    'default_storage_location_id' => 'Inactive storage location cannot be selected.',
                ]);
            }
            if ($location->warehouse_id !== $warehouseId) {
                throw ValidationException::withMessages([
                    'default_storage_location_id' => 'Selected storage location does not belong to the selected warehouse.',
                ]);
            }
        }

        if ($rackId !== null) {
            if ($warehouseId === null) {
                throw ValidationException::withMessages([
                    'default_rack_id' => 'Select a default warehouse before selecting a rack.',
                ]);
            }

            $rack = WarehouseRack::query()->find($rackId);
            if ($rack === null) {
                throw ValidationException::withMessages([
                    'default_rack_id' => 'Selected rack does not exist.',
                ]);
            }
            $changingRack = $existing === null || $existing->default_rack_id !== $rack->id;
            if ($changingRack && $rack->status !== 'active') {
                throw ValidationException::withMessages([
                    'default_rack_id' => 'Inactive rack cannot be selected.',
                ]);
            }
            if ($rack->warehouse_id !== $warehouseId) {
                throw ValidationException::withMessages([
                    'default_rack_id' => 'Selected rack does not belong to the selected warehouse.',
                ]);
            }
            if ($locationId !== null && $rack->master_storage_location_id !== $locationId) {
                throw ValidationException::withMessages([
                    'default_rack_id' => 'Selected rack does not belong to the selected storage location.',
                ]);
            }
        }

        return [$category, $itemType];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAndValidateBusinessRules(array $data, ItemType $itemType, ?Item $existing): array
    {
        $maintainStock = (bool) ($data['maintain_stock'] ?? $itemType->maintain_stock);
        $allowPurchase = (bool) ($data['allow_purchase'] ?? $itemType->allow_purchase);
        $allowStockIssue = (bool) ($data['allow_stock_issue'] ?? $itemType->allow_stock_issue);
        $allowStockTransfer = (bool) ($data['allow_stock_transfer'] ?? $itemType->allow_stock_transfer);
        $allowStockAdjustment = (bool) ($data['allow_stock_adjustment'] ?? $itemType->allow_stock_adjustment);
        $allowNegativeStock = (bool) ($data['allow_negative_stock'] ?? $itemType->allow_negative_stock);
        $trackBatchLot = (bool) ($data['track_batch_lot'] ?? $itemType->track_batch_lot);
        $trackSerialNumber = (bool) ($data['track_serial_number'] ?? $itemType->track_serial_number);

        $canBeProduced = (bool) ($data['can_be_produced'] ?? $itemType->can_be_produced);
        $canBeUsedInProduction = (bool) ($data['can_be_used_in_production'] ?? $itemType->can_be_used_in_production);
        $productionIssueAllowed = (bool) ($data['production_issue_allowed'] ?? ($itemType->can_be_used_in_production && $itemType->allow_stock_issue));

        // Enforce Item Type mandatory restrictions
        $errors = [];

        if ($maintainStock && ! $itemType->maintain_stock) {
            $errors['maintain_stock'] = "Item type \"{$itemType->item_type_name}\" does not allow maintaining stock.";
        }
        if ($allowPurchase && ! $itemType->allow_purchase) {
            $errors['allow_purchase'] = "Item type \"{$itemType->item_type_name}\" does not allow purchasing.";
        }
        if ($allowStockIssue && ! $itemType->allow_stock_issue) {
            $errors['allow_stock_issue'] = "Item type \"{$itemType->item_type_name}\" does not allow stock issue.";
        }
        if ($allowStockTransfer && ! $itemType->allow_stock_transfer) {
            $errors['allow_stock_transfer'] = "Item type \"{$itemType->item_type_name}\" does not allow stock transfer.";
        }
        if ($allowStockAdjustment && ! $itemType->allow_stock_adjustment) {
            $errors['allow_stock_adjustment'] = "Item type \"{$itemType->item_type_name}\" does not allow stock adjustment.";
        }
        if ($allowNegativeStock && ! $itemType->allow_negative_stock) {
            $errors['allow_negative_stock'] = "Item type \"{$itemType->item_type_name}\" does not allow negative stock.";
        }
        if ($trackBatchLot && ! $itemType->track_batch_lot) {
            $errors['track_batch_lot'] = "Item type \"{$itemType->item_type_name}\" does not allow batch/lot tracking.";
        }
        if ($trackSerialNumber && ! $itemType->track_serial_number) {
            $errors['track_serial_number'] = "Item type \"{$itemType->item_type_name}\" does not allow serial number tracking.";
        }
        if ($canBeProduced && ! $itemType->can_be_produced) {
            $errors['can_be_produced'] = "Item type \"{$itemType->item_type_name}\" cannot be produced.";
        }
        if ($canBeUsedInProduction && ! $itemType->can_be_used_in_production) {
            $errors['can_be_used_in_production'] = "Item type \"{$itemType->item_type_name}\" cannot be used in production.";
        }
        if ($productionIssueAllowed && (! $itemType->can_be_used_in_production || ! $itemType->allow_stock_issue)) {
            $errors['production_issue_allowed'] = "Item type \"{$itemType->item_type_name}\" does not allow production issue.";
        }

        // Stock maintenance & tracking consistency
        $stockUomId = isset($data['stock_uom_id']) && $data['stock_uom_id'] !== '' ? (int) $data['stock_uom_id'] : null;
        if ($maintainStock && $stockUomId === null) {
            $errors['stock_uom_id'] = 'Stock UOM is required when Maintain Stock is enabled.';
        }

        if (! $maintainStock) {
            if ($trackBatchLot || $trackSerialNumber) {
                $errors['track_batch_lot'] = 'Batch and serial tracking require Maintain Stock to be enabled.';
            }
            if ($allowNegativeStock) {
                $errors['allow_negative_stock'] = 'Allow Negative Stock requires Maintain Stock to be enabled.';
            }
        }

        // Numeric & stock level checks
        $minStock = $this->nullableDecimal($data['minimum_stock_level'] ?? null);
        $maxStock = $this->nullableDecimal($data['maximum_stock_level'] ?? null);
        $reorderLevel = $this->nullableDecimal($data['reorder_level'] ?? null);
        $reorderQty = $this->nullableDecimal($data['reorder_quantity'] ?? null);
        $safetyStock = $this->nullableDecimal($data['safety_stock'] ?? null);
        $minPurchaseQty = $this->nullableDecimal($data['minimum_purchase_quantity'] ?? null);
        $minOrderQty = $this->nullableDecimal($data['minimum_order_quantity'] ?? null);
        $leadTimeDays = isset($data['lead_time_days']) && $data['lead_time_days'] !== '' ? (int) $data['lead_time_days'] : null;

        if ($maxStock !== null && $reorderLevel !== null && bccomp($reorderLevel, $maxStock, 4) > 0) {
            $errors['reorder_level'] = 'Reorder Level cannot exceed Maximum Stock Level.';
        }

        if ($maxStock !== null && $minStock !== null && bccomp($minStock, $maxStock, 4) > 0) {
            $errors['minimum_stock_level'] = 'Minimum Stock Level cannot exceed Maximum Stock Level.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $allowDecimal = (bool) ($data['allow_decimal_quantity'] ?? false);
        $decimalPrecision = $allowDecimal ? (int) ($data['decimal_precision'] ?? 2) : 0;
        $decimalPrecision = max(0, min(6, $decimalPrecision));

        return [
            'item_name' => trim((string) $data['item_name']),
            'short_name' => isset($data['short_name']) && trim((string) $data['short_name']) !== '' ? trim((string) $data['short_name']) : null,
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
            'internal_reference' => isset($data['internal_reference']) && trim((string) $data['internal_reference']) !== '' ? trim((string) $data['internal_reference']) : null,
            'hsn_code' => isset($data['hsn_code']) && trim((string) $data['hsn_code']) !== '' ? strtoupper(trim((string) $data['hsn_code'])) : null,
            'display_order' => isset($data['display_order']) && $data['display_order'] !== '' ? (int) $data['display_order'] : 0,
            'remarks' => isset($data['remarks']) && trim((string) $data['remarks']) !== '' ? trim((string) $data['remarks']) : null,
            'status' => (string) ($data['status'] ?? 'active'),
            'stock_uom_id' => $stockUomId,
            'purchase_uom_id' => isset($data['purchase_uom_id']) && $data['purchase_uom_id'] !== '' ? (int) $data['purchase_uom_id'] : null,
            'production_uom_id' => isset($data['production_uom_id']) && $data['production_uom_id'] !== '' ? (int) $data['production_uom_id'] : null,
            'sales_uom_id' => isset($data['sales_uom_id']) && $data['sales_uom_id'] !== '' ? (int) $data['sales_uom_id'] : null,
            'allow_decimal_quantity' => $allowDecimal,
            'decimal_precision' => $decimalPrecision,
            'maintain_stock' => $maintainStock,
            'allow_purchase' => $allowPurchase,
            'allow_stock_issue' => $allowStockIssue,
            'allow_stock_transfer' => $allowStockTransfer,
            'allow_stock_adjustment' => $allowStockAdjustment,
            'allow_negative_stock' => $allowNegativeStock,
            'track_batch_lot' => $trackBatchLot,
            'track_serial_number' => $trackSerialNumber,
            'default_stock_status_id' => isset($data['default_stock_status_id']) && $data['default_stock_status_id'] !== '' ? (int) $data['default_stock_status_id'] : null,
            'minimum_purchase_quantity' => $minPurchaseQty,
            'minimum_order_quantity' => $minOrderQty,
            'lead_time_days' => $leadTimeDays,
            'preferred_supplier_id' => null,
            'purchase_description' => isset($data['purchase_description']) && trim((string) $data['purchase_description']) !== '' ? trim((string) $data['purchase_description']) : null,
            'can_be_produced' => $canBeProduced,
            'can_be_used_in_production' => $canBeUsedInProduction,
            'production_issue_allowed' => $productionIssueAllowed,
            'production_description' => isset($data['production_description']) && trim((string) $data['production_description']) !== '' ? trim((string) $data['production_description']) : null,
            'minimum_stock_level' => $minStock,
            'maximum_stock_level' => $maxStock,
            'reorder_level' => $reorderLevel,
            'reorder_quantity' => $reorderQty,
            'safety_stock' => $safetyStock,
            'default_warehouse_id' => isset($data['default_warehouse_id']) && $data['default_warehouse_id'] !== '' ? (int) $data['default_warehouse_id'] : null,
            'default_storage_location_id' => isset($data['default_storage_location_id']) && $data['default_storage_location_id'] !== '' ? (int) $data['default_storage_location_id'] : null,
            'default_rack_id' => isset($data['default_rack_id']) && $data['default_rack_id'] !== '' ? (int) $data['default_rack_id'] : null,
        ];
    }

    private function nullableDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 4, '.', '');
    }

    private function assertUniqueName(string $name, ?Item $ignore): void
    {
        $normalized = Item::normalizeName($name);
        $query = Item::query()->where('normalized_name', $normalized);

        if ($ignore !== null) {
            $query->where('id', '!=', $ignore->id);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'item_name' => 'An item with this name already exists.',
            ]);
        }
    }

    private function storeImageFile(UploadedFile $file): string
    {
        $extension = $file->getClientOriginalExtension() ?: 'png';
        $filename = Str::uuid()->toString().'.'.strtolower($extension);
        $stored = $file->storeAs('items/images', $filename, 'public');

        if ($stored === false) {
            throw new \RuntimeException('Failed to store item image.');
        }

        return $stored;
    }

    /**
     * @return array<string, mixed>
     */
    private function configurationSnapshot(Item $item): array
    {
        return [
            'stock_uom_id' => $item->stock_uom_id,
            'purchase_uom_id' => $item->purchase_uom_id,
            'production_uom_id' => $item->production_uom_id,
            'sales_uom_id' => $item->sales_uom_id,
            'allow_decimal_quantity' => $item->allow_decimal_quantity,
            'decimal_precision' => $item->decimal_precision,
            'maintain_stock' => $item->maintain_stock,
            'allow_purchase' => $item->allow_purchase,
            'allow_stock_issue' => $item->allow_stock_issue,
            'allow_stock_transfer' => $item->allow_stock_transfer,
            'allow_stock_adjustment' => $item->allow_stock_adjustment,
            'allow_negative_stock' => $item->allow_negative_stock,
            'track_batch_lot' => $item->track_batch_lot,
            'track_serial_number' => $item->track_serial_number,
            'default_stock_status_id' => $item->default_stock_status_id,
            'can_be_produced' => $item->can_be_produced,
            'can_be_used_in_production' => $item->can_be_used_in_production,
            'production_issue_allowed' => $item->production_issue_allowed,
            'default_warehouse_id' => $item->default_warehouse_id,
            'default_storage_location_id' => $item->default_storage_location_id,
            'default_rack_id' => $item->default_rack_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logActivity(
        Item $item,
        string $action,
        string $description,
        array $metadata = [],
        ?User $actor = null,
    ): void {
        ItemActivityLog::query()->create([
            'item_id' => $item->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'performed_by' => $actor?->id,
            'created_at' => now(),
        ]);
    }

    private function rethrowUniqueViolation(QueryException $e): never
    {
        $message = $e->getMessage();

        if (str_contains($message, 'uq_items_code') || str_contains($message, 'items.item_code')) {
            throw ValidationException::withMessages([
                'item_code' => 'Item code already exists.',
            ]);
        }

        if (str_contains($message, 'uq_items_normalized_name') || str_contains($message, 'items.normalized_name')) {
            throw ValidationException::withMessages([
                'item_name' => 'An item with this name already exists.',
            ]);
        }

        throw $e;
    }

    private function tableExists(string $table): bool
    {
        $request = request();
        if (self::$requestSchemaCache === null) {
            self::$requestSchemaCache = new \WeakMap;
        }

        $cache = self::$requestSchemaCache[$request] ?? [];
        if (! array_key_exists($table, $cache)) {
            $cache[$table] = Schema::hasTable($table);
            self::$requestSchemaCache[$request] = $cache;
        }

        return $cache[$table];
    }
}
