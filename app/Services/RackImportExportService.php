<?php

namespace App\Services;

use App\Enums\RackType;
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

class RackImportExportService
{
    private const HEADERS = [
        'Rack Code',
        'Rack Name',
        'Warehouse Code',
        'Storage Location Code',
        'Rack Type',
        'Description',
        'Zone',
        'Aisle',
        'Row',
        'Rack Number',
        'Number of Shelves',
        'Number of Bins',
        'Capacity Tracking',
        'Maximum Capacity',
        'Capacity Unit Code',
        'Max Weight Per Shelf',
        'Display Order',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/racks';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'rack_code',
        'rack_name',
        'rack_type',
        'zone_code',
        'aisle',
        'rack_number',
        'shelf_count',
        'bin_count',
        'maximum_capacity',
        'status',
        'display_order',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly RackService $rackService,
    ) {}

    /**
     * @return array{
     *   search: string,
     *   warehouse_id: string,
     *   storage_location_id: string,
     *   rack_type: string,
     *   zone_code: string,
     *   status: string,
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
            'storage_location_id' => trim((string) $request->input('storage_location_id', '')),
            'rack_type' => trim((string) $request->input('rack_type', '')),
            'zone_code' => trim((string) $request->input('zone_code', '')),
            'status' => trim((string) $request->input('status', '')),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<WarehouseRack>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('rack_code', 'like', $like)
                    ->orWhere('rack_name', 'like', $like)
                    ->orWhere('rack_number', 'like', $like)
                    ->orWhere('zone_code', 'like', $like)
                    ->orWhere('aisle', 'like', $like)
                    ->orWhere('row', 'like', $like);
            });
        }

        if (($filters['warehouse_id'] ?? '') !== '' && is_numeric($filters['warehouse_id'])) {
            $query->where('warehouse_id', (int) $filters['warehouse_id']);
        }

        if (($filters['storage_location_id'] ?? '') !== '' && is_numeric($filters['storage_location_id'])) {
            $query->where('master_storage_location_id', (int) $filters['storage_location_id']);
        }

        if (($filters['rack_type'] ?? '') !== '' && in_array($filters['rack_type'], RackType::values(), true)) {
            $query->where('rack_type', $filters['rack_type']);
        }

        if (($filters['zone_code'] ?? '') !== '') {
            $query->where('zone_code', (string) $filters['zone_code']);
        }

        if (in_array(($filters['status'] ?? ''), ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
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
                'Heavy Duty Rack A1',
                'WH-001',
                'LOC-001',
                'Heavy Duty Rack',
                'Leave Rack Code blank to auto-generate',
                'Z-A',
                'A1',
                'R1',
                'RN-01',
                4,
                16,
                'No',
                '',
                '',
                '',
                10,
                'Sample rack row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "racks-import-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, count: int}
     */
    public function createExportFile(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $query = WarehouseRack::query()
            ->with(['warehouse', 'masterStorageLocation', 'capacityUnit']);

        $this->applyFilters($query, $filters);

        $sort = $filters['sort'] ?? 'display_order';
        $direction = $filters['direction'] ?? 'asc';
        $query->orderBy($sort, $direction)->orderBy('id', 'asc');

        $total = (clone $query)->count();
        if ($total > self::MAX_EXPORT_ROWS) {
            throw ValidationException::withMessages([
                'export' => 'Export exceeds the maximum limit of '.self::MAX_EXPORT_ROWS.' rows. Apply filters to narrow results.',
            ]);
        }

        $racks = $query->get();
        $rows = [];
        foreach ($racks as $rack) {
            $rows[] = [
                $rack->rack_code,
                $rack->rack_name,
                $rack->warehouse?->warehouse_code ?? '',
                $rack->masterStorageLocation?->location_code ?? '',
                RackType::labelFor($rack->rack_type),
                $rack->description ?? '',
                $rack->zone_code ?? '',
                $rack->aisle ?? '',
                $rack->row ?? '',
                $rack->rack_number ?? '',
                (int) $rack->shelf_count,
                (int) $rack->bin_count,
                $rack->capacity_tracking ? 'Yes' : 'No',
                $rack->maximum_capacity !== null ? (string) $rack->maximum_capacity : '',
                $rack->capacityUnit?->unit_code ?? '',
                $rack->max_weight_per_shelf !== null ? (string) $rack->max_weight_per_shelf : '',
                (int) $rack->display_order,
                $rack->remarks ?? '',
                $rack->status,
            ];
        }

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Racks');

        $timestamp = now()->format('Ymd-His');

        return [
            'path' => $path,
            'filename' => "racks-{$timestamp}.{$ext}",
            'count' => $racks->count(),
        ];
    }

    /**
     * @return array{
     *   token: string,
     *   expires_at: string,
     *   summary: array{total_rows: int, valid_rows: int, error_rows: int},
     *   preview_rows: list<array<string, mixed>>
     * }
     */
    public function previewImport(UploadedFile $file, User $actor): array
    {
        $allRows = $this->reader->readRows($file->getRealPath(), $file->getClientOriginalExtension());
        $headers = $allRows[0] ?? [];
        $rows = array_slice($allRows, 1);

        if ($headers === [] || $rows === []) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file is empty or missing a header row.',
            ]);
        }

        $headerMap = $this->mapHeaders($headers);
        foreach (['rack_name', 'warehouse_code', 'storage_location_code'] as $requiredCol) {
            if (! isset($headerMap[$requiredCol])) {
                throw ValidationException::withMessages([
                    'file' => 'Missing required column: '.str_replace('_', ' ', $requiredCol).'.',
                ]);
            }
        }

        $warehousesByCode = Warehouse::query()
            ->get(['id', 'warehouse_code', 'warehouse_name', 'status'])
            ->keyBy(fn (Warehouse $w): string => strtoupper($w->warehouse_code));

        $locationsByCode = StorageLocation::query()
            ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status'])
            ->keyBy(fn (StorageLocation $l): string => strtoupper($l->location_code));

        $unitsByCode = Unit::query()
            ->get(['id', 'unit_code', 'unit_name', 'unit_symbol'])
            ->keyBy(fn (Unit $u): string => strtoupper($u->unit_code));

        $existingCodes = WarehouseRack::query()
            ->pluck('id', 'rack_code')
            ->mapWithKeys(fn ($id, $code): array => [strtoupper((string) $code) => (int) $id])
            ->all();

        $existingNamesByWh = WarehouseRack::query()
            ->get(['id', 'warehouse_id', 'normalized_name'])
            ->groupBy('warehouse_id')
            ->map(fn ($group) => $group->pluck('id', 'normalized_name')->all())
            ->all();

        $existingNumbersByLoc = WarehouseRack::query()
            ->whereNotNull('rack_number')
            ->whereNotNull('master_storage_location_id')
            ->get(['id', 'master_storage_location_id', 'rack_number'])
            ->groupBy('master_storage_location_id')
            ->map(fn ($group) => $group->mapWithKeys(fn ($r): array => [strtoupper((string) $r->rack_number) => (int) $r->id])->all())
            ->all();

        $seenCodes = [];
        $seenNamesInFile = [];
        $seenNumbersInFile = [];
        $previewRows = [];
        $validPayloads = [];
        $validCount = 0;
        $errorCount = 0;

        foreach ($rows as $idx => $rawRow) {
            $rowNumber = $idx + 2;
            $errors = [];

            $rackCode = strtoupper(trim((string) $this->cell($rawRow, $headerMap, 'rack_code')));
            $rackName = trim((string) $this->cell($rawRow, $headerMap, 'rack_name'));
            $warehouseCode = strtoupper(trim((string) $this->cell($rawRow, $headerMap, 'warehouse_code')));
            $locationCode = strtoupper(trim((string) $this->cell($rawRow, $headerMap, 'storage_location_code')));
            $rackTypeRaw = trim((string) $this->cell($rawRow, $headerMap, 'rack_type'));
            $rackType = $rackTypeRaw !== '' ? RackType::fromLabelOrValue($rackTypeRaw) : RackType::HeavyDuty;
            $description = trim((string) $this->cell($rawRow, $headerMap, 'description'));
            $zoneCode = trim((string) $this->cell($rawRow, $headerMap, 'zone_code'));
            $aisle = trim((string) $this->cell($rawRow, $headerMap, 'aisle'));
            $rowVal = trim((string) $this->cell($rawRow, $headerMap, 'row'));
            $rackNumber = strtoupper(trim((string) $this->cell($rawRow, $headerMap, 'rack_number')));
            $shelfCountRaw = trim((string) $this->cell($rawRow, $headerMap, 'shelf_count'));
            $binCountRaw = trim((string) $this->cell($rawRow, $headerMap, 'bin_count'));
            $capacityTracking = $this->parseBool($this->cell($rawRow, $headerMap, 'capacity_tracking'), false);
            $maxCapacityRaw = trim((string) $this->cell($rawRow, $headerMap, 'maximum_capacity'));
            $capacityUnitCode = strtoupper(trim((string) $this->cell($rawRow, $headerMap, 'capacity_unit_code')));
            $maxWeightRaw = trim((string) $this->cell($rawRow, $headerMap, 'max_weight_per_shelf'));
            $displayOrderRaw = trim((string) $this->cell($rawRow, $headerMap, 'display_order'));
            $remarks = trim((string) $this->cell($rawRow, $headerMap, 'remarks'));
            $statusRaw = strtolower(trim((string) $this->cell($rawRow, $headerMap, 'status')));
            $status = $statusRaw !== '' ? $statusRaw : 'active';

            if ($rackName === '') {
                $errors[] = 'Rack Name is required.';
            } elseif (mb_strlen($rackName) > 120) {
                $errors[] = 'Rack Name must not exceed 120 characters.';
            }

            if ($rackCode !== '') {
                if (mb_strlen($rackCode) > 30) {
                    $errors[] = 'Rack Code must not exceed 30 characters.';
                } elseif (isset($existingCodes[$rackCode])) {
                    $errors[] = "Rack Code {$rackCode} already exists.";
                } elseif (isset($seenCodes[$rackCode])) {
                    $errors[] = "Duplicate Rack Code {$rackCode} in file.";
                }
                $seenCodes[$rackCode] = true;
            }

            /** @var Warehouse|null $warehouse */
            $warehouse = $warehouseCode !== '' ? $warehousesByCode->get($warehouseCode) : null;
            if ($warehouseCode === '') {
                $errors[] = 'Warehouse Code is required.';
            } elseif ($warehouse === null) {
                $errors[] = "Warehouse Code {$warehouseCode} not found.";
            } elseif ($warehouse->status !== 'active') {
                $errors[] = "Warehouse {$warehouseCode} is inactive.";
            }

            /** @var StorageLocation|null $location */
            $location = $locationCode !== '' ? $locationsByCode->get($locationCode) : null;
            if ($locationCode === '') {
                $errors[] = 'Storage Location Code is required.';
            } elseif ($location === null) {
                $errors[] = "Storage Location Code {$locationCode} not found.";
            } elseif ($warehouse !== null && (int) $location->warehouse_id !== (int) $warehouse->id) {
                $errors[] = "Storage Location {$locationCode} does not belong to Warehouse {$warehouseCode}.";
            } elseif ($location->status !== 'active') {
                $errors[] = "Storage Location {$locationCode} is inactive.";
            }

            if ($rackType === null) {
                $errors[] = "Invalid Rack Type \"{$rackTypeRaw}\".";
            }

            if ($warehouse !== null && $rackName !== '') {
                $norm = Warehouse::normalizeName($rackName);
                if (isset($existingNamesByWh[$warehouse->id][$norm])) {
                    $errors[] = "Rack Name \"{$rackName}\" already exists in Warehouse {$warehouseCode}.";
                } elseif (isset($seenNamesInFile[$warehouse->id][$norm])) {
                    $errors[] = "Duplicate Rack Name \"{$rackName}\" for Warehouse {$warehouseCode} in file.";
                }
                $seenNamesInFile[$warehouse->id][$norm] = true;
            }

            if ($location !== null && $rackNumber !== '') {
                if (isset($existingNumbersByLoc[$location->id][$rackNumber])) {
                    $errors[] = "Rack Number \"{$rackNumber}\" already exists in Storage Location {$locationCode}.";
                } elseif (isset($seenNumbersInFile[$location->id][$rackNumber])) {
                    $errors[] = "Duplicate Rack Number \"{$rackNumber}\" for Storage Location {$locationCode} in file.";
                }
                $seenNumbersInFile[$location->id][$rackNumber] = true;
            }

            $shelfCount = $shelfCountRaw === '' ? 1 : (int) $shelfCountRaw;
            if ($shelfCountRaw !== '' && (! ctype_digit($shelfCountRaw) || $shelfCount < 1)) {
                $errors[] = 'Number of Shelves must be a positive whole number.';
            }

            $binCount = $binCountRaw === '' ? 1 : (int) $binCountRaw;
            if ($binCountRaw !== '' && (! ctype_digit($binCountRaw) || $binCount < 1)) {
                $errors[] = 'Number of Bins must be a positive whole number.';
            }

            $maximumCapacity = null;
            if ($maxCapacityRaw !== '') {
                if (! is_numeric($maxCapacityRaw) || (float) $maxCapacityRaw <= 0) {
                    $errors[] = 'Maximum Capacity must be a positive number.';
                } else {
                    $maximumCapacity = (float) $maxCapacityRaw;
                }
            }

            if ($capacityTracking && ($maximumCapacity === null || $maximumCapacity <= 0)) {
                $errors[] = 'Maximum Capacity is required and must be positive when Capacity Tracking is enabled.';
            }

            $capacityUnit = null;
            if ($capacityUnitCode !== '') {
                $capacityUnit = $unitsByCode->get($capacityUnitCode);
                if ($capacityUnit === null) {
                    $errors[] = "Capacity Unit Code {$capacityUnitCode} not found.";
                }
            } elseif ($maximumCapacity !== null) {
                $errors[] = 'Capacity Unit Code is required when Maximum Capacity is provided.';
            }

            $maxWeightPerShelf = null;
            if ($maxWeightRaw !== '') {
                if (! is_numeric($maxWeightRaw) || (float) $maxWeightRaw <= 0) {
                    $errors[] = 'Max Weight Per Shelf must be a positive number.';
                } else {
                    $maxWeightPerShelf = (float) $maxWeightRaw;
                }
            }

            if (! in_array($status, ['active', 'inactive'], true)) {
                $errors[] = 'Status must be active or inactive.';
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
                $validPayloads[] = [
                    'rack_code' => $rackCode,
                    'rack_name' => $rackName,
                    'warehouse_id' => $warehouse->id,
                    'master_storage_location_id' => $location->id,
                    'rack_type' => $rackType->value,
                    'description' => $description !== '' ? $description : null,
                    'zone_code' => $zoneCode !== '' ? $zoneCode : null,
                    'aisle' => $aisle !== '' ? $aisle : null,
                    'row' => $rowVal !== '' ? $rowVal : null,
                    'rack_number' => $rackNumber !== '' ? $rackNumber : null,
                    'shelf_count' => $shelfCount,
                    'bin_count' => $binCount,
                    'capacity_tracking' => $capacityTracking,
                    'maximum_capacity' => $maximumCapacity,
                    'capacity_unit_id' => $capacityUnit?->id,
                    'max_weight_per_shelf' => $maxWeightPerShelf,
                    'display_order' => $displayOrderRaw !== '' && is_numeric($displayOrderRaw) ? (int) $displayOrderRaw : 0,
                    'remarks' => $remarks !== '' ? $remarks : null,
                    'status' => $status,
                ];
            } else {
                $errorCount++;
            }

            $previewRows[] = [
                'row_number' => $rowNumber,
                'rack_code' => $rackCode !== '' ? $rackCode : '(Auto)',
                'rack_name' => $rackName,
                'warehouse_code' => $warehouseCode,
                'storage_location_code' => $locationCode,
                'rack_type' => $rackType?->label() ?? $rackTypeRaw,
                'status' => $status,
                'valid' => $isValid,
                'errors' => $errors,
            ];
        }

        $token = (string) Str::uuid();
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);
        $stagingPath = self::STAGING_DIR."/{$token}.json";

        $payload = json_encode([
            'actor_id' => $actor->id,
            'expires_at' => $expiresAt->toIso8601String(),
            'rows' => $validPayloads,
        ], JSON_THROW_ON_ERROR);

        if (strlen($payload) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Import payload exceeds maximum allowed size.',
            ]);
        }

        Storage::disk('local')->put($stagingPath, $payload);
        Cache::put($this->cacheKey($token), $stagingPath, $expiresAt);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'summary' => [
                'total_rows' => count($previewRows),
                'valid_rows' => $validCount,
                'error_rows' => $errorCount,
            ],
            'preview_rows' => $previewRows,
        ];
    }

    /**
     * @return array{imported: int}
     */
    public function confirmImport(string $token, User $actor): array
    {
        $stagingPath = Cache::get($this->cacheKey($token));
        if (! is_string($stagingPath) || ! Storage::disk('local')->exists($stagingPath)) {
            throw ValidationException::withMessages([
                'token' => 'Import session expired or is invalid. Please upload the file again.',
            ]);
        }

        $decoded = json_decode((string) Storage::disk('local')->get($stagingPath), true);
        if (! is_array($decoded) || (int) ($decoded['actor_id'] ?? 0) !== $actor->id) {
            throw ValidationException::withMessages([
                'token' => 'You are not authorized to confirm this import session.',
            ]);
        }

        $rows = $decoded['rows'] ?? [];
        if ($rows === []) {
            throw ValidationException::withMessages([
                'token' => 'There are no valid rows to import.',
            ]);
        }

        $imported = 0;
        DB::transaction(function () use ($rows, $actor, &$imported): void {
            foreach ($rows as $row) {
                $this->rackService->create($row, $actor);
                $imported++;
            }
        });

        Storage::disk('local')->delete($stagingPath);
        Cache::forget($this->cacheKey($token));

        return ['imported' => $imported];
    }

    private function cacheKey(string $token): string
    {
        return "rack_import:{$token}";
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function mapHeaders(array $headers): array
    {
        $aliases = [
            'rackcode' => 'rack_code',
            'code' => 'rack_code',
            'rackname' => 'rack_name',
            'name' => 'rack_name',
            'warehousecode' => 'warehouse_code',
            'warehouse' => 'warehouse_code',
            'storagelocationcode' => 'storage_location_code',
            'storagelocation' => 'storage_location_code',
            'locationcode' => 'storage_location_code',
            'racktype' => 'rack_type',
            'type' => 'rack_type',
            'description' => 'description',
            'zone' => 'zone_code',
            'zonecode' => 'zone_code',
            'aisle' => 'aisle',
            'row' => 'row',
            'racknumber' => 'rack_number',
            'numberofshelves' => 'shelf_count',
            'numberofshelveslevels' => 'shelf_count',
            'shelfcount' => 'shelf_count',
            'shelves' => 'shelf_count',
            'numberofbins' => 'bin_count',
            'bincount' => 'bin_count',
            'bins' => 'bin_count',
            'capacitytracking' => 'capacity_tracking',
            'maximumcapacity' => 'maximum_capacity',
            'capacityunitcode' => 'capacity_unit_code',
            'capacityunit' => 'capacity_unit_code',
            'maxweightpershelf' => 'max_weight_per_shelf',
            'maximumweightpershelf' => 'max_weight_per_shelf',
            'displayorder' => 'display_order',
            'remarks' => 'remarks',
            'status' => 'status',
        ];

        $map = [];
        foreach ($headers as $idx => $header) {
            $norm = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $header))) ?? '';
            if (isset($aliases[$norm])) {
                $map[$aliases[$norm]] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param  list<mixed>  $row
     * @param  array<string, int>  $headerMap
     */
    private function cell(array $row, array $headerMap, string $key): mixed
    {
        if (! isset($headerMap[$key])) {
            return '';
        }

        return $row[$headerMap[$key]] ?? '';
    }

    private function parseBool(mixed $val, bool $default): bool
    {
        if ($val === null || $val === '') {
            return $default;
        }
        $str = strtolower(trim((string) $val));
        if (in_array($str, ['1', 'true', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($str, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        return $default;
    }
}
