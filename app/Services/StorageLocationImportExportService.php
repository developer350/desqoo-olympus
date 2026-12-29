<?php

namespace App\Services;

use App\Enums\StorageLocationType;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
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

class StorageLocationImportExportService
{
    private const HEADERS = [
        'Location Code',
        'Location Name',
        'Warehouse Code',
        'Location Type',
        'Parent Location Code',
        'Description',
        'Zone Code',
        'Aisle',
        'Row',
        'Area Name',
        'Allow Stock Receipt',
        'Allow Stock Issue',
        'Allow Stock Transfer',
        'Allow Production Issue',
        'Allow Finished Goods',
        'Allow Mixed Items',
        'Capacity Tracking',
        'Maximum Capacity',
        'Capacity Unit Code',
        'Display Order',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/storage-locations';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'location_code',
        'location_name',
        'location_type',
        'zone_code',
        'status',
        'display_order',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly StorageLocationService $storageLocationService,
    ) {}

    /**
     * @return array{
     *   search: string,
     *   warehouse_id: string,
     *   location_type: string,
     *   status: string,
     *   parent_location_id: string,
     *   zone_code: string,
     *   sort: string,
     *   direction: string,
     *   per_page: int
     * }
     */
    public function extractFilters(Request $request, bool $withDefaults = false): array
    {
        $sort = (string) $request->input('sort', $withDefaults ? 'display_order' : '');
        if (! in_array($sort, self::SORTABLE_COLUMNS, true)) {
            $sort = 'display_order';
        }

        $direction = strtolower((string) $request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 15;
        }

        return [
            'search' => trim((string) $request->input('search', '')),
            'warehouse_id' => trim((string) $request->input('warehouse_id', '')),
            'location_type' => trim((string) $request->input('location_type', '')),
            'status' => trim((string) $request->input('status', '')),
            'parent_location_id' => trim((string) $request->input('parent_location_id', '')),
            'zone_code' => trim((string) $request->input('zone_code', '')),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<StorageLocation>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('location_code', 'like', $like)
                    ->orWhere('location_name', 'like', $like)
                    ->orWhere('zone_code', 'like', $like)
                    ->orWhere('aisle', 'like', $like)
                    ->orWhere('area_name', 'like', $like)
                    ->orWhere('location_barcode', 'like', $like);
            });
        }

        if (($filters['warehouse_id'] ?? '') !== '' && is_numeric($filters['warehouse_id'])) {
            $query->where('warehouse_id', (int) $filters['warehouse_id']);
        }

        if (($filters['location_type'] ?? '') !== '' && in_array($filters['location_type'], StorageLocationType::values(), true)) {
            $query->where('location_type', $filters['location_type']);
        }

        if (in_array(($filters['status'] ?? ''), ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
        }

        if (($filters['parent_location_id'] ?? '') !== '') {
            if ($filters['parent_location_id'] === 'root') {
                $query->whereNull('parent_location_id');
            } elseif (is_numeric($filters['parent_location_id'])) {
                $query->where('parent_location_id', (int) $filters['parent_location_id']);
            }
        }

        if (($filters['zone_code'] ?? '') !== '') {
            $query->where('zone_code', (string) $filters['zone_code']);
        }
    }

    /**
     * @return array{path: string, filename: string}
     */
    public function createTemplateFile(string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $sampleRows = [
            [
                '',
                'Main Raw Material Zone A',
                'WH-001',
                'Main Storage Area',
                '',
                'Leave Location Code blank to auto-generate',
                'Z-A',
                'A1',
                'R1',
                'Ground Floor',
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'No',
                'Yes',
                'No',
                '',
                '',
                10,
                'Sample storage location row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "storage-locations-import-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, count: int}
     */
    public function createExportFile(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = StorageLocation::query()
            ->with(['warehouse', 'parent', 'capacityUnit']);

        $this->applyFilters($query, $filters);

        $sort = in_array($filters['sort'] ?? '', self::SORTABLE_COLUMNS, true)
            ? (string) $filters['sort']
            : 'display_order';
        $direction = strtolower((string) ($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        $rows = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->limit(self::MAX_EXPORT_ROWS)
            ->get()
            ->map(function (StorageLocation $loc): array {
                return [
                    $loc->location_code,
                    $loc->location_name,
                    $loc->warehouse?->warehouse_code ?? '',
                    $loc->location_type->label(),
                    $loc->parent?->location_code ?? '',
                    $loc->description ?? '',
                    $loc->zone_code ?? '',
                    $loc->aisle ?? '',
                    $loc->row ?? '',
                    $loc->area_name ?? '',
                    $loc->allow_stock_receipt ? 'Yes' : 'No',
                    $loc->allow_stock_issue ? 'Yes' : 'No',
                    $loc->allow_stock_transfer ? 'Yes' : 'No',
                    $loc->allow_production_issue ? 'Yes' : 'No',
                    $loc->allow_finished_goods ? 'Yes' : 'No',
                    $loc->allow_mixed_items ? 'Yes' : 'No',
                    $loc->capacity_tracking ? 'Yes' : 'No',
                    $loc->maximum_capacity !== null ? (string) $loc->maximum_capacity : '',
                    $loc->capacityUnit?->unit_code ?? '',
                    $loc->display_order,
                    $loc->remarks ?? '',
                    $loc->status,
                ];
            })
            ->all();

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'StorageLocations');

        $stamp = CarbonImmutable::now()->format('Ymd-His');

        return [
            'path' => $path,
            'filename' => "storage-locations-{$stamp}.{$ext}",
            'count' => count($rows),
        ];
    }

    /**
     * @return array{
     *   token: string,
     *   summary: array{total: int, valid: int, invalid: int},
     *   rows: list<array<string, mixed>>
     * }
     */
    public function previewImport(UploadedFile $file, User $actor): array
    {
        $rows = $this->reader->readRows($file->getRealPath(), $file->getClientOriginalExtension());
        $headerRow = $rows[0] ?? [];
        $dataRows = array_slice($rows, 1);

        if ($headerRow === []) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file is empty or missing a header row.',
            ]);
        }

        $headerMap = $this->mapHeaders($headerRow);

        $warehousesByCode = Warehouse::query()
            ->get(['id', 'warehouse_code', 'status'])
            ->keyBy(fn (Warehouse $w) => strtoupper($w->warehouse_code));

        $unitsByCode = Unit::query()
            ->get(['id', 'unit_code', 'status'])
            ->keyBy(fn (Unit $u) => strtoupper($u->unit_code));

        $existingCodes = StorageLocation::query()
            ->pluck('location_code')
            ->map(fn (string $c) => strtoupper($c))
            ->flip()
            ->all();

        $existingBarcodes = StorageLocation::query()
            ->whereNotNull('location_barcode')
            ->pluck('location_barcode')
            ->flip()
            ->all();

        $existingLocationsByCode = StorageLocation::query()
            ->get(['id', 'warehouse_id', 'parent_scope_id', 'normalized_name', 'location_code'])
            ->keyBy(fn (StorageLocation $l) => strtoupper($l->location_code));

        $existingNameKeys = [];
        foreach ($existingLocationsByCode as $loc) {
            $existingNameKeys[$loc->warehouse_id.':'.$loc->parent_scope_id.':'.$loc->normalized_name] = true;
        }

        $seenCodes = [];
        $seenBarcodes = [];
        $seenNameKeys = [];
        $evaluatedRows = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($dataRows as $index => $rawRow) {
            $rowNumber = $index + 2;
            $row = $this->extractRowData($rawRow, $headerMap);

            if ($this->isBlankRow($row)) {
                continue;
            }

            $errors = [];

            $code = strtoupper(trim((string) ($row['location_code'] ?? '')));
            if ($code !== '') {
                if (isset($existingCodes[$code]) || isset($seenCodes[$code])) {
                    $errors[] = "Duplicate Location Code \"{$code}\".";
                }
                $seenCodes[$code] = true;
            }

            $name = trim((string) ($row['location_name'] ?? ''));
            if ($name === '') {
                $errors[] = 'Location Name is required.';
            }

            $warehouseCode = strtoupper(trim((string) ($row['warehouse_code'] ?? '')));
            $warehouse = $warehousesByCode->get($warehouseCode);
            if ($warehouse === null) {
                $errors[] = "Warehouse Code \"{$warehouseCode}\" not found.";
            } elseif ($warehouse->status !== 'active') {
                $errors[] = "Warehouse \"{$warehouseCode}\" is inactive.";
            }

            $typeRaw = trim((string) ($row['location_type'] ?? ''));
            $type = $this->resolveLocationType($typeRaw);
            if ($type === null) {
                $errors[] = "Invalid Location Type \"{$typeRaw}\".";
            }

            $parentCode = strtoupper(trim((string) ($row['parent_location_code'] ?? '')));
            $parentId = null;
            if ($parentCode !== '') {
                $parentLoc = $existingLocationsByCode->get($parentCode);
                if ($parentLoc === null) {
                    $errors[] = "Parent Location Code \"{$parentCode}\" not found.";
                } elseif ($warehouse !== null && $parentLoc->warehouse_id !== $warehouse->id) {
                    $errors[] = "Parent Location \"{$parentCode}\" belongs to a different warehouse.";
                } else {
                    $parentId = $parentLoc->id;
                }
            }

            $barcode = trim((string) ($row['location_barcode'] ?? ''));
            if ($barcode !== '') {
                if (isset($existingBarcodes[$barcode]) || isset($seenBarcodes[$barcode])) {
                    $errors[] = "Duplicate Location Barcode \"{$barcode}\".";
                }
                $seenBarcodes[$barcode] = true;
            }

            if ($warehouse !== null && $name !== '' && ($parentCode === '' || $parentId !== null)) {
                $nameKey = $warehouse->id.':'.($parentId ?? 0).':'.Warehouse::normalizeName($name);
                if (isset($existingNameKeys[$nameKey]) || isset($seenNameKeys[$nameKey])) {
                    $errors[] = 'A storage location with this name already exists in the selected warehouse and parent location.';
                } else {
                    $seenNameKeys[$nameKey] = true;
                }
            }

            $flags = [
                'allow_stock_receipt' => $this->parseBool($row['allow_stock_receipt'] ?? 'Yes', true),
                'allow_stock_issue' => $this->parseBool($row['allow_stock_issue'] ?? 'Yes', true),
                'allow_stock_transfer' => $this->parseBool($row['allow_stock_transfer'] ?? 'Yes', true),
                'allow_production_issue' => $this->parseBool($row['allow_production_issue'] ?? 'No', false),
                'allow_finished_goods' => $this->parseBool($row['allow_finished_goods'] ?? 'No', false),
                'allow_mixed_items' => $this->parseBool($row['allow_mixed_items'] ?? 'Yes', true),
            ];

            if ($type !== null) {
                foreach ($type->restrictedFlags() as $restrictedFlag) {
                    if ($flags[$restrictedFlag] === true) {
                        $label = ucwords(str_replace('_', ' ', $restrictedFlag));
                        $errors[] = "{$label} is not allowed for {$type->label()}.";
                    }
                }
            }

            $capacityTracking = $this->parseBool($row['capacity_tracking'] ?? 'No', false);
            $maxCapacity = null;
            $capacityUnitId = null;
            if ($capacityTracking) {
                $capRaw = trim((string) ($row['maximum_capacity'] ?? ''));
                if ($capRaw === '' || ! is_numeric($capRaw) || (float) $capRaw <= 0) {
                    $errors[] = 'Maximum Capacity must be > 0 when Capacity Tracking is enabled.';
                } else {
                    $maxCapacity = (float) $capRaw;
                }

                $unitCode = strtoupper(trim((string) ($row['capacity_unit_code'] ?? '')));
                $unit = $unitsByCode->get($unitCode);
                if ($unit === null || $unit->status !== 'active') {
                    $errors[] = "Active Capacity Unit Code \"{$unitCode}\" not found.";
                } else {
                    $capacityUnitId = $unit->id;
                }
            }

            $status = strtolower(trim((string) ($row['status'] ?? 'active')));
            if (! in_array($status, ['active', 'inactive'], true)) {
                $errors[] = "Status must be 'active' or 'inactive'.";
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
            } else {
                $invalidCount++;
            }

            $evaluatedRows[] = [
                'row_number' => $rowNumber,
                'valid' => $isValid,
                'errors' => $errors,
                'data' => [
                    'location_code' => $code,
                    'location_name' => $name,
                    'warehouse_id' => $warehouse?->id,
                    'warehouse_code' => $warehouseCode,
                    'location_type' => $type?->value ?? $typeRaw,
                    'location_type_label' => $type?->label() ?? $typeRaw,
                    'parent_location_id' => $parentId,
                    'parent_location_code' => $parentCode,
                    'description' => trim((string) ($row['description'] ?? '')),
                    'zone_code' => trim((string) ($row['zone_code'] ?? '')),
                    'aisle' => trim((string) ($row['aisle'] ?? '')),
                    'row' => trim((string) ($row['row'] ?? '')),
                    'area_name' => trim((string) ($row['area_name'] ?? '')),
                    'location_barcode' => $barcode !== '' ? $barcode : null,
                    ...$flags,
                    'capacity_tracking' => $capacityTracking,
                    'maximum_capacity' => $maxCapacity,
                    'capacity_unit_id' => $capacityUnitId,
                    'display_order' => is_numeric($row['display_order'] ?? null) ? (int) $row['display_order'] : 0,
                    'remarks' => trim((string) ($row['remarks'] ?? '')),
                    'status' => $status,
                ],
            ];
        }

        if ($evaluatedRows === []) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file contains no data rows.',
            ]);
        }

        $token = Str::random(40);
        $payload = [
            'user_id' => $actor->id,
            'rows' => $evaluatedRows,
            'created_at' => now()->toIso8601String(),
        ];

        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        if (strlen($json) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Import file exceeds maximum staging size limit.',
            ]);
        }

        Storage::disk('local')->put(self::STAGING_DIR."/{$token}.json", $json);
        Cache::put("storage_location_import:{$token}", $actor->id, now()->addMinutes(self::TTL_MINUTES));

        return [
            'token' => $token,
            'summary' => [
                'total' => count($evaluatedRows),
                'valid' => $validCount,
                'invalid' => $invalidCount,
            ],
            'rows' => $evaluatedRows,
        ];
    }

    /**
     * @return array{imported: int, skipped: int}
     */
    public function confirmImport(string $token, User $actor): array
    {
        $ownerId = Cache::get("storage_location_import:{$token}");
        $path = self::STAGING_DIR."/{$token}.json";

        if ($ownerId === null || (int) $ownerId !== $actor->id || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages([
                'token' => 'Import session has expired or is invalid. Please upload the file again.',
            ]);
        }

        $raw = Storage::disk('local')->get($path);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($decoded, $actor, &$imported, &$skipped): void {
            foreach ($decoded['rows'] ?? [] as $row) {
                if (! ($row['valid'] ?? false)) {
                    $skipped++;

                    continue;
                }

                try {
                    $this->storageLocationService->create(
                        $row['data'],
                        $actor,
                        reconcileSequence: false,
                        activityAction: 'imported',
                    );
                    $imported++;
                } catch (ValidationException) {
                    $skipped++;
                }
            }

            $this->storageLocationService->reconcileCodeSequence();
        });

        Storage::disk('local')->delete($path);
        Cache::forget("storage_location_import:{$token}");

        return [
            'imported' => $imported,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function mapHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $idx => $h) {
            $key = strtolower(trim((string) $h));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;
            $normalized[trim($key, '_')] = $idx;
        }

        return $normalized;
    }

    /**
     * @param  list<mixed>  $rawRow
     * @param  array<string, int>  $headerMap
     * @return array<string, mixed>
     */
    private function extractRowData(array $rawRow, array $headerMap): array
    {
        $keys = [
            'location_code',
            'location_name',
            'warehouse_code',
            'location_type',
            'parent_location_code',
            'description',
            'zone_code',
            'aisle',
            'row',
            'area_name',
            'location_barcode',
            'allow_stock_receipt',
            'allow_stock_issue',
            'allow_stock_transfer',
            'allow_production_issue',
            'allow_finished_goods',
            'allow_mixed_items',
            'capacity_tracking',
            'maximum_capacity',
            'capacity_unit_code',
            'display_order',
            'remarks',
            'status',
        ];

        $result = [];
        foreach ($keys as $key) {
            $idx = $headerMap[$key] ?? null;
            $result[$key] = $idx !== null ? ($rawRow[$idx] ?? null) : null;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $val) {
            if ($val !== null && trim((string) $val) !== '') {
                return false;
            }
        }

        return true;
    }

    private function resolveLocationType(string $raw): ?StorageLocationType
    {
        if ($raw === '') {
            return null;
        }

        $lower = strtolower($raw);
        foreach (StorageLocationType::cases() as $case) {
            if ($case->value === $lower || strtolower($case->label()) === $lower) {
                return $case;
            }
        }

        return null;
    }

    private function parseBool(mixed $value, bool $default): bool
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $v = strtolower(trim((string) $value));

        return in_array($v, ['1', 'true', 'yes', 'y'], true);
    }
}
