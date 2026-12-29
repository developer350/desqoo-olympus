<?php

namespace App\Services;

use App\Enums\WarehouseType;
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

class WarehouseImportExportService
{
    private const HEADERS = [
        'Warehouse Code',
        'Warehouse Name',
        'Warehouse Type',
        'Description',
        'Address Line 1',
        'Address Line 2',
        'Country',
        'State',
        'District',
        'City',
        'PIN Code',
        'Contact Person',
        'Contact Number',
        'Email Address',
        'Allow Stock Receipt',
        'Allow Stock Issue',
        'Allow Stock Transfer',
        'Allow Production Issue',
        'Allow Finished Goods Storage',
        'Allow Negative Stock',
        'Default Warehouse',
        'Track Storage Locations',
        'Track Rack / Shelf / Bin',
        'Display Order',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/warehouses';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'warehouse_code',
        'warehouse_name',
        'warehouse_type',
        'city',
        'status',
        'display_order',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly WarehouseService $warehouseService,
    ) {}

    /**
     * @return array{path: string, filename: string}
     */
    public function createTemplateFile(string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $sampleRows = [
            [
                '',
                'Central Raw Material Store',
                'Raw Material',
                'Primary storage for incoming raw materials (leave Warehouse Code blank to auto-generate)',
                'Plot 42, Industrial Area Phase II',
                'Near Main Gate',
                'India',
                'Maharashtra',
                'Pune',
                'Pune',
                '411019',
                'Ramesh Sharma',
                '+91 98765 43210',
                'rm.store@example.com',
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'No',
                'No',
                'No',
                'Yes',
                'Yes',
                10,
                'Sample warehouse row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "warehouses-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string}
     */
    public function createExportFile(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = Warehouse::query();
        $this->applyFilters($query, $filters);

        $warehouses = $query
            ->orderBy('display_order')
            ->orderBy('warehouse_name')
            ->limit(self::MAX_EXPORT_ROWS + 1)
            ->get();

        if ($warehouses->count() > self::MAX_EXPORT_ROWS) {
            throw ValidationException::withMessages([
                'export' => 'Export exceeds the maximum limit of '.self::MAX_EXPORT_ROWS.' rows. Please narrow your filters.',
            ]);
        }

        $rows = $warehouses->map(static fn (Warehouse $wh): array => [
            $wh->warehouse_code,
            $wh->warehouse_name,
            $wh->warehouse_type?->label() ?? 'General',
            $wh->description ?? '',
            $wh->address_line_1 ?? '',
            $wh->address_line_2 ?? '',
            $wh->country ?? '',
            $wh->state ?? '',
            $wh->district ?? '',
            $wh->city ?? '',
            $wh->pin_code ?? '',
            $wh->contact_person ?? '',
            $wh->contact_number ?? '',
            $wh->email ?? '',
            $wh->allow_stock_receipt ? 'Yes' : 'No',
            $wh->allow_stock_issue ? 'Yes' : 'No',
            $wh->allow_stock_transfer ? 'Yes' : 'No',
            $wh->allow_production_issue ? 'Yes' : 'No',
            $wh->allow_finished_goods_storage ? 'Yes' : 'No',
            $wh->allow_negative_stock ? 'Yes' : 'No',
            $wh->is_default ? 'Yes' : 'No',
            $wh->track_storage_locations ? 'Yes' : 'No',
            $wh->track_rack_shelf_bin ? 'Yes' : 'No',
            $wh->display_order,
            $wh->remarks ?? '',
            $wh->status,
        ])->values()->all();

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Warehouses');

        $timestamp = now()->format('Ymd-His');

        return [
            'path' => $path,
            'filename' => "warehouses-{$timestamp}.{$ext}",
        ];
    }

    /**
     * @return array{
     *     import_token: string,
     *     expires_at: string,
     *     total_rows: int,
     *     valid_count: int,
     *     invalid_count: int,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function preview(UploadedFile $file, User $actor): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');

        try {
            $rawRows = $this->reader->readRows($file->getRealPath(), $ext);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'file' => 'Unable to read the uploaded file. Please ensure it is a valid, uncorrupted XLSX or CSV file within the allowed size and row limits.',
            ]);
        }

        if (count($rawRows) < 2) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file does not contain any data rows.',
            ]);
        }

        $dataRows = array_slice($rawRows, 1);
        if (count($dataRows) > NativeSpreadsheetReader::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file exceeds the maximum allowed limit of '.NativeSpreadsheetReader::MAX_ROWS.' data rows.',
            ]);
        }

        $headerMap = $this->mapHeaders($rawRows[0]);
        if (! isset($headerMap['warehouse_name'])) {
            throw ValidationException::withMessages([
                'file' => 'Missing required column: "Warehouse Name".',
            ]);
        }

        $existingCodes = array_change_key_case(
            Warehouse::query()->pluck('id', 'warehouse_code')->all(),
            CASE_UPPER,
        );
        $existingNames = Warehouse::query()->pluck('id', 'normalized_name')->all();

        $parsedRows = [];
        $validRowsForStaging = [];
        $fileCodes = [];
        $fileNames = [];
        $validCount = 0;
        $invalidCount = 0;
        $defaultCountInBatch = 0;

        foreach ($dataRows as $idx => $row) {
            $rowNumber = $idx + 2;
            $errors = [];

            $code = strtoupper(trim($this->cell($row, $headerMap, 'warehouse_code')));
            $name = trim($this->cell($row, $headerMap, 'warehouse_name'));
            $typeRaw = trim($this->cell($row, $headerMap, 'warehouse_type'));
            $statusRaw = strtolower(trim($this->cell($row, $headerMap, 'status')));
            $status = $statusRaw !== '' ? $statusRaw : 'active';
            $email = trim($this->cell($row, $headerMap, 'email'));

            if ($name === '') {
                $errors[] = 'Warehouse Name is required.';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'Warehouse Name may not exceed 150 characters.';
            } else {
                $normName = Warehouse::normalizeName($name);
                if (isset($existingNames[$normName])) {
                    $errors[] = "Warehouse name \"{$name}\" already exists.";
                } elseif (isset($fileNames[$normName])) {
                    $errors[] = "Duplicate warehouse name \"{$name}\" in import file.";
                }
                $fileNames[$normName] = true;
            }

            if ($code !== '') {
                if (strlen($code) > 30 || preg_match('/^[A-Z0-9][A-Z0-9_-]*$/', $code) !== 1) {
                    $errors[] = 'Warehouse Code format is invalid.';
                } elseif (preg_match('/^WH-(\d+)$/', $code, $m) === 1 && (strlen($m[1]) > 8 || (int) $m[1] >= 90000000)) {
                    $errors[] = 'Warehouse Code WH- numeric suffix must be less than 90000000.';
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = "Warehouse code \"{$code}\" already exists.";
                } elseif (isset($fileCodes[$code])) {
                    $errors[] = "Duplicate warehouse code \"{$code}\" in import file.";
                }
                $fileCodes[$code] = true;
            }

            $warehouseType = $typeRaw === ''
                ? WarehouseType::General
                : WarehouseType::tryFromLabelOrValue($typeRaw);
            if ($warehouseType === null) {
                $errors[] = "Invalid Warehouse Type \"{$typeRaw}\".";
            }

            if (! in_array($status, ['active', 'inactive'], true)) {
                $errors[] = 'Status must be "active" or "inactive".';
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Email Address is not a valid email.';
            }

            $isDefault = $this->parseBool($this->cell($row, $headerMap, 'is_default'), false);
            if ($isDefault && $status !== 'active') {
                $errors[] = 'An inactive warehouse cannot be set as the default warehouse.';
            }
            if ($isDefault) {
                $defaultCountInBatch++;
                if ($defaultCountInBatch > 1) {
                    $errors[] = 'Only one warehouse can be marked as Default Warehouse.';
                }
            }

            $displayOrderRaw = trim($this->cell($row, $headerMap, 'display_order'));
            $displayOrder = 0;
            if ($displayOrderRaw !== '') {
                if (! is_numeric($displayOrderRaw) || (int) $displayOrderRaw < 0 || (int) $displayOrderRaw > 100000) {
                    $errors[] = 'Display Order must be an integer between 0 and 100000.';
                } else {
                    $displayOrder = (int) $displayOrderRaw;
                }
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
                $validRowsForStaging[] = [
                    'warehouse_code' => $code !== '' ? $code : null,
                    'warehouse_name' => $name,
                    'warehouse_type' => ($warehouseType ?? WarehouseType::General)->value,
                    'description' => $this->nullableTrim($this->cell($row, $headerMap, 'description')),
                    'address_line_1' => $this->nullableTrim($this->cell($row, $headerMap, 'address_line_1')),
                    'address_line_2' => $this->nullableTrim($this->cell($row, $headerMap, 'address_line_2')),
                    'country' => $this->nullableTrim($this->cell($row, $headerMap, 'country')),
                    'state' => $this->nullableTrim($this->cell($row, $headerMap, 'state')),
                    'district' => $this->nullableTrim($this->cell($row, $headerMap, 'district')),
                    'city' => $this->nullableTrim($this->cell($row, $headerMap, 'city')),
                    'pin_code' => $this->nullableTrim($this->cell($row, $headerMap, 'pin_code')),
                    'contact_person' => $this->nullableTrim($this->cell($row, $headerMap, 'contact_person')),
                    'contact_number' => $this->nullableTrim($this->cell($row, $headerMap, 'contact_number')),
                    'email' => $email !== '' ? $email : null,
                    'allow_stock_receipt' => $this->parseBool($this->cell($row, $headerMap, 'allow_stock_receipt'), true),
                    'allow_stock_issue' => $this->parseBool($this->cell($row, $headerMap, 'allow_stock_issue'), true),
                    'allow_stock_transfer' => $this->parseBool($this->cell($row, $headerMap, 'allow_stock_transfer'), true),
                    'allow_production_issue' => $this->parseBool($this->cell($row, $headerMap, 'allow_production_issue'), false),
                    'allow_finished_goods_storage' => $this->parseBool($this->cell($row, $headerMap, 'allow_finished_goods_storage'), false),
                    'allow_negative_stock' => $this->parseBool($this->cell($row, $headerMap, 'allow_negative_stock'), false),
                    'is_default' => $isDefault,
                    'track_storage_locations' => $this->parseBool($this->cell($row, $headerMap, 'track_storage_locations'), false),
                    'track_rack_shelf_bin' => $this->parseBool($this->cell($row, $headerMap, 'track_rack_shelf_bin'), false),
                    'display_order' => $displayOrder,
                    'remarks' => $this->nullableTrim($this->cell($row, $headerMap, 'remarks')),
                    'status' => $status,
                ];
            } else {
                $invalidCount++;
            }

            $parsedRows[] = [
                'row_number' => $rowNumber,
                'warehouse_code' => $code !== '' ? $code : '(Auto)',
                'warehouse_name' => $name,
                'warehouse_type' => $warehouseType?->label() ?? $typeRaw,
                'city' => $this->cell($row, $headerMap, 'city'),
                'status' => $status,
                'is_valid' => $isValid,
                'errors' => $errors,
            ];
        }

        $token = Str::random(40);
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);
        $stagingPath = self::STAGING_DIR."/{$token}.json";

        $payload = json_encode([
            'actor_id' => $actor->id,
            'expires_at' => $expiresAt->toIso8601String(),
            'rows' => $validRowsForStaging,
        ], JSON_THROW_ON_ERROR);

        if (strlen($payload) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Staged import payload exceeds the maximum allowed size.',
            ]);
        }

        Storage::disk('local')->put($stagingPath, $payload);
        Cache::put("warehouse_import:{$token}", [
            'actor_id' => $actor->id,
            'path' => $stagingPath,
        ], $expiresAt);

        return [
            'import_token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'total_rows' => count($parsedRows),
            'valid_count' => $validCount,
            'invalid_count' => $invalidCount,
            'rows' => $parsedRows,
        ];
    }

    /**
     * @return array{imported_count: int}
     */
    public function confirm(string $token, User $actor): array
    {
        $cacheKey = "warehouse_import:{$token}";
        $meta = Cache::get($cacheKey);

        if (! is_array($meta) || ($meta['actor_id'] ?? null) !== $actor->id) {
            throw ValidationException::withMessages([
                'import_token' => 'The import session has expired or is invalid. Please upload the file again.',
            ]);
        }

        $path = (string) ($meta['path'] ?? '');
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages([
                'import_token' => 'The staged import data could not be found. Please upload the file again.',
            ]);
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);
        if (! is_array($decoded) || ! isset($decoded['rows']) || ! is_array($decoded['rows'])) {
            throw ValidationException::withMessages([
                'import_token' => 'Invalid staged import data.',
            ]);
        }

        $rows = $decoded['rows'];
        if ($rows === []) {
            throw ValidationException::withMessages([
                'import_token' => 'There are no valid rows to import.',
            ]);
        }

        $importedCount = DB::transaction(function () use ($rows, $actor): int {
            $count = 0;
            foreach ($rows as $row) {
                $this->warehouseService->create($row, $actor, false, 'imported');
                $count++;
            }
            $this->warehouseService->reconcileCodeSequence();

            return $count;
        });

        Storage::disk('local')->delete($path);
        Cache::forget($cacheKey);

        return ['imported_count' => $importedCount];
    }

    /**
     * @return array{
     *     search: string,
     *     warehouse_type: string,
     *     status: string,
     *     sort: string,
     *     direction: string,
     *     per_page: int
     * }
     */
    public function extractFilters(Request $request, bool $forExport = false): array
    {
        $rawSearch = $request->query('search', '');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $rawType = $request->query('warehouse_type', 'all');
        $type = is_string($rawType) && ($rawType === 'all' || WarehouseType::tryFrom($rawType) !== null)
            ? $rawType
            : 'all';

        $rawStatus = $request->query('status', 'all');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'active', 'inactive'], true)
            ? $rawStatus
            : 'all';

        $rawSort = $request->query('sort', 'display_order');
        $sort = is_string($rawSort) && in_array($rawSort, self::SORTABLE_COLUMNS, true)
            ? $rawSort
            : 'display_order';

        $rawDirection = strtolower((string) $request->query('direction', 'asc'));
        $direction = in_array($rawDirection, ['asc', 'desc'], true) ? $rawDirection : 'asc';

        $rawPerPage = $request->query('per_page', 15);
        $perPage = is_numeric($rawPerPage) && in_array((int) $rawPerPage, self::PER_PAGE_OPTIONS, true)
            ? (int) $rawPerPage
            : 15;

        return [
            'search' => $search,
            'warehouse_type' => $type,
            'status' => $status,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<Warehouse>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $pattern = "%{$escaped}%";
            $query->where(function (Builder $sub) use ($pattern): void {
                $sub->where('warehouse_code', 'like', $pattern)
                    ->orWhere('warehouse_name', 'like', $pattern)
                    ->orWhere('city', 'like', $pattern)
                    ->orWhere('state', 'like', $pattern)
                    ->orWhere('contact_person', 'like', $pattern);
            });
        }

        $type = (string) ($filters['warehouse_type'] ?? 'all');
        if ($type !== 'all' && WarehouseType::tryFrom($type) !== null) {
            $query->where('warehouse_type', $type);
        }

        $status = (string) ($filters['status'] ?? 'all');
        if (in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }
    }

    /**
     * @param  list<string>  $headerRow
     * @return array<string, int>
     */
    private function mapHeaders(array $headerRow): array
    {
        $aliases = [
            'warehousecode' => 'warehouse_code',
            'code' => 'warehouse_code',
            'warehousename' => 'warehouse_name',
            'name' => 'warehouse_name',
            'warehousetype' => 'warehouse_type',
            'type' => 'warehouse_type',
            'description' => 'description',
            'addressline1' => 'address_line_1',
            'address1' => 'address_line_1',
            'addressline2' => 'address_line_2',
            'address2' => 'address_line_2',
            'country' => 'country',
            'state' => 'state',
            'district' => 'district',
            'city' => 'city',
            'pincode' => 'pin_code',
            'postalcode' => 'pin_code',
            'zip' => 'pin_code',
            'contactperson' => 'contact_person',
            'contactnumber' => 'contact_number',
            'phone' => 'contact_number',
            'emailaddress' => 'email',
            'email' => 'email',
            'allowstockreceipt' => 'allow_stock_receipt',
            'allowstockissue' => 'allow_stock_issue',
            'allowstocktransfer' => 'allow_stock_transfer',
            'allowproductionissue' => 'allow_production_issue',
            'allowfinishedgoodsstorage' => 'allow_finished_goods_storage',
            'allownegativestock' => 'allow_negative_stock',
            'defaultwarehouse' => 'is_default',
            'isdefault' => 'is_default',
            'trackstoragelocations' => 'track_storage_locations',
            'trackrackshelfbin' => 'track_rack_shelf_bin',
            'displayorder' => 'display_order',
            'remarks' => 'remarks',
            'status' => 'status',
        ];

        $map = [];
        foreach ($headerRow as $idx => $cell) {
            $normalized = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', (string) $cell));
            if (isset($aliases[$normalized])) {
                $map[$aliases[$normalized]] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int>  $headerMap
     */
    private function cell(array $row, array $headerMap, string $key): string
    {
        if (! isset($headerMap[$key])) {
            return '';
        }

        return (string) ($row[$headerMap[$key]] ?? '');
    }

    private function parseBool(string $value, bool $default): bool
    {
        $trimmed = strtolower(trim($value));
        if ($trimmed === '') {
            return $default;
        }

        return in_array($trimmed, ['1', 'true', 'yes', 'y', 'on'], true);
    }

    private function nullableTrim(string $value): ?string
    {
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
