<?php

namespace App\Services;

use App\Models\Unit;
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

class UnitImportExportService
{
    private const HEADERS = [
        'Unit Code',
        'Unit Name',
        'Unit Symbol',
        'Is Base Unit',
        'Base Unit',
        'Conversion Factor',
        'Variable Factor',
        'Allow Decimal Quantity',
        'Decimal Precision',
        'Display Order',
        'Description',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/units';

    private const TTL_MINUTES = 15;

    private const MAX_EXPORT_ROWS = 10000;

    private const MAX_STAGING_JSON_BYTES = 15 * 1024 * 1024;

    private const SORTABLE_COLUMNS = [
        'unit_code',
        'unit_name',
        'unit_symbol',
        'conversion_factor',
        'decimal_precision',
        'status',
        'display_order',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly UnitService $unitService,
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
                'Quintal',
                'qtl',
                'No',
                'UOM-006',
                '100',
                'No',
                'Yes',
                '2',
                95,
                'Sample derived weight unit (1 qtl = 100 kg; leave Unit Code blank to auto-generate)',
                '',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "units-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string}
     */
    public function createExportFile(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = Unit::query()->with('baseUnit');
        $this->applyFilters($query, $filters);

        $units = $query
            ->orderBy('display_order')
            ->orderBy('unit_name')
            ->limit(self::MAX_EXPORT_ROWS + 1)
            ->get();

        if ($units->count() > self::MAX_EXPORT_ROWS) {
            throw ValidationException::withMessages([
                'export' => 'Export exceeds the maximum limit of '.self::MAX_EXPORT_ROWS.' rows. Please narrow your filters.',
            ]);
        }

        $rows = $units->map(static fn (Unit $unit): array => [
            $unit->unit_code,
            $unit->unit_name,
            $unit->unit_symbol,
            $unit->is_base_unit ? 'Yes' : 'No',
            $unit->baseUnit?->unit_code ?? '',
            $unit->conversion_factor,
            $unit->is_variable_factor ? 'Yes' : 'No',
            $unit->allow_decimal_quantity ? 'Yes' : 'No',
            $unit->decimal_precision,
            $unit->display_order,
            $unit->description ?? '',
            $unit->remarks ?? '',
            $unit->status,
        ])->values()->all();

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Units');

        $timestamp = now()->format('Ymd-His');

        return [
            'path' => $path,
            'filename' => "units-{$timestamp}.{$ext}",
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
        foreach (['unit_name', 'unit_symbol'] as $requiredCol) {
            if (! isset($headerMap[$requiredCol])) {
                $label = Str::title(str_replace('_', ' ', $requiredCol));
                throw ValidationException::withMessages([
                    'file' => "Missing required column: \"{$label}\".",
                ]);
            }
        }

        $existingCodes = array_change_key_case(
            Unit::query()->pluck('id', 'unit_code')->all(),
            CASE_UPPER,
        );

        $existingUnits = Unit::query()->get();
        $existingNames = [];
        $existingSymbols = [];
        $existingBaseByCode = [];
        $existingBaseByNormSymbol = [];

        foreach ($existingUnits as $unit) {
            $existingNames[$unit->normalized_name] = true;
            $existingSymbols[$unit->normalized_symbol] = true;
            if ($unit->is_base_unit) {
                if ($unit->status === 'active') {
                    $existingBaseByCode[strtoupper($unit->unit_code)] = $unit;
                    $existingBaseByNormSymbol[$unit->normalized_symbol] = $unit;
                }
            }
        }

        // Validate base unit rows first so derived rows can only reference valid, active in-batch base units.
        $baseRowEntries = [];
        $derivedRowEntries = [];
        foreach ($dataRows as $idx => $row) {
            $isBase = $this->parseBool($this->cell($row, $headerMap, 'is_base_unit'), false);
            if ($isBase) {
                $baseRowEntries[] = ['idx' => $idx, 'row' => $row];
            } else {
                $derivedRowEntries[] = ['idx' => $idx, 'row' => $row];
            }
        }

        $batchBaseUnitsByCode = [];
        $batchBaseUnitsBySymbol = [];
        $parsedRows = [];
        $validRowsForStaging = [];
        $fileCodes = [];
        $fileNames = [];
        $fileSymbols = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach (array_merge($baseRowEntries, $derivedRowEntries) as $entry) {
            $idx = $entry['idx'];
            $row = $entry['row'];
            $rowNumber = $idx + 2;
            $errors = [];

            $code = strtoupper(trim($this->cell($row, $headerMap, 'unit_code')));
            $name = trim($this->cell($row, $headerMap, 'unit_name'));
            $symbol = trim($this->cell($row, $headerMap, 'unit_symbol'));
            $isBaseUnit = $this->parseBool($this->cell($row, $headerMap, 'is_base_unit'), false);
            $baseUnitRef = trim($this->cell($row, $headerMap, 'base_unit'));
            $factorRaw = trim($this->cell($row, $headerMap, 'conversion_factor'));
            $isVariableFactor = $this->parseBool($this->cell($row, $headerMap, 'is_variable_factor'), false);
            $allowDecimal = $this->parseBool($this->cell($row, $headerMap, 'allow_decimal_quantity'), false);
            $precisionRaw = trim($this->cell($row, $headerMap, 'decimal_precision'));
            $displayOrderRaw = trim($this->cell($row, $headerMap, 'display_order'));
            $description = trim($this->cell($row, $headerMap, 'description'));
            $remarks = trim($this->cell($row, $headerMap, 'remarks'));
            $statusRaw = strtolower(trim($this->cell($row, $headerMap, 'status')));

            $normName = Unit::normalizeName($name);
            $normSymbol = Unit::normalizeSymbol($symbol);

            if ($name === '') {
                $errors[] = 'Unit Name is required.';
            } elseif (mb_strlen($name) > 100) {
                $errors[] = 'Unit Name must not exceed 100 characters.';
            } elseif (isset($existingNames[$normName])) {
                $errors[] = "Unit Name '{$name}' already exists.";
            } elseif (isset($fileNames[$normName])) {
                $errors[] = "Duplicate Unit Name '{$name}' in import file.";
            }

            if ($symbol === '') {
                $errors[] = 'Unit Symbol is required.';
            } elseif (mb_strlen($symbol) > 20) {
                $errors[] = 'Unit Symbol must not exceed 20 characters.';
            } elseif (isset($existingSymbols[$normSymbol])) {
                $errors[] = "Unit Symbol '{$symbol}' already exists.";
            } elseif (isset($fileSymbols[$normSymbol])) {
                $errors[] = "Duplicate Unit Symbol '{$symbol}' in import file.";
            }

            if ($code !== '') {
                if (mb_strlen($code) > 30) {
                    $errors[] = 'Unit Code must not exceed 30 characters.';
                } elseif (preg_match('/^[A-Za-z0-9_-]+$/', $code) !== 1) {
                    $errors[] = 'Unit Code may only contain letters, numbers, underscores, and hyphens.';
                } elseif (preg_match('/^UOM-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000)) {
                    $errors[] = 'Unit Code UOM- numeric suffix must be less than 90000000.';
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = "Unit Code '{$code}' already exists.";
                } elseif (isset($fileCodes[$code])) {
                    $errors[] = "Duplicate Unit Code '{$code}' in import file.";
                }
            }

            $resolvedBaseRef = null;
            $factorStr = '1.0000000000';

            if ($isBaseUnit) {
                $isVariableFactor = false;
            } else {
                if ($baseUnitRef === '') {
                    $errors[] = 'Base Unit is required for non-base units.';
                } else {
                    $upperRef = strtoupper($baseUnitRef);
                    $normRef = Unit::normalizeSymbol($baseUnitRef);

                    $matchesCategory = static fn (): bool => true;

                    if (isset($existingBaseByCode[$upperRef]) && $matchesCategory()) {
                        $resolvedBaseRef = $existingBaseByCode[$upperRef]->unit_code;
                    } elseif (isset($existingBaseByNormSymbol[$normRef]) && $matchesCategory()) {
                        $resolvedBaseRef = $existingBaseByNormSymbol[$normRef]->unit_code;
                    } elseif (isset($batchBaseUnitsByCode[$upperRef]) && $matchesCategory()) {
                        $resolvedBaseRef = 'CODE:'.$upperRef;
                    } elseif (isset($batchBaseUnitsBySymbol[$normRef]) && $matchesCategory()) {
                        $resolvedBaseRef = 'SYM:'.$normRef;
                    } else {
                        $errors[] = "Base Unit '{$baseUnitRef}' was not found as an active base unit.";
                    }
                }

                if ($factorRaw === '') {
                    $factorStr = '1.0000000000';
                } elseif (
                    preg_match('/^\d{1,14}(?:\.\d{1,10})?$/', $factorRaw) !== 1
                    || bccomp($factorRaw, '0', 10) <= 0
                    || bccomp($factorRaw, '99999999999999.9999999999', 10) > 0
                ) {
                    $errors[] = 'Conversion Factor must be a positive decimal (up to 14 integer and 10 fractional digits, max 99999999999999.9999999999) without scientific notation.';
                } else {
                    $factorStr = bcadd($factorRaw, '0', 10);
                }
            }

            $decimalPrecision = 0;
            if ($allowDecimal) {
                if ($precisionRaw === '') {
                    $decimalPrecision = 2;
                } elseif (preg_match('/^\d+$/', $precisionRaw) !== 1 || (int) $precisionRaw < 1 || (int) $precisionRaw > 6) {
                    $errors[] = 'Decimal Precision must be an integer between 1 and 6 when decimals are allowed.';
                } else {
                    $decimalPrecision = (int) $precisionRaw;
                }
            }

            $displayOrder = 0;
            if ($displayOrderRaw !== '') {
                if (preg_match('/^\d+$/', $displayOrderRaw) !== 1 || (int) $displayOrderRaw > 999999) {
                    $errors[] = 'Display Order must be an integer between 0 and 999999.';
                } else {
                    $displayOrder = (int) $displayOrderRaw;
                }
            }

            if ($description !== '' && mb_strlen($description) > 2000) {
                $errors[] = 'Description must not exceed 2000 characters.';
            }

            if ($remarks !== '' && mb_strlen($remarks) > 2000) {
                $errors[] = 'Remarks must not exceed 2000 characters.';
            }

            $status = $statusRaw !== '' ? $statusRaw : 'active';
            if (! in_array($status, ['active', 'inactive'], true)) {
                $errors[] = "Status must be 'active' or 'inactive'.";
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
                if ($code !== '') {
                    $fileCodes[$code] = true;
                }
                $fileNames[$normName] = true;
                $fileSymbols[$normSymbol] = true;
                if ($isBaseUnit) {
                    if ($status === 'active') {
                        if ($code !== '') {
                            $batchBaseUnitsByCode[$code] = ['row' => $rowNumber];
                        }
                        if ($normSymbol !== '') {
                            $batchBaseUnitsBySymbol[$normSymbol] = ['row' => $rowNumber];
                        }
                    }
                }
            } else {
                $invalidCount++;
            }

            $rowPayload = [
                'row_number' => $rowNumber,
                'valid' => $isValid,
                'errors' => $errors,
                'data' => [
                    'unit_code' => $code !== '' ? $code : null,
                    'unit_name' => $name,
                    'unit_symbol' => $symbol,
                    'is_base_unit' => $isBaseUnit,
                    'base_unit_ref' => $resolvedBaseRef,
                    'base_unit_label' => $baseUnitRef !== '' ? $baseUnitRef : null,
                    'conversion_factor' => $factorStr,
                    'is_variable_factor' => $isVariableFactor,
                    'allow_decimal_quantity' => $allowDecimal,
                    'decimal_precision' => $decimalPrecision,
                    'display_order' => $displayOrder,
                    'description' => $description !== '' ? $description : null,
                    'remarks' => $remarks !== '' ? $remarks : null,
                    'status' => $status,
                ],
            ];

            if ($isValid) {
                $validRowsForStaging[] = $rowPayload;
                $parsedRows[] = $rowPayload;
            } else {
                $parsedRows[] = [
                    'row_number' => $rowNumber,
                    'valid' => false,
                    'errors' => $errors,
                    'data' => [
                        'unit_code' => $code !== '' ? Str::limit($code, 60, '...') : null,
                        'unit_name' => Str::limit($name, 60, '...'),
                        'unit_symbol' => Str::limit($symbol, 60, '...'),
                        'is_base_unit' => $isBaseUnit,
                        'base_unit_ref' => $resolvedBaseRef,
                        'base_unit_label' => $baseUnitRef !== '' ? Str::limit($baseUnitRef, 60, '...') : null,
                        'conversion_factor' => $factorStr,
                        'is_variable_factor' => $isVariableFactor,
                        'allow_decimal_quantity' => $allowDecimal,
                        'decimal_precision' => $decimalPrecision,
                        'display_order' => $displayOrder,
                        'description' => $description !== '' ? Str::limit($description, 200, '...') : null,
                        'remarks' => $remarks !== '' ? Str::limit($remarks, 200, '...') : null,
                        'status' => $status,
                    ],
                ];
            }
        }

        usort($parsedRows, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);

        $token = Str::uuid()->toString();
        $expiresAt = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);

        $encoded = json_encode([
            'user_id' => $actor->id,
            'expires_at' => $expiresAt->toIso8601String(),
            'total_rows' => count($parsedRows),
            'invalid_count' => $invalidCount,
            'rows' => $validRowsForStaging,
        ], JSON_THROW_ON_ERROR);

        if (strlen($encoded) > self::MAX_STAGING_JSON_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The staged import payload exceeds the maximum allowed size of 15 MB.',
            ]);
        }

        $stored = Storage::disk('local')->put($this->stagingPath($token), $encoded);
        if ($stored === false) {
            throw new RuntimeException('Failed to write import staging file.');
        }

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
     * @return array{imported_count: int, skipped_count: int}
     */
    public function confirm(string $token, User $actor): array
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $token) !== 1) {
            throw ValidationException::withMessages([
                'import_token' => 'Invalid import token.',
            ]);
        }

        $lock = Cache::lock('unit-import:'.$token, 60);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'import_token' => 'This import is already being processed.',
            ]);
        }

        try {
            $path = $this->stagingPath($token);
            if (! Storage::disk('local')->exists($path)) {
                throw ValidationException::withMessages([
                    'import_token' => 'Import session expired or was not found. Please upload the file again.',
                ]);
            }

            $payload = json_decode((string) Storage::disk('local')->get($path), true);
            if (! is_array($payload) || (int) ($payload['user_id'] ?? 0) !== $actor->id) {
                throw ValidationException::withMessages([
                    'import_token' => 'You are not authorized to confirm this import.',
                ]);
            }

            if (CarbonImmutable::parse((string) ($payload['expires_at'] ?? ''))->isPast()) {
                Storage::disk('local')->delete($path);
                throw ValidationException::withMessages([
                    'import_token' => 'Import preview has expired. Please upload the file again.',
                ]);
            }

            $allRows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];
            $validRows = array_values(array_filter($allRows, static fn (mixed $r): bool => is_array($r) && (bool) ($r['valid'] ?? false)));
            $skippedCount = isset($payload['invalid_count'])
                ? max(0, (int) $payload['invalid_count'])
                : max(0, count($allRows) - count($validRows));

            if ($validRows === []) {
                throw ValidationException::withMessages([
                    'import_token' => 'There are no valid rows to import.',
                ]);
            }

            foreach ($validRows as $row) {
                $this->assertValidStagedRow($row);
            }

            // Topological order: base units before derived units.
            usort($validRows, static function (array $a, array $b): int {
                $aBase = (bool) ($a['data']['is_base_unit'] ?? false);
                $bBase = (bool) ($b['data']['is_base_unit'] ?? false);

                return ($bBase <=> $aBase) ?: (($a['row_number'] ?? 0) <=> ($b['row_number'] ?? 0));
            });

            $importedCount = DB::transaction(function () use ($validRows, $actor): int {
                $this->unitService->reconcileCodeSequence();
                $count = 0;
                $createdBaseByCode = [];
                $createdBaseByNormSymbol = [];

                foreach ($validRows as $row) {
                    $data = $row['data'];
                    $baseUnitId = null;

                    if (! $data['is_base_unit']) {
                        $ref = (string) ($data['base_unit_ref'] ?? '');
                        if (str_starts_with($ref, 'CODE:')) {
                            $codeKey = substr($ref, 5);
                            $baseUnitId = $createdBaseByCode[$codeKey] ?? null;
                        } elseif (str_starts_with($ref, 'SYM:')) {
                            $symKey = substr($ref, 4);
                            $baseUnitId = $createdBaseByNormSymbol[$symKey] ?? null;
                        } elseif ($ref !== '') {
                            $base = Unit::query()
                                ->where('unit_code', $ref)
                                ->where('is_base_unit', true)
                                ->first();
                            $baseUnitId = $base?->id;
                        }

                        if ($baseUnitId === null) {
                            throw ValidationException::withMessages([
                                'import_token' => "Row {$row['row_number']}: Base unit could not be resolved.",
                            ]);
                        }
                    }

                    $created = $this->unitService->create([
                        'unit_code' => $data['unit_code'],
                        'unit_name' => $data['unit_name'],
                        'unit_symbol' => $data['unit_symbol'],
                        'is_base_unit' => $data['is_base_unit'],
                        'base_unit_id' => $baseUnitId,
                        'conversion_factor' => $data['conversion_factor'],
                        'is_variable_factor' => $data['is_variable_factor'],
                        'allow_decimal_quantity' => $data['allow_decimal_quantity'],
                        'decimal_precision' => $data['decimal_precision'],
                        'display_order' => $data['display_order'],
                        'description' => $data['description'],
                        'remarks' => $data['remarks'],
                        'status' => $data['status'],
                    ], $actor, false);

                    if ($created->is_base_unit) {
                        $createdBaseByCode[strtoupper($created->unit_code)] = $created->id;
                        $createdBaseByNormSymbol[$created->normalized_symbol] = $created->id;
                    }

                    $count++;
                }

                $this->unitService->reconcileCodeSequence();

                return $count;
            });

            Storage::disk('local')->delete($path);

            return [
                'imported_count' => $importedCount,
                'skipped_count' => $skippedCount,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{
     *     search: string,
     *     unit_category_id: string,
     *     unit_type: string,
     *     status: string,
     *     sort: string,
     *     direction: string,
     *     per_page: int
     * }
     */
    public function extractFilters(Request $request, bool $strictPerPage = false): array
    {
        $rawSearch = $request->query('search', '');
        $search = is_string($rawSearch) ? Str::limit(trim($rawSearch), 100, '') : '';

        $rawType = $request->query('unit_type', 'all');
        $unitType = is_string($rawType) && in_array($rawType, ['all', 'base', 'derived'], true) ? $rawType : 'all';

        $rawStatus = $request->query('status', 'all');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'active', 'inactive'], true) ? $rawStatus : 'all';

        $rawSort = $request->query('sort', 'display_order');
        $sort = is_string($rawSort) && in_array($rawSort, self::SORTABLE_COLUMNS, true) ? $rawSort : 'display_order';

        $rawDirection = $request->query('direction', 'asc');
        $direction = is_string($rawDirection) && strtolower($rawDirection) === 'desc' ? 'desc' : 'asc';

        $rawPerPage = $request->query('per_page', 15);
        if ($strictPerPage) {
            $perPage = is_numeric($rawPerPage) && in_array((int) $rawPerPage, self::PER_PAGE_OPTIONS, true)
                ? (int) $rawPerPage
                : 15;
        } else {
            $perPage = is_numeric($rawPerPage) ? max(1, min(100, (int) $rawPerPage)) : 15;
        }

        return [
            'search' => $search,
            'unit_type' => $unitType,
            'status' => $status,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param  Builder<Unit>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->where(function (Builder $sub) use ($escaped): void {
                $sub->whereRaw("unit_code LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("unit_name LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("unit_symbol LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }

        if (isset($filters['unit_type']) && $filters['unit_type'] === 'base') {
            $query->where('is_base_unit', true);
        } elseif (isset($filters['unit_type']) && $filters['unit_type'] === 'derived') {
            $query->where('is_base_unit', false);
        }

        if (isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
        }
    }

    /**
     * @param  list<string>  $headerRow
     * @return array<string, int>
     */
    private function mapHeaders(array $headerRow): array
    {
        $aliases = [
            'unit_code' => 'unit_code',
            'code' => 'unit_code',
            'unit_name' => 'unit_name',
            'name' => 'unit_name',
            'unit_symbol' => 'unit_symbol',
            'symbol' => 'unit_symbol',
            'unit_category' => 'unit_category',
            'category' => 'unit_category',
            'category_code' => 'unit_category',
            'is_base_unit' => 'is_base_unit',
            'base_unit_flag' => 'is_base_unit',
            'base_unit' => 'base_unit',
            'base_unit_code' => 'base_unit',
            'conversion_factor' => 'conversion_factor',
            'factor' => 'conversion_factor',
            'variable_factor' => 'is_variable_factor',
            'is_variable_factor' => 'is_variable_factor',
            'allow_decimal_quantity' => 'allow_decimal_quantity',
            'allow_decimals' => 'allow_decimal_quantity',
            'decimal_precision' => 'decimal_precision',
            'precision' => 'decimal_precision',
            'display_order' => 'display_order',
            'description' => 'description',
            'remarks' => 'remarks',
            'status' => 'status',
        ];

        $map = [];
        foreach ($headerRow as $index => $header) {
            $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($header)) ?? '');
            $normalized = trim($normalized, '_');
            if (isset($aliases[$normalized])) {
                $map[$aliases[$normalized]] = $index;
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

    private function parseBool(string $raw, bool $default): bool
    {
        $val = strtolower(trim($raw));
        if ($val === '') {
            return $default;
        }

        return in_array($val, ['1', 'true', 'yes', 'y', 'on'], true);
    }

    private function stagingPath(string $token): string
    {
        return self::STAGING_DIR.'/'.basename($token).'.json';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertValidStagedRow(array $row): void
    {
        $data = $row['data'] ?? null;
        if (! is_array($data)) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import data is malformed.',
            ]);
        }

        $unitCode = $data['unit_code'] ?? null;
        if ($unitCode !== null) {
            if (! is_string($unitCode) || mb_strlen($unitCode) > 30 || preg_match('/^[A-Za-z0-9_-]+$/', $unitCode) !== 1) {
                throw ValidationException::withMessages([
                    'import_token' => 'Staged import row contains an invalid unit_code.',
                ]);
            }
        }

        $unitName = $data['unit_name'] ?? null;
        if (! is_string($unitName) || $unitName === '' || mb_strlen($unitName) > 100) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid unit_name.',
            ]);
        }

        $unitSymbol = $data['unit_symbol'] ?? null;
        if (! is_string($unitSymbol) || $unitSymbol === '' || mb_strlen($unitSymbol) > 20) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid unit_symbol.',
            ]);
        }

        $factor = $data['conversion_factor'] ?? null;
        if (
            ! is_string($factor)
            || preg_match('/^\d{1,14}(?:\.\d{1,10})?$/', $factor) !== 1
            || bccomp($factor, '0', 10) <= 0
            || bccomp($factor, '99999999999999.9999999999', 10) > 0
        ) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid conversion_factor.',
            ]);
        }

        $displayOrder = $data['display_order'] ?? null;
        if (! is_int($displayOrder) || $displayOrder < 0 || $displayOrder > 999999) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid display_order.',
            ]);
        }

        $precision = $data['decimal_precision'] ?? null;
        if (! is_int($precision) || $precision < 0 || $precision > 6) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid decimal_precision.',
            ]);
        }

        foreach (['description', 'remarks'] as $textField) {
            $val = $data[$textField] ?? null;
            if ($val !== null && (! is_string($val) || mb_strlen($val) > 2000)) {
                throw ValidationException::withMessages([
                    'import_token' => "Staged import row contains an invalid {$textField}.",
                ]);
            }
        }

        $status = $data['status'] ?? null;
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'import_token' => 'Staged import row contains an invalid status.',
            ]);
        }
    }
}
