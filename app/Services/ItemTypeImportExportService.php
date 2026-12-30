<?php

namespace App\Services;

use App\Models\ItemType;
use App\Models\User;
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

class ItemTypeImportExportService
{
    private const HEADERS = [
        'Item Type Code',
        'Item Type Name',
        'Description',
        'Status Color',
        'Display Order',
        'Maintain Stock',
        'Allow Purchase',
        'Allow Production',
        'Allow Stock Issue',
        'Allow Stock Transfer',
        'Allow Stock Adjustment',
        'Allow Negative Stock',
        'Track Batch / Lot',
        'Track Serial Number',
        'Can Be Used as BOM Component',
        'Can Be Produced',
        'Can Be Used in Production',
        'Can Be Dispatched',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/item-types';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'item_type_code',
        'item_type_name',
        'display_order',
        'status',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly ItemTypeService $itemTypeService,
    ) {}

    /**
     * @return array{
     *   search: string,
     *   status: string,
     *   maintain_stock: string,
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

        $rawSearch = $request->input('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 150) : '';

        $rawStatus = $request->input('status');
        $status = is_string($rawStatus) ? trim($rawStatus) : '';

        $rawMaintainStock = $request->input('maintain_stock');
        $maintainStock = is_string($rawMaintainStock) ? trim($rawMaintainStock) : '';

        return [
            'search' => $search,
            'status' => $status,
            'maintain_stock' => $maintainStock,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<ItemType>  $query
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
                $q->whereRaw("item_type_code LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("item_type_name LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("description LIKE ? {$escapeClause}", [$like])
                    ->orWhereRaw("remarks LIKE ? {$escapeClause}", [$like]);
            });
        }

        if (in_array(($filters['status'] ?? ''), ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
        }

        $maintainStock = (string) ($filters['maintain_stock'] ?? '');
        if ($maintainStock === 'yes' || $maintainStock === '1' || $maintainStock === 'true') {
            $query->where('maintain_stock', true);
        } elseif ($maintainStock === 'no' || $maintainStock === '0' || $maintainStock === 'false') {
            $query->where('maintain_stock', false);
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
                'Sub-Assembly Material',
                'Leave Item Type Code blank to auto-generate',
                '#3B82F6',
                90,
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'Yes',
                'No',
                'Yes',
                'No',
                'Yes',
                'Yes',
                'Yes',
                'No',
                'Sample item type row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "item-types-import-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, count: int}
     */
    public function export(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = ItemType::query();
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

        $itemTypes = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->get();

        $rows = [];
        foreach ($itemTypes as $item) {
            $rows[] = [
                $item->item_type_code,
                $item->item_type_name,
                $item->description ?? '',
                $item->status_color ?? '#3B82F6',
                $item->display_order,
                $item->maintain_stock ? 'Yes' : 'No',
                $item->allow_purchase ? 'Yes' : 'No',
                $item->allow_production ? 'Yes' : 'No',
                $item->allow_stock_issue ? 'Yes' : 'No',
                $item->allow_stock_transfer ? 'Yes' : 'No',
                $item->allow_stock_adjustment ? 'Yes' : 'No',
                $item->allow_negative_stock ? 'Yes' : 'No',
                $item->track_batch_lot ? 'Yes' : 'No',
                $item->track_serial_number ? 'Yes' : 'No',
                $item->can_be_used_as_bom_component ? 'Yes' : 'No',
                $item->can_be_produced ? 'Yes' : 'No',
                $item->can_be_used_in_production ? 'Yes' : 'No',
                $item->can_be_dispatched ? 'Yes' : 'No',
                $item->remarks ?? '',
                $item->status,
            ];
        }

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Item Types');

        return [
            'path' => $path,
            'filename' => 'item-types-export-'.now()->format('Ymd-His').".{$ext}",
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

        $requiredColumns = ['item_type_name'];
        $missingColumns = array_values(array_diff($requiredColumns, array_values($headerMap)));
        if ($missingColumns !== []) {
            $missingLabels = array_map(
                static fn (string $col): string => match ($col) {
                    'item_type_name' => 'Item Type Name',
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

        $existingCodes = ItemType::query()
            ->pluck('item_type_code')
            ->map(static fn ($c): string => strtoupper(trim((string) $c)))
            ->flip()
            ->all();

        $existingNames = ItemType::query()
            ->pluck('normalized_name')
            ->flip()
            ->all();

        $seenCodes = [];
        $seenNames = [];

        $validRows = [];
        $invalidRows = [];
        $previewRows = [];

        foreach ($rawRows as $index => $rawRow) {
            $rowNumber = $index + 2;
            $row = $this->extractRowData($rawRow, $headerMap);

            $errors = [];

            // Item Type Code (optional; auto-generated if blank)
            $code = strtoupper(trim((string) ($row['item_type_code'] ?? '')));
            $safeCode = $this->truncateForDisplay($code);
            if ($code !== '') {
                if (mb_strlen($code) > 30) {
                    $errors[] = [
                        'column' => 'Item Type Code',
                        'message' => 'Item Type Code must not exceed 30 characters.',
                    ];
                } elseif (preg_match('/^[A-Z0-9_-]+$/', $code) !== 1) {
                    $errors[] = [
                        'column' => 'Item Type Code',
                        'message' => 'Item Type Code may only contain letters, numbers, hyphens, and underscores.',
                    ];
                } elseif (preg_match('/^ITP-(\d+)$/', $code, $m) === 1 && (strlen($m[1]) > 8 || (int) $m[1] >= 90000000)) {
                    $errors[] = [
                        'column' => 'Item Type Code',
                        'message' => 'Manual ITP- numeric suffix must not exceed 8 digits or be 90000000 or greater.',
                    ];
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = [
                        'column' => 'Item Type Code',
                        'message' => "Item Type Code \"{$safeCode}\" already exists in the database.",
                    ];
                } elseif (isset($seenCodes[$code])) {
                    $errors[] = [
                        'column' => 'Item Type Code',
                        'message' => "Duplicate Item Type Code \"{$safeCode}\" within import file (first seen on row {$seenCodes[$code]}).",
                    ];
                } else {
                    $seenCodes[$code] = $rowNumber;
                }
            }

            // Item Type Name (required, unique)
            $name = trim((string) ($row['item_type_name'] ?? ''));
            $safeName = $this->truncateForDisplay($name);
            if ($name === '') {
                $errors[] = [
                    'column' => 'Item Type Name',
                    'message' => 'Item Type Name is required.',
                ];
            } elseif (mb_strlen($name) > 150) {
                $errors[] = [
                    'column' => 'Item Type Name',
                    'message' => 'Item Type Name must not exceed 150 characters.',
                ];
            } else {
                $normalizedName = ItemType::normalizeName($name);
                if (isset($existingNames[$normalizedName])) {
                    $errors[] = [
                        'column' => 'Item Type Name',
                        'message' => "Item Type Name \"{$safeName}\" already exists in the database.",
                    ];
                } elseif (isset($seenNames[$normalizedName])) {
                    $errors[] = [
                        'column' => 'Item Type Name',
                        'message' => "Duplicate Item Type Name \"{$safeName}\" within import file (first seen on row {$seenNames[$normalizedName]}).",
                    ];
                } else {
                    $seenNames[$normalizedName] = $rowNumber;
                }
            }

            // Description & Remarks length limits
            $description = $this->nullIfEmpty($row['description'] ?? null);
            if ($description !== null && mb_strlen($description) > 2000) {
                $errors[] = [
                    'column' => 'Description',
                    'message' => 'Description must not exceed 2000 characters.',
                ];
            }

            $remarks = $this->nullIfEmpty($row['remarks'] ?? null);
            if ($remarks !== null && mb_strlen($remarks) > 2000) {
                $errors[] = [
                    'column' => 'Remarks',
                    'message' => 'Remarks must not exceed 2000 characters.',
                ];
            }

            // Status Color (optional hex)
            $colorInput = trim((string) ($row['status_color'] ?? ''));
            $color = '#3B82F6';
            if ($colorInput !== '') {
                if (preg_match('/^#[0-9A-Fa-f]{6}$/', $colorInput) !== 1) {
                    $safeColor = $this->truncateForDisplay($colorInput);
                    $errors[] = [
                        'column' => 'Status Color',
                        'message' => "Invalid Status Color \"{$safeColor}\". Expected 6-digit hex format like #3B82F6.",
                    ];
                } else {
                    $color = strtoupper($colorInput);
                }
            }

            // Display Order
            $displayOrderRaw = trim((string) ($row['display_order'] ?? ''));
            $displayOrder = 0;
            if ($displayOrderRaw !== '') {
                if (preg_match('/^\d{1,6}\z/', $displayOrderRaw) !== 1) {
                    $errors[] = [
                        'column' => 'Display Order',
                        'message' => 'Display Order must be a non-negative integer between 0 and 999999.',
                    ];
                } else {
                    $displayOrder = (int) $displayOrderRaw;
                }
            }

            // Status (active / inactive)
            $statusInput = strtolower(trim((string) ($row['status'] ?? 'active')));
            if ($statusInput === '') {
                $statusInput = 'active';
            }
            if (! in_array($statusInput, ['active', 'inactive'], true)) {
                $safeStatus = $this->truncateForDisplay($statusInput);
                $errors[] = [
                    'column' => 'Status',
                    'message' => "Invalid Status \"{$safeStatus}\". Expected \"active\" or \"inactive\".",
                ];
            }

            // Booleans
            $boolFields = [
                'maintain_stock' => ['label' => 'Maintain Stock', 'default' => true],
                'allow_purchase' => ['label' => 'Allow Purchase', 'default' => true],
                'allow_production' => ['label' => 'Allow Production', 'default' => false],
                'allow_stock_issue' => ['label' => 'Allow Stock Issue', 'default' => true],
                'allow_stock_transfer' => ['label' => 'Allow Stock Transfer', 'default' => true],
                'allow_stock_adjustment' => ['label' => 'Allow Stock Adjustment', 'default' => true],
                'allow_negative_stock' => ['label' => 'Allow Negative Stock', 'default' => false],
                'track_batch_lot' => ['label' => 'Track Batch / Lot', 'default' => false],
                'track_serial_number' => ['label' => 'Track Serial Number', 'default' => false],
                'can_be_used_as_bom_component' => ['label' => 'Can Be Used as BOM Component', 'default' => false],
                'can_be_produced' => ['label' => 'Can Be Produced', 'default' => false],
                'can_be_used_in_production' => ['label' => 'Can Be Used in Production', 'default' => false],
                'can_be_dispatched' => ['label' => 'Can Be Dispatched', 'default' => false],
            ];
            $parsedBools = [];
            $boolParseFailed = false;
            foreach ($boolFields as $key => $meta) {
                $parsedBool = $this->parseBoolean($row[$key] ?? null, $meta['default']);
                if ($parsedBool === null) {
                    $boolParseFailed = true;
                    $errors[] = [
                        'column' => $meta['label'],
                        'message' => "{$meta['label']} must be Yes/No, True/False, or 1/0.",
                    ];
                } else {
                    $parsedBools[$key] = $parsedBool;
                }
            }

            if (! $boolParseFailed && $name !== '') {
                $configErrors = $this->itemTypeService->validateConfiguration($parsedBools, $name);
                foreach ($configErrors as $field => $message) {
                    $errors[] = [
                        'column' => $boolFields[$field]['label'] ?? $field,
                        'message' => $message,
                    ];
                }
            }

            if ($errors !== []) {
                $invalidRow = [
                    'row' => $rowNumber,
                    'item_type_code' => $code !== '' ? $safeCode : '(Auto)',
                    'item_type_name' => $safeName,
                    'errors' => $errors,
                    'error_summary' => implode(' ', array_map(
                        static fn (array $e): string => "[{$e['column']}] {$e['message']}",
                        $errors,
                    )),
                ];
                $invalidRows[] = $invalidRow;
                if (count($previewRows) < 100) {
                    $previewRows[] = [
                        'row' => $rowNumber,
                        'valid' => false,
                        'item_type_code' => $code !== '' ? $safeCode : '(Auto)',
                        'item_type_name' => $safeName,
                        'status' => $this->truncateForDisplay($statusInput),
                        'errors' => $errors,
                    ];
                }

                continue;
            }

            $normalizedRow = [
                'item_type_code' => $code !== '' ? $code : null,
                'item_type_name' => $name,
                'description' => $description,
                'status_color' => $color,
                'display_order' => $displayOrder,
                'status' => $statusInput,
                'maintain_stock' => $parsedBools['maintain_stock'],
                'allow_purchase' => $parsedBools['allow_purchase'],
                'allow_production' => $parsedBools['allow_production'],
                'allow_stock_issue' => $parsedBools['allow_stock_issue'],
                'allow_stock_transfer' => $parsedBools['allow_stock_transfer'],
                'allow_stock_adjustment' => $parsedBools['allow_stock_adjustment'],
                'allow_negative_stock' => $parsedBools['allow_negative_stock'],
                'track_batch_lot' => $parsedBools['track_batch_lot'],
                'track_serial_number' => $parsedBools['track_serial_number'],
                'can_be_used_as_bom_component' => $parsedBools['can_be_used_as_bom_component'],
                'can_be_produced' => $parsedBools['can_be_produced'],
                'can_be_used_in_production' => $parsedBools['can_be_used_in_production'],
                'can_be_dispatched' => $parsedBools['can_be_dispatched'],
                'remarks' => $remarks,
            ];

            $validRows[] = $normalizedRow;

            if (count($previewRows) < 100) {
                $previewRows[] = [
                    'row' => $rowNumber,
                    'valid' => true,
                    'item_type_code' => $code !== '' ? $code : '(Auto)',
                    'item_type_name' => $name,
                    'status' => $statusInput,
                    'errors' => [],
                ];
            }
        }

        $token = Str::random(40);
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);

        $payload = json_encode([
            'actor_id' => $actor->id,
            'expires_at' => $expiresAt->toIso8601String(),
            'valid_rows' => $validRows,
        ], JSON_THROW_ON_ERROR);

        if (strlen($payload) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Import payload exceeds maximum allowed staging size.',
            ]);
        }

        if (Storage::disk('local')->put($this->stagingPath($token), $payload) === false) {
            throw new RuntimeException('Failed to write import staging file.');
        }

        Cache::put($this->cacheKey($token), $actor->id, $expiresAt);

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
        return Cache::lock('item_type_import_lock_'.$token, 30)->block(5, function () use ($token, $actor): array {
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
                Cache::forget($this->cacheKey($token));
                throw ValidationException::withMessages([
                    'token' => 'Import session has expired. Please upload the file again.',
                ]);
            }

            $validRows = $data['valid_rows'] ?? [];
            if (! is_array($validRows) || $validRows === []) {
                Storage::disk('local')->delete($path);
                Cache::forget($this->cacheKey($token));
                throw ValidationException::withMessages([
                    'token' => 'There are no valid rows to import.',
                ]);
            }

            $importedCount = 0;

            DB::transaction(function () use ($validRows, $actor, &$importedCount): void {
                $this->itemTypeService->reconcileCodeSequence();

                foreach ($validRows as $row) {
                    $this->itemTypeService->create(
                        $row,
                        $actor,
                        reconcileSequence: false,
                        activityAction: 'imported',
                        scanExisting: false,
                    );
                    $importedCount++;
                }

                $this->itemTypeService->reconcileCodeSequence();
            });

            Storage::disk('local')->delete($path);
            Cache::forget($this->cacheKey($token));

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
            'item type code' => 'item_type_code',
            'item_type_code' => 'item_type_code',
            'type code' => 'item_type_code',
            'code' => 'item_type_code',
            'item type name' => 'item_type_name',
            'item_type_name' => 'item_type_name',
            'type name' => 'item_type_name',
            'name' => 'item_type_name',
            'description' => 'description',
            'status color' => 'status_color',
            'status_color' => 'status_color',
            'color' => 'status_color',
            'display order' => 'display_order',
            'display_order' => 'display_order',
            'order' => 'display_order',
            'maintain stock' => 'maintain_stock',
            'maintain_stock' => 'maintain_stock',
            'allow purchase' => 'allow_purchase',
            'allow_purchase' => 'allow_purchase',
            'allow production' => 'allow_production',
            'allow_production' => 'allow_production',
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
            'can be used as bom component' => 'can_be_used_as_bom_component',
            'can_be_used_as_bom_component' => 'can_be_used_as_bom_component',
            'can be produced' => 'can_be_produced',
            'can_be_produced' => 'can_be_produced',
            'can be used in production' => 'can_be_used_in_production',
            'can_be_used_in_production' => 'can_be_used_in_production',
            'can be dispatched' => 'can_be_dispatched',
            'can_be_dispatched' => 'can_be_dispatched',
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

    private function parseBoolean(mixed $value, bool $default = false): ?bool
    {
        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        $str = strtolower(trim((string) $value));
        if ($str === '') {
            return $default;
        }

        if (in_array($str, ['1', 'true', 'yes', 'y'], true)) {
            return true;
        }

        if (in_array($str, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        return null;
    }

    private function truncateForDisplay(string $value, int $limit = 80): string
    {
        return mb_strlen($value) > $limit
            ? mb_substr($value, 0, $limit).'...'
            : $value;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function stagingPath(string $token): string
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            throw new RuntimeException('Invalid staging token.');
        }

        return self::STAGING_DIR.'/'.$token.'.json';
    }

    private function cacheKey(string $token): string
    {
        return 'item_type_import_'.$token;
    }
}
