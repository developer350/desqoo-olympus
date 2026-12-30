<?php

namespace App\Services;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Services\Spreadsheet\NativeSpreadsheetReader;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ItemImportExportService
{
    private const HEADERS = [
        'Item Code',
        'Item Name',
        'Short Name',
        'Description',
        'Category Code',
        'Item Type Code',
        'Stock UOM Code',
        'Purchase UOM Code',
        'Production UOM Code',
        'Sales UOM Code',
        'Allow Decimal Quantity',
        'Decimal Precision',
        'Maintain Stock',
        'Allow Purchase',
        'Allow Stock Issue',
        'Allow Stock Transfer',
        'Allow Stock Adjustment',
        'Allow Negative Stock',
        'Track Batch / Lot',
        'Track Serial Number',
        'Default Stock Status Code',
        'Minimum Purchase Quantity',
        'Minimum Order Quantity',
        'Lead Time Days',
        'Can Be Produced',
        'Can Be Used in Production',
        'Production Issue Allowed',
        'Minimum Stock Level',
        'Maximum Stock Level',
        'Reorder Level',
        'Reorder Quantity',
        'Safety Stock',
        'Default Warehouse Code',
        'Default Storage Location Code',
        'Default Rack Code',
        'Internal Reference',
        'HSN Code',
        'Display Order',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/items';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'item_code',
        'item_name',
        'display_order',
        'status',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly ItemService $itemService,
    ) {}

    /**
     * @return array{
     *   search: string,
     *   item_category_id: string,
     *   item_type_id: string,
     *   stock_uom_id: string,
     *   status: string,
     *   track_batch_lot: string,
     *   track_serial_number: string,
     *   stock_availability: string,
     *   allow_purchase: string,
     *   production_allowed: string,
     *   sort: string,
     *   direction: string,
     *   per_page: int
     * }
     */
    public function extractFilters(Request $request, bool $withDefaults = false): array
    {
        $rawSort = $request->input('sort');
        $sort = is_string($rawSort) ? $rawSort : ($withDefaults ? 'display_order' : '');
        if (! in_array($sort, self::SORTABLE_COLUMNS, true)) {
            $sort = 'display_order';
        }

        $rawDirection = $request->input('direction');
        $direction = is_string($rawDirection) && strtolower($rawDirection) === 'desc' ? 'desc' : 'asc';

        $rawPerPage = $request->input('per_page');
        $perPage = is_scalar($rawPerPage) ? (int) $rawPerPage : 15;
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 15;
        }

        $trimStr = static function (mixed $val, int $max = 150): string {
            return is_string($val) ? mb_substr(trim($val), 0, $max) : (is_scalar($val) ? mb_substr(trim((string) $val), 0, $max) : '');
        };

        return [
            'search' => $trimStr($request->input('search'), 150),
            'item_category_id' => $trimStr($request->input('item_category_id'), 20),
            'item_type_id' => $trimStr($request->input('item_type_id'), 20),
            'stock_uom_id' => $trimStr($request->input('stock_uom_id'), 20),
            'status' => $trimStr($request->input('status'), 20),
            'track_batch_lot' => $trimStr($request->input('track_batch_lot'), 10),
            'track_serial_number' => $trimStr($request->input('track_serial_number'), 10),
            'stock_availability' => $trimStr($request->input('stock_availability'), 20),
            'allow_purchase' => $trimStr($request->input('allow_purchase'), 10),
            'production_allowed' => $trimStr($request->input('production_allowed'), 10),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<Item>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $rawSearch = $filters['search'] ?? '';
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 150) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $escapeClause = $query->getConnection()->getDriverName() === 'mysql'
                ? "ESCAPE '\\\\'"
                : "ESCAPE '\\'";
            $query->where(function (Builder $q) use ($like, $escapeClause): void {
                $q->whereRaw("item_code LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("item_name LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("short_name LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("internal_reference LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("hsn_code LIKE ? {$escapeClause}", [$like]);
            });
        }

        if (($filters['item_category_id'] ?? '') !== '' && ctype_digit((string) $filters['item_category_id'])) {
            $query->where('item_category_id', (int) $filters['item_category_id']);
        }

        if (($filters['item_type_id'] ?? '') !== '' && ctype_digit((string) $filters['item_type_id'])) {
            $query->where('item_type_id', (int) $filters['item_type_id']);
        }

        if (($filters['stock_uom_id'] ?? '') !== '' && ctype_digit((string) $filters['stock_uom_id'])) {
            $query->where('stock_uom_id', (int) $filters['stock_uom_id']);
        }

        if (in_array(($filters['status'] ?? ''), ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
        }

        $this->applyBooleanFilter($query, 'track_batch_lot', (string) ($filters['track_batch_lot'] ?? ''));
        $this->applyBooleanFilter($query, 'track_serial_number', (string) ($filters['track_serial_number'] ?? ''));
        $this->applyBooleanFilter($query, 'allow_purchase', (string) ($filters['allow_purchase'] ?? ''));

        $prodAllowed = (string) ($filters['production_allowed'] ?? '');
        if ($prodAllowed === 'yes' || $prodAllowed === '1' || $prodAllowed === 'true') {
            $query->where(function (Builder $q): void {
                $q->where('can_be_produced', true)
                    ->orWhere('can_be_used_in_production', true);
            });
        } elseif ($prodAllowed === 'no' || $prodAllowed === '0' || $prodAllowed === 'false') {
            $query->where('can_be_produced', false)
                ->where('can_be_used_in_production', false);
        }
    }

    /**
     * @param  Builder<Item>  $query
     */
    private function applyBooleanFilter(Builder $query, string $column, string $value): void
    {
        if ($value === 'yes' || $value === '1' || $value === 'true') {
            $query->where($column, true);
        } elseif ($value === 'no' || $value === '0' || $value === 'false') {
            $query->where($column, false);
        }
    }

    /**
     * @return array{path: string, filename: string}
     */
    public function createTemplateFile(string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $sampleCategory = ItemCategory::query()->where('status', 'active')->orderBy('id')->first();
        $sampleType = ItemType::query()->where('status', 'active')->orderBy('id')->first();
        $sampleUom = Unit::query()->where('status', 'active')->orderBy('id')->first();

        $sampleRows = [
            [
                '',
                'MDF Board 18mm Sample',
                'MDF-18',
                'Leave Item Code blank to auto-generate based on Item Type',
                $sampleCategory?->category_code ?? 'RAW-001',
                $sampleType?->item_type_code ?? 'ITP-001',
                $sampleUom?->unit_code ?? 'NOS',
                $sampleUom?->unit_code ?? 'NOS',
                $sampleUom?->unit_code ?? 'NOS',
                '',
                'No',
                0,
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'No',
                'Yes',
                'No',
                '',
                10,
                10,
                7,
                'No',
                'Yes',
                'Yes',
                20,
                500,
                50,
                100,
                15,
                '',
                '',
                '',
                'REF-MDF-18',
                '44111400',
                10,
                'Sample item row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "items-import-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, count: int}
     */
    public function export(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = Item::query()->with([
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
        ]);
        $this->applyFilters($query, $filters);

        $sort = in_array(($filters['sort'] ?? ''), self::SORTABLE_COLUMNS, true)
            ? (string) $filters['sort']
            : 'display_order';
        $direction = strtolower((string) ($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        $totalCount = (clone $query)->count();
        if ($totalCount > self::MAX_EXPORT_ROWS) {
            throw ValidationException::withMessages([
                'export' => sprintf(
                    'Export exceeds the maximum limit of %d rows (%d matched). Please narrow your filters.',
                    self::MAX_EXPORT_ROWS,
                    $totalCount,
                ),
            ]);
        }

        $items = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->get();

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $item->item_code,
                $item->item_name,
                $item->short_name ?? '',
                $item->description ?? '',
                $item->category?->category_code ?? '',
                $item->itemType?->item_type_code ?? '',
                $item->stockUom?->unit_code ?? '',
                $item->purchaseUom?->unit_code ?? '',
                $item->productionUom?->unit_code ?? '',
                $item->salesUom?->unit_code ?? '',
                $item->allow_decimal_quantity ? 'Yes' : 'No',
                $item->decimal_precision,
                $item->maintain_stock ? 'Yes' : 'No',
                $item->allow_purchase ? 'Yes' : 'No',
                $item->allow_stock_issue ? 'Yes' : 'No',
                $item->allow_stock_transfer ? 'Yes' : 'No',
                $item->allow_stock_adjustment ? 'Yes' : 'No',
                $item->allow_negative_stock ? 'Yes' : 'No',
                $item->track_batch_lot ? 'Yes' : 'No',
                $item->track_serial_number ? 'Yes' : 'No',
                $item->defaultStockStatus?->status_code ?? '',
                $item->minimum_purchase_quantity ?? '',
                $item->minimum_order_quantity ?? '',
                $item->lead_time_days ?? '',
                $item->can_be_produced ? 'Yes' : 'No',
                $item->can_be_used_in_production ? 'Yes' : 'No',
                $item->production_issue_allowed ? 'Yes' : 'No',
                $item->minimum_stock_level ?? '',
                $item->maximum_stock_level ?? '',
                $item->reorder_level ?? '',
                $item->reorder_quantity ?? '',
                $item->safety_stock ?? '',
                $item->defaultWarehouse?->warehouse_code ?? '',
                $item->defaultStorageLocation?->location_code ?? '',
                $item->defaultRack?->rack_code ?? '',
                $item->internal_reference ?? '',
                $item->hsn_code ?? '',
                $item->display_order,
                $item->remarks ?? '',
                $item->status,
            ];
        }

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Items');

        return [
            'path' => $path,
            'filename' => 'items-export-'.now()->format('Ymd-His').".{$ext}",
            'count' => count($rows),
        ];
    }

    /**
     * @return array{
     *   token: string,
     *   expires_at: string,
     *   total_rows: int,
     *   valid_count: int,
     *   invalid_count: int,
     *   preview_rows: list<array<string, mixed>>,
     *   invalid_rows: list<array<string, mixed>>,
     *   invalid_rows_truncated: bool
     * }
     */
    public function previewImport(UploadedFile $file, User $actor): array
    {
        $ext = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'csv');
        if ($ext === 'txt') {
            $ext = 'csv';
        }

        $allRows = $this->reader->readRows((string) $file->getRealPath(), $ext);
        if ($allRows === []) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file is empty.',
            ]);
        }

        $rawHeaders = $allRows[0];
        $rawRows = array_slice($allRows, 1);

        $headerMap = $this->mapHeaders($rawHeaders);
        $requiredColumns = ['item_name', 'category_code', 'item_type_code'];
        $missingColumns = array_values(array_diff($requiredColumns, array_values($headerMap)));
        if ($missingColumns !== []) {
            $missingLabels = array_map(
                static fn (string $col): string => match ($col) {
                    'item_name' => 'Item Name',
                    'category_code' => 'Category Code',
                    'item_type_code' => 'Item Type Code',
                    default => $col,
                },
                $missingColumns,
            );
            throw ValidationException::withMessages([
                'file' => 'Missing required columns: '.implode(', ', $missingLabels).'. Please use the downloadable import template.',
            ]);
        }

        if ($rawRows === []) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file contains no data rows.',
            ]);
        }

        $existingCodes = Item::query()
            ->pluck('item_code')
            ->map(static fn ($c): string => strtoupper(trim((string) $c)))
            ->flip()
            ->all();

        $existingNames = Item::query()
            ->pluck('normalized_name')
            ->flip()
            ->all();

        $categoriesByCode = ItemCategory::query()
            ->get()
            ->keyBy(static fn (ItemCategory $c): string => strtoupper(trim((string) $c->category_code)));

        $typesByCode = ItemType::query()
            ->get()
            ->keyBy(static fn (ItemType $t): string => strtoupper(trim((string) $t->item_type_code)));

        $uomsByCode = Unit::query()
            ->get()
            ->keyBy(static fn (Unit $u): string => strtoupper(trim((string) $u->unit_code)));

        $stockStatusesByCode = StockStatus::query()
            ->get()
            ->keyBy(static fn (StockStatus $s): string => strtoupper(trim((string) $s->status_code)));

        $warehousesByCode = Warehouse::query()
            ->get()
            ->keyBy(static fn (Warehouse $w): string => strtoupper(trim((string) $w->warehouse_code)));

        $locationsByCode = StorageLocation::query()
            ->get()
            ->keyBy(static fn (StorageLocation $l): string => strtoupper(trim((string) $l->location_code)));

        $racksByCode = WarehouseRack::query()
            ->get()
            ->keyBy(static fn (WarehouseRack $r): string => strtoupper(trim((string) $r->rack_code)));

        $seenCodes = [];
        $seenNames = [];

        $validRows = [];
        $invalidRows = [];
        $previewRows = [];

        foreach ($rawRows as $index => $rawRow) {
            $rowNumber = $index + 2;
            $row = $this->extractRowData($rawRow, $headerMap);
            $errors = [];

            // Item Code (optional; auto-generated when blank)
            $code = strtoupper(trim((string) ($row['item_code'] ?? '')));
            if ($code !== '') {
                if (mb_strlen($code) > 40) {
                    $errors[] = ['column' => 'Item Code', 'message' => 'Item Code must not exceed 40 characters.'];
                } elseif (preg_match('/^[A-Z0-9_-]+$/', $code) !== 1) {
                    $errors[] = ['column' => 'Item Code', 'message' => 'Item Code may only contain letters, numbers, hyphens, and underscores.'];
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = ['column' => 'Item Code', 'message' => "Item Code \"{$code}\" already exists."];
                } elseif (isset($seenCodes[$code])) {
                    $errors[] = ['column' => 'Item Code', 'message' => "Item Code \"{$code}\" is duplicated in this file."];
                } else {
                    $seenCodes[$code] = true;
                }
            }

            // Item Name
            $name = trim((string) ($row['item_name'] ?? ''));
            $normalizedName = Item::normalizeName($name);
            if ($name === '') {
                $errors[] = ['column' => 'Item Name', 'message' => 'Item Name is required.'];
            } elseif (mb_strlen($name) > 150) {
                $errors[] = ['column' => 'Item Name', 'message' => 'Item Name must not exceed 150 characters.'];
            } elseif (isset($existingNames[$normalizedName])) {
                $errors[] = ['column' => 'Item Name', 'message' => "Item Name \"{$name}\" already exists."];
            } elseif (isset($seenNames[$normalizedName])) {
                $errors[] = ['column' => 'Item Name', 'message' => "Item Name \"{$name}\" is duplicated in this file."];
            } else {
                $seenNames[$normalizedName] = true;
            }

            // Category Code
            $categoryCode = strtoupper(trim((string) ($row['category_code'] ?? '')));
            /** @var ItemCategory|null $category */
            $category = $categoryCode !== '' ? $categoriesByCode->get($categoryCode) : null;
            if ($categoryCode === '') {
                $errors[] = ['column' => 'Category Code', 'message' => 'Category Code is required.'];
            } elseif ($category === null) {
                $errors[] = ['column' => 'Category Code', 'message' => "Category Code \"{$categoryCode}\" was not found."];
            } elseif (! $category->isActive()) {
                $errors[] = ['column' => 'Category Code', 'message' => "Category \"{$categoryCode}\" is inactive."];
            }

            // Item Type Code
            $itemTypeCode = strtoupper(trim((string) ($row['item_type_code'] ?? '')));
            /** @var ItemType|null $itemType */
            $itemType = $itemTypeCode !== '' ? $typesByCode->get($itemTypeCode) : null;
            if ($itemTypeCode === '') {
                $errors[] = ['column' => 'Item Type Code', 'message' => 'Item Type Code is required.'];
            } elseif ($itemType === null) {
                $errors[] = ['column' => 'Item Type Code', 'message' => "Item Type Code \"{$itemTypeCode}\" was not found."];
            } elseif (! $itemType->isActive()) {
                $errors[] = ['column' => 'Item Type Code', 'message' => "Item Type \"{$itemTypeCode}\" is inactive."];
            }

            // UOM references
            $stockUom = $this->resolveUom($row['stock_uom_code'] ?? null, 'Stock UOM Code', $uomsByCode, $errors);
            $purchaseUom = $this->resolveUom($row['purchase_uom_code'] ?? null, 'Purchase UOM Code', $uomsByCode, $errors);
            $productionUom = $this->resolveUom($row['production_uom_code'] ?? null, 'Production UOM Code', $uomsByCode, $errors);
            $salesUom = $this->resolveUom($row['sales_uom_code'] ?? null, 'Sales UOM Code', $uomsByCode, $errors);

            // Stock Status
            $stockStatusCode = strtoupper(trim((string) ($row['default_stock_status_code'] ?? '')));
            /** @var StockStatus|null $stockStatus */
            $stockStatus = null;
            if ($stockStatusCode !== '') {
                $stockStatus = $stockStatusesByCode->get($stockStatusCode);
                if ($stockStatus === null) {
                    $errors[] = ['column' => 'Default Stock Status Code', 'message' => "Stock Status \"{$stockStatusCode}\" was not found."];
                } elseif (! $stockStatus->isActive()) {
                    $errors[] = ['column' => 'Default Stock Status Code', 'message' => "Stock Status \"{$stockStatusCode}\" is inactive."];
                }
            }

            // Warehouse / Location / Rack
            $whCode = strtoupper(trim((string) ($row['default_warehouse_code'] ?? '')));
            /** @var Warehouse|null $warehouse */
            $warehouse = null;
            if ($whCode !== '') {
                $warehouse = $warehousesByCode->get($whCode);
                if ($warehouse === null) {
                    $errors[] = ['column' => 'Default Warehouse Code', 'message' => "Warehouse \"{$whCode}\" was not found."];
                } elseif (! $warehouse->isActive()) {
                    $errors[] = ['column' => 'Default Warehouse Code', 'message' => "Warehouse \"{$whCode}\" is inactive."];
                }
            }

            $locCode = strtoupper(trim((string) ($row['default_storage_location_code'] ?? '')));
            /** @var StorageLocation|null $location */
            $location = null;
            if ($locCode !== '') {
                if ($warehouse === null) {
                    $errors[] = ['column' => 'Default Storage Location Code', 'message' => 'Default Warehouse Code is required when specifying a Storage Location.'];
                } else {
                    $location = $locationsByCode->get($locCode);
                    if ($location === null) {
                        $errors[] = ['column' => 'Default Storage Location Code', 'message' => "Storage Location \"{$locCode}\" was not found."];
                    } elseif ($location->status !== 'active') {
                        $errors[] = ['column' => 'Default Storage Location Code', 'message' => "Storage Location \"{$locCode}\" is inactive."];
                    } elseif ($location->warehouse_id !== $warehouse->id) {
                        $errors[] = ['column' => 'Default Storage Location Code', 'message' => "Storage Location \"{$locCode}\" does not belong to Warehouse \"{$whCode}\"."];
                    }
                }
            }

            $rackCode = strtoupper(trim((string) ($row['default_rack_code'] ?? '')));
            /** @var WarehouseRack|null $rack */
            $rack = null;
            if ($rackCode !== '') {
                if ($warehouse === null) {
                    $errors[] = ['column' => 'Default Rack Code', 'message' => 'Default Warehouse Code is required when specifying a Rack.'];
                } else {
                    $rack = $racksByCode->get($rackCode);
                    if ($rack === null) {
                        $errors[] = ['column' => 'Default Rack Code', 'message' => "Rack \"{$rackCode}\" was not found."];
                    } elseif ($rack->status !== 'active') {
                        $errors[] = ['column' => 'Default Rack Code', 'message' => "Rack \"{$rackCode}\" is inactive."];
                    } elseif ($rack->warehouse_id !== $warehouse->id) {
                        $errors[] = ['column' => 'Default Rack Code', 'message' => "Rack \"{$rackCode}\" does not belong to Warehouse \"{$whCode}\"."];
                    } elseif ($location !== null && $rack->master_storage_location_id !== $location->id) {
                        $errors[] = ['column' => 'Default Rack Code', 'message' => "Rack \"{$rackCode}\" does not belong to Storage Location \"{$locCode}\"."];
                    }
                }
            }

            // Booleans
            $allowDecimal = $this->parseBooleanField($row['allow_decimal_quantity'] ?? null, false, 'Allow Decimal Quantity', $errors);
            $maintainStock = $this->parseBooleanField($row['maintain_stock'] ?? null, $itemType?->maintain_stock ?? true, 'Maintain Stock', $errors);
            $allowPurchase = $this->parseBooleanField($row['allow_purchase'] ?? null, $itemType?->allow_purchase ?? true, 'Allow Purchase', $errors);
            $allowStockIssue = $this->parseBooleanField($row['allow_stock_issue'] ?? null, $itemType?->allow_stock_issue ?? true, 'Allow Stock Issue', $errors);
            $allowStockTransfer = $this->parseBooleanField($row['allow_stock_transfer'] ?? null, $itemType?->allow_stock_transfer ?? true, 'Allow Stock Transfer', $errors);
            $allowStockAdjustment = $this->parseBooleanField($row['allow_stock_adjustment'] ?? null, $itemType?->allow_stock_adjustment ?? true, 'Allow Stock Adjustment', $errors);
            $allowNegativeStock = $this->parseBooleanField($row['allow_negative_stock'] ?? null, $itemType?->allow_negative_stock ?? false, 'Allow Negative Stock', $errors);
            $trackBatchLot = $this->parseBooleanField($row['track_batch_lot'] ?? null, $itemType?->track_batch_lot ?? false, 'Track Batch / Lot', $errors);
            $trackSerialNumber = $this->parseBooleanField($row['track_serial_number'] ?? null, $itemType?->track_serial_number ?? false, 'Track Serial Number', $errors);
            $canBeProduced = $this->parseBooleanField($row['can_be_produced'] ?? null, $itemType?->can_be_produced ?? false, 'Can Be Produced', $errors);
            $canBeUsedInProduction = $this->parseBooleanField($row['can_be_used_in_production'] ?? null, $itemType?->can_be_used_in_production ?? false, 'Can Be Used in Production', $errors);
            $productionIssueAllowed = $this->parseBooleanField(
                $row['production_issue_allowed'] ?? null,
                ($itemType !== null && $itemType->can_be_used_in_production && $itemType->allow_stock_issue),
                'Production Issue Allowed',
                $errors,
            );

            // Numerics
            $decimalPrecision = $this->parseNonNegativeInt($row['decimal_precision'] ?? null, $allowDecimal ? 2 : 0, 'Decimal Precision', $errors, 6);
            $leadTimeDays = $this->parseNonNegativeInt($row['lead_time_days'] ?? null, null, 'Lead Time Days', $errors, 3650);
            $displayOrder = $this->parseInt($row['display_order'] ?? null, 0, 'Display Order', $errors);

            $minPurchaseQty = $this->parseNonNegativeDecimal($row['minimum_purchase_quantity'] ?? null, 'Minimum Purchase Quantity', $errors);
            $minOrderQty = $this->parseNonNegativeDecimal($row['minimum_order_quantity'] ?? null, 'Minimum Order Quantity', $errors);
            $minStock = $this->parseNonNegativeDecimal($row['minimum_stock_level'] ?? null, 'Minimum Stock Level', $errors);
            $maxStock = $this->parseNonNegativeDecimal($row['maximum_stock_level'] ?? null, 'Maximum Stock Level', $errors);
            $reorderLevel = $this->parseNonNegativeDecimal($row['reorder_level'] ?? null, 'Reorder Level', $errors);
            $reorderQty = $this->parseNonNegativeDecimal($row['reorder_quantity'] ?? null, 'Reorder Quantity', $errors);
            $safetyStock = $this->parseNonNegativeDecimal($row['safety_stock'] ?? null, 'Safety Stock', $errors);

            // Status
            $rawStatus = strtolower(trim((string) ($row['status'] ?? 'active')));
            if ($rawStatus === '') {
                $rawStatus = 'active';
            }
            if (! in_array($rawStatus, ['active', 'inactive'], true)) {
                $errors[] = ['column' => 'Status', 'message' => 'Status must be "active" or "inactive".'];
            }

            // Cross-field business validations
            if ($maintainStock === true && $stockUom === null) {
                $errors[] = ['column' => 'Stock UOM Code', 'message' => 'Stock UOM Code is required when Maintain Stock is enabled.'];
            }
            if ($maintainStock === false && ($trackBatchLot === true || $trackSerialNumber === true)) {
                $errors[] = ['column' => 'Track Batch / Lot', 'message' => 'Tracking options require Maintain Stock to be enabled.'];
            }
            if ($maxStock !== null && $reorderLevel !== null && (float) $reorderLevel > (float) $maxStock) {
                $errors[] = ['column' => 'Reorder Level', 'message' => 'Reorder Level cannot exceed Maximum Stock Level.'];
            }
            if ($itemType !== null) {
                if ($maintainStock === true && ! $itemType->maintain_stock) {
                    $errors[] = ['column' => 'Maintain Stock', 'message' => "Item Type \"{$itemType->item_type_name}\" does not allow maintaining stock."];
                }
                if ($allowPurchase === true && ! $itemType->allow_purchase) {
                    $errors[] = ['column' => 'Allow Purchase', 'message' => "Item Type \"{$itemType->item_type_name}\" does not allow purchasing."];
                }
                if ($canBeProduced === true && ! $itemType->can_be_produced) {
                    $errors[] = ['column' => 'Can Be Produced', 'message' => "Item Type \"{$itemType->item_type_name}\" cannot be produced."];
                }
                if ($canBeUsedInProduction === true && ! $itemType->can_be_used_in_production) {
                    $errors[] = ['column' => 'Can Be Used in Production', 'message' => "Item Type \"{$itemType->item_type_name}\" cannot be used in production."];
                }
            }

            if ($errors === [] && $category !== null && $itemType !== null) {
                $payload = [
                    'item_code' => $code !== '' ? $code : null,
                    'item_name' => $name,
                    'short_name' => isset($row['short_name']) ? trim((string) $row['short_name']) : null,
                    'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                    'item_category_id' => $category->id,
                    'item_type_id' => $itemType->id,
                    'stock_uom_id' => $stockUom?->id,
                    'purchase_uom_id' => $purchaseUom?->id,
                    'production_uom_id' => $productionUom?->id,
                    'sales_uom_id' => $salesUom?->id,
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
                    'default_stock_status_id' => $stockStatus?->id,
                    'minimum_purchase_quantity' => $minPurchaseQty,
                    'minimum_order_quantity' => $minOrderQty,
                    'lead_time_days' => $leadTimeDays,
                    'can_be_produced' => $canBeProduced,
                    'can_be_used_in_production' => $canBeUsedInProduction,
                    'production_issue_allowed' => $productionIssueAllowed,
                    'minimum_stock_level' => $minStock,
                    'maximum_stock_level' => $maxStock,
                    'reorder_level' => $reorderLevel,
                    'reorder_quantity' => $reorderQty,
                    'safety_stock' => $safetyStock,
                    'default_warehouse_id' => $warehouse?->id,
                    'default_storage_location_id' => $location?->id,
                    'default_rack_id' => $rack?->id,
                    'internal_reference' => isset($row['internal_reference']) ? trim((string) $row['internal_reference']) : null,
                    'hsn_code' => isset($row['hsn_code']) && trim((string) $row['hsn_code']) !== '' ? strtoupper(trim((string) $row['hsn_code'])) : null,
                    'display_order' => $displayOrder,
                    'remarks' => isset($row['remarks']) ? trim((string) $row['remarks']) : null,
                    'status' => $rawStatus,
                ];

                $validRows[] = $payload;
                if (count($previewRows) < 25) {
                    $previewRows[] = [
                        'row' => $rowNumber,
                        'item_code' => $code !== '' ? $code : '(Auto)',
                        'item_name' => $name,
                        'category_code' => $categoryCode,
                        'item_type_code' => $itemTypeCode,
                        'stock_uom_code' => $stockUom?->unit_code ?? '—',
                        'status' => $rawStatus,
                    ];
                }
            } else {
                $invalidRows[] = [
                    'row' => $rowNumber,
                    'item_code' => $code !== '' ? $code : '—',
                    'item_name' => $name !== '' ? $name : '—',
                    'errors' => $errors,
                ];
            }
        }

        $token = Str::uuid()->toString();
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);

        $stagingPayload = json_encode([
            'actor_id' => $actor->id,
            'expires_at' => $expiresAt->toIso8601String(),
            'valid_rows' => $validRows,
        ], JSON_THROW_ON_ERROR);

        if (strlen($stagingPayload) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The import file is too large to stage. Please split it into smaller batches.',
            ]);
        }

        Storage::disk('local')->put($this->stagingPath($token), $stagingPayload);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'total_rows' => count($rawRows),
            'valid_count' => count($validRows),
            'invalid_count' => count($invalidRows),
            'preview_rows' => $previewRows,
            'invalid_rows' => array_slice($invalidRows, 0, 200),
            'invalid_rows_truncated' => count($invalidRows) > 200,
        ];
    }

    /**
     * @return array{imported_count: int}
     */
    public function confirmImport(string $token, User $actor): array
    {
        return Cache::lock('item_import_lock_'.$token, 30)->block(5, function () use ($token, $actor): array {
            $path = $this->stagingPath($token);
            if (! Storage::disk('local')->exists($path)) {
                throw ValidationException::withMessages([
                    'token' => 'Import session has expired or is invalid. Please upload the file again.',
                ]);
            }

            $raw = Storage::disk('local')->get($path);
            if ($raw === null) {
                throw ValidationException::withMessages([
                    'token' => 'Import session could not be read. Please upload the file again.',
                ]);
            }

            $data = json_decode($raw, true);
            if (! is_array($data) || ($data['actor_id'] ?? null) !== $actor->id) {
                throw ValidationException::withMessages([
                    'token' => 'Import session does not belong to the current user.',
                ]);
            }

            $expiresAt = CarbonImmutable::parse((string) ($data['expires_at'] ?? ''));
            if ($expiresAt->isPast()) {
                Storage::disk('local')->delete($path);
                throw ValidationException::withMessages([
                    'token' => 'Import session has expired. Please upload the file again.',
                ]);
            }

            $validRows = $data['valid_rows'] ?? [];
            if (! is_array($validRows) || $validRows === []) {
                Storage::disk('local')->delete($path);
                throw ValidationException::withMessages([
                    'token' => 'There are no valid rows to import.',
                ]);
            }

            $importedCount = 0;

            DB::transaction(function () use ($validRows, $actor, &$importedCount): void {
                $this->itemService->reconcileCodeSequences();

                foreach ($validRows as $row) {
                    $this->itemService->create($row, $actor, null, 'import');
                    $importedCount++;
                }

                $this->itemService->reconcileCodeSequences();
            });

            Storage::disk('local')->delete($path);

            return [
                'imported_count' => $importedCount,
            ];
        });
    }

    /**
     * @param  list<string>  $rawHeaders
     * @return array<int, string>
     */
    private function mapHeaders(array $rawHeaders): array
    {
        $aliases = [
            'item code' => 'item_code',
            'item_code' => 'item_code',
            'item name' => 'item_name',
            'item_name' => 'item_name',
            'short name' => 'short_name',
            'short_name' => 'short_name',
            'description' => 'description',
            'category code' => 'category_code',
            'category_code' => 'category_code',
            'item type code' => 'item_type_code',
            'item_type_code' => 'item_type_code',
            'stock uom code' => 'stock_uom_code',
            'stock_uom_code' => 'stock_uom_code',
            'purchase uom code' => 'purchase_uom_code',
            'purchase_uom_code' => 'purchase_uom_code',
            'production uom code' => 'production_uom_code',
            'production_uom_code' => 'production_uom_code',
            'sales uom code' => 'sales_uom_code',
            'sales_uom_code' => 'sales_uom_code',
            'allow decimal quantity' => 'allow_decimal_quantity',
            'allow_decimal_quantity' => 'allow_decimal_quantity',
            'decimal precision' => 'decimal_precision',
            'decimal_precision' => 'decimal_precision',
            'maintain stock' => 'maintain_stock',
            'maintain_stock' => 'maintain_stock',
            'allow purchase' => 'allow_purchase',
            'allow_purchase' => 'allow_purchase',
            'allow stock issue' => 'allow_stock_issue',
            'allow_stock_issue' => 'allow_stock_issue',
            'allow stock transfer' => 'allow_stock_transfer',
            'allow_stock_transfer' => 'allow_stock_transfer',
            'allow stock adjustment' => 'allow_stock_adjustment',
            'allow_stock_adjustment' => 'allow_stock_adjustment',
            'allow negative stock' => 'allow_negative_stock',
            'allow_negative_stock' => 'allow_negative_stock',
            'track batch / lot' => 'track_batch_lot',
            'track batch/lot' => 'track_batch_lot',
            'track_batch_lot' => 'track_batch_lot',
            'track serial number' => 'track_serial_number',
            'track_serial_number' => 'track_serial_number',
            'default stock status code' => 'default_stock_status_code',
            'default_stock_status_code' => 'default_stock_status_code',
            'minimum purchase quantity' => 'minimum_purchase_quantity',
            'minimum_purchase_quantity' => 'minimum_purchase_quantity',
            'minimum order quantity' => 'minimum_order_quantity',
            'minimum_order_quantity' => 'minimum_order_quantity',
            'lead time days' => 'lead_time_days',
            'lead_time_days' => 'lead_time_days',
            'can be produced' => 'can_be_produced',
            'can_be_produced' => 'can_be_produced',
            'can be used in production' => 'can_be_used_in_production',
            'can_be_used_in_production' => 'can_be_used_in_production',
            'production issue allowed' => 'production_issue_allowed',
            'production_issue_allowed' => 'production_issue_allowed',
            'minimum stock level' => 'minimum_stock_level',
            'minimum_stock_level' => 'minimum_stock_level',
            'maximum stock level' => 'maximum_stock_level',
            'maximum_stock_level' => 'maximum_stock_level',
            'reorder level' => 'reorder_level',
            'reorder_level' => 'reorder_level',
            'reorder quantity' => 'reorder_quantity',
            'reorder_quantity' => 'reorder_quantity',
            'safety stock' => 'safety_stock',
            'safety_stock' => 'safety_stock',
            'default warehouse code' => 'default_warehouse_code',
            'default_warehouse_code' => 'default_warehouse_code',
            'default storage location code' => 'default_storage_location_code',
            'default_storage_location_code' => 'default_storage_location_code',
            'default rack code' => 'default_rack_code',
            'default_rack_code' => 'default_rack_code',
            'internal reference' => 'internal_reference',
            'internal_reference' => 'internal_reference',
            'hsn code' => 'hsn_code',
            'hsn_code' => 'hsn_code',
            'hsn' => 'hsn_code',
            'display order' => 'display_order',
            'display_order' => 'display_order',
            'remarks' => 'remarks',
            'status' => 'status',
        ];

        $map = [];
        foreach ($rawHeaders as $index => $header) {
            $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $header)));
            if (isset($aliases[$normalized])) {
                $map[$index] = $aliases[$normalized];
            }
        }

        return $map;
    }

    /**
     * @param  array<int|string, mixed>  $rawRow
     * @param  array<int, string>  $headerMap
     * @return array<string, mixed>
     */
    private function extractRowData(array $rawRow, array $headerMap): array
    {
        $values = array_values($rawRow);
        $data = [];
        foreach ($headerMap as $index => $field) {
            $data[$field] = $values[$index] ?? null;
        }

        return $data;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, Unit>  $uomsByCode
     * @param  list<array{column: string, message: string}>  $errors
     */
    private function resolveUom(mixed $rawCode, string $columnLabel, \Illuminate\Support\Collection $uomsByCode, array &$errors): ?Unit
    {
        $code = strtoupper(trim((string) ($rawCode ?? '')));
        if ($code === '') {
            return null;
        }

        $uom = $uomsByCode->get($code);
        if ($uom === null) {
            $errors[] = ['column' => $columnLabel, 'message' => "UOM Code \"{$code}\" was not found."];

            return null;
        }
        if (! $uom->isActive()) {
            $errors[] = ['column' => $columnLabel, 'message' => "UOM \"{$code}\" is inactive."];

            return null;
        }

        return $uom;
    }

    /**
     * @param  list<array{column: string, message: string}>  $errors
     */
    private function parseBooleanField(mixed $value, bool $default, string $columnLabel, array &$errors): ?bool
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['1', 'true', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} must be Yes/No or True/False."];

        return null;
    }

    /**
     * @param  list<array{column: string, message: string}>  $errors
     */
    private function parseNonNegativeInt(mixed $value, ?int $default, string $columnLabel, array &$errors, int $max): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $str = trim((string) $value);
        if (! is_numeric($str) || (float) $str != (int) $str) {
            $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} must be a whole number."];

            return null;
        }

        $intVal = (int) $str;
        if ($intVal < 0 || $intVal > $max) {
            $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} must be between 0 and {$max}."];

            return null;
        }

        return $intVal;
    }

    /**
     * @param  list<array{column: string, message: string}>  $errors
     */
    private function parseInt(mixed $value, int $default, string $columnLabel, array &$errors): int
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $str = trim((string) $value);
        if (! is_numeric($str) || (float) $str != (int) $str) {
            $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} must be an integer."];

            return $default;
        }

        return (int) $str;
    }

    /**
     * @param  list<array{column: string, message: string}>  $errors
     */
    private function parseNonNegativeDecimal(mixed $value, string $columnLabel, array &$errors): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $str = trim((string) $value);
        if (! is_numeric($str)) {
            $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} must be a valid number."];

            return null;
        }

        if ((float) $str < 0) {
            $errors[] = ['column' => $columnLabel, 'message' => "{$columnLabel} cannot be negative."];

            return null;
        }

        return number_format((float) $str, 4, '.', '');
    }

    private function stagingPath(string $token): string
    {
        if (! Str::isUuid($token)) {
            throw new RuntimeException('Invalid import staging token.');
        }

        return self::STAGING_DIR.'/'.$token.'.json';
    }
}
