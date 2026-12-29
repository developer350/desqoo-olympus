<?php

namespace App\Services;

use App\Models\StockStatus;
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

class StockStatusImportExportService
{
    private const HEADERS = [
        'Status Code',
        'Status Name',
        'Description',
        'Status Color',
        'Display Order',
        'Available for Production',
        'Available for Stock Issue',
        'Available for Transfer',
        'Available for Dispatch',
        'Allow Stock Reservation',
        'Requires Quality Inspection',
        'Requires Approval to Release',
        'Allow Stock Adjustment',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/stock-statuses';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'status_code',
        'status_name',
        'display_order',
        'status',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly StockStatusService $stockStatusService,
    ) {}

    /**
     * @return array{
     *   search: string,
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
            'status' => trim((string) $request->input('status', '')),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<StockStatus>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('status_code', 'like', $like)
                    ->orWhere('status_name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('remarks', 'like', $like);
            });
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
                'Pending Lab Clearance',
                'Leave Status Code blank to auto-generate',
                '#3B82F6',
                25,
                'No',
                'No',
                'Yes',
                'No',
                'No',
                'Yes',
                'Yes',
                'No',
                'Sample stock status row',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "stock-statuses-import-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, count: int}
     */
    public function export(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = StockStatus::query();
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

        $statuses = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->get();

        $rows = [];
        foreach ($statuses as $item) {
            $rows[] = [
                $item->status_code,
                $item->status_name,
                $item->description ?? '',
                $item->status_color ?? '#10B981',
                $item->display_order,
                $item->available_for_production ? 'Yes' : 'No',
                $item->available_for_stock_issue ? 'Yes' : 'No',
                $item->available_for_transfer ? 'Yes' : 'No',
                $item->available_for_dispatch ? 'Yes' : 'No',
                $item->allow_stock_reservation ? 'Yes' : 'No',
                $item->requires_quality_inspection ? 'Yes' : 'No',
                $item->requires_approval_to_release ? 'Yes' : 'No',
                $item->allow_stock_adjustment ? 'Yes' : 'No',
                $item->remarks ?? '',
                $item->status,
            ];
        }

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Stock Statuses');

        return [
            'path' => $path,
            'filename' => 'stock-statuses-export-'.now()->format('Ymd-His').".{$ext}",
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
     *   invalid_rows: list<array<string, mixed>>
     * }
     */
    public function previewImport(UploadedFile $file, User $actor): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'csv');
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

        $requiredColumns = ['status_name'];
        $missingColumns = array_values(array_diff($requiredColumns, array_values($headerMap)));
        if ($missingColumns !== []) {
            $missingLabels = array_map(
                static fn (string $col): string => match ($col) {
                    'status_name' => 'Status Name',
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

        $existingCodes = StockStatus::query()
            ->pluck('status_code')
            ->map(static fn ($c): string => strtoupper(trim((string) $c)))
            ->flip()
            ->all();

        $existingNames = StockStatus::query()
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

            // Status Code (optional; auto-generated if blank)
            $code = strtoupper(trim((string) ($row['status_code'] ?? '')));
            if ($code !== '') {
                if (mb_strlen($code) > 30) {
                    $errors[] = [
                        'column' => 'Status Code',
                        'message' => 'Status Code must not exceed 30 characters.',
                    ];
                } elseif (preg_match('/^[A-Z0-9_-]+$/', $code) !== 1) {
                    $errors[] = [
                        'column' => 'Status Code',
                        'message' => 'Status Code may only contain letters, numbers, hyphens, and underscores.',
                    ];
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = [
                        'column' => 'Status Code',
                        'message' => "Status Code \"{$code}\" already exists in the database.",
                    ];
                } elseif (isset($seenCodes[$code])) {
                    $errors[] = [
                        'column' => 'Status Code',
                        'message' => "Duplicate Status Code \"{$code}\" within import file (first seen on row {$seenCodes[$code]}).",
                    ];
                } else {
                    $seenCodes[$code] = $rowNumber;
                }
            }

            // Status Name (required, unique)
            $name = trim((string) ($row['status_name'] ?? ''));
            if ($name === '') {
                $errors[] = [
                    'column' => 'Status Name',
                    'message' => 'Status Name is required.',
                ];
            } elseif (mb_strlen($name) > 150) {
                $errors[] = [
                    'column' => 'Status Name',
                    'message' => 'Status Name must not exceed 150 characters.',
                ];
            } else {
                $normalizedName = StockStatus::normalizeName($name);
                if (isset($existingNames[$normalizedName])) {
                    $errors[] = [
                        'column' => 'Status Name',
                        'message' => "Status Name \"{$name}\" already exists in the database.",
                    ];
                } elseif (isset($seenNames[$normalizedName])) {
                    $errors[] = [
                        'column' => 'Status Name',
                        'message' => "Duplicate Status Name \"{$name}\" within import file (first seen on row {$seenNames[$normalizedName]}).",
                    ];
                } else {
                    $seenNames[$normalizedName] = $rowNumber;
                }
            }

            // Status Color (optional hex)
            $colorInput = trim((string) ($row['status_color'] ?? ''));
            $color = '#10B981';
            if ($colorInput !== '') {
                if (preg_match('/^#[0-9A-Fa-f]{6}$/', $colorInput) !== 1) {
                    $errors[] = [
                        'column' => 'Status Color',
                        'message' => "Invalid Status Color \"{$colorInput}\". Expected 6-digit hex format like #10B981.",
                    ];
                } else {
                    $color = strtoupper($colorInput);
                }
            }

            // Display Order
            $displayOrderRaw = trim((string) ($row['display_order'] ?? ''));
            $displayOrder = 0;
            if ($displayOrderRaw !== '') {
                if (! is_numeric($displayOrderRaw) || (int) $displayOrderRaw < 0 || (int) $displayOrderRaw > 999999) {
                    $errors[] = [
                        'column' => 'Display Order',
                        'message' => 'Display Order must be a non-negative integer.',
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
                $errors[] = [
                    'column' => 'Status',
                    'message' => "Invalid Status \"{$statusInput}\". Expected \"active\" or \"inactive\".",
                ];
            }

            // Booleans
            $boolFields = [
                'available_for_production' => 'Available for Production',
                'available_for_stock_issue' => 'Available for Stock Issue',
                'available_for_transfer' => 'Available for Transfer',
                'available_for_dispatch' => 'Available for Dispatch',
                'allow_stock_reservation' => 'Allow Stock Reservation',
                'requires_quality_inspection' => 'Requires Quality Inspection',
                'requires_approval_to_release' => 'Requires Approval to Release',
                'allow_stock_adjustment' => 'Allow Stock Adjustment',
            ];
            $parsedBools = [];
            foreach ($boolFields as $key => $label) {
                $parsedBool = $this->parseBoolean($row[$key] ?? null, false);
                if ($parsedBool === null) {
                    $errors[] = [
                        'column' => $label,
                        'message' => "{$label} must be Yes/No, True/False, or 1/0.",
                    ];
                } else {
                    $parsedBools[$key] = $parsedBool;
                }
            }

            if ($errors !== []) {
                $invalidRow = [
                    'row' => $rowNumber,
                    'status_code' => $code !== '' ? $code : '(Auto)',
                    'status_name' => $name,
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
                        'status_code' => $code !== '' ? $code : '(Auto)',
                        'status_name' => $name,
                        'status' => $statusInput,
                        'errors' => $errors,
                    ];
                }

                continue;
            }

            $normalizedRow = [
                'status_code' => $code !== '' ? $code : null,
                'status_name' => $name,
                'description' => $this->nullIfEmpty($row['description'] ?? null),
                'status_color' => $color,
                'display_order' => $displayOrder,
                'status' => $statusInput,
                'available_for_production' => $parsedBools['available_for_production'],
                'available_for_stock_issue' => $parsedBools['available_for_stock_issue'],
                'available_for_transfer' => $parsedBools['available_for_transfer'],
                'available_for_dispatch' => $parsedBools['available_for_dispatch'],
                'allow_stock_reservation' => $parsedBools['allow_stock_reservation'],
                'requires_quality_inspection' => $parsedBools['requires_quality_inspection'],
                'requires_approval_to_release' => $parsedBools['requires_approval_to_release'],
                'allow_stock_adjustment' => $parsedBools['allow_stock_adjustment'],
                'remarks' => $this->nullIfEmpty($row['remarks'] ?? null),
            ];

            $validRows[] = $normalizedRow;

            if (count($previewRows) < 100) {
                $previewRows[] = [
                    'row' => $rowNumber,
                    'valid' => true,
                    'status_code' => $code !== '' ? $code : '(Auto)',
                    'status_name' => $name,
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

        Storage::disk('local')->put($this->stagingPath($token), $payload);
        Cache::put($this->cacheKey($token), $actor->id, $expiresAt);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
            'total_rows' => count($rawRows),
            'valid_count' => count($validRows),
            'invalid_count' => count($invalidRows),
            'preview_rows' => $previewRows,
            'invalid_rows' => $invalidRows,
        ];
    }

    /**
     * @return array{imported_count: int}
     */
    public function confirmImport(string $token, User $actor): array
    {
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
            foreach ($validRows as $row) {
                $this->stockStatusService->create(
                    $row,
                    $actor,
                    reconcileSequence: false,
                    activityAction: 'imported',
                );
                $importedCount++;
            }

            $this->stockStatusService->reconcileCodeSequence();
        });

        Storage::disk('local')->delete($path);
        Cache::forget($this->cacheKey($token));

        return [
            'imported_count' => $importedCount,
        ];
    }

    /**
     * @param  list<string>  $rawHeaders
     * @return array<int, string>
     */
    private function mapHeaders(array $rawHeaders): array
    {
        $aliases = [
            'status code' => 'status_code',
            'status_code' => 'status_code',
            'code' => 'status_code',
            'status name' => 'status_name',
            'status_name' => 'status_name',
            'name' => 'status_name',
            'description' => 'description',
            'status color' => 'status_color',
            'status_color' => 'status_color',
            'color' => 'status_color',
            'display order' => 'display_order',
            'display_order' => 'display_order',
            'order' => 'display_order',
            'available for production' => 'available_for_production',
            'available_for_production' => 'available_for_production',
            'available for stock issue' => 'available_for_stock_issue',
            'available_for_stock_issue' => 'available_for_stock_issue',
            'available for issue' => 'available_for_stock_issue',
            'available for transfer' => 'available_for_transfer',
            'available_for_transfer' => 'available_for_transfer',
            'available for dispatch' => 'available_for_dispatch',
            'available_for_dispatch' => 'available_for_dispatch',
            'allow stock reservation' => 'allow_stock_reservation',
            'allow_stock_reservation' => 'allow_stock_reservation',
            'requires quality inspection' => 'requires_quality_inspection',
            'requires_quality_inspection' => 'requires_quality_inspection',
            'requires approval to release' => 'requires_approval_to_release',
            'requires_approval_to_release' => 'requires_approval_to_release',
            'allow stock adjustment' => 'allow_stock_adjustment',
            'allow_stock_adjustment' => 'allow_stock_adjustment',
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
        return 'stock_status_import_'.$token;
    }
}
