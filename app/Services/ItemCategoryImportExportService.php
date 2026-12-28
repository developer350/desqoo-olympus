<?php

namespace App\Services;

use App\Enums\ItemType;
use App\Http\Resources\ItemCategoryResource;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\Spreadsheet\NativeSpreadsheetReader;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ItemCategoryImportExportService
{
    private const HEADERS = [
        'Category Code',
        'Category Name',
        'Description',
        'Default Item Type',
        'Track Inventory',
        'Allow Batch Tracking',
        'Allow Serial Tracking',
        'Allow Variants',
        'Display Order',
        'Remarks',
        'Status',
    ];

    private const STAGING_DIR = 'imports/item-categories';

    private const TTL_MINUTES = 15;

    private const SORTABLE_COLUMNS = [
        'category_code',
        'category_name',
        'category_level',
        'default_item_type',
        'status',
        'display_order',
        'created_at',
    ];

    private const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
        private readonly NativeSpreadsheetReader $reader,
        private readonly ItemCategoryService $categoryService,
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
                'Sample Raw Material',
                'Example category (leave Category Code blank to auto-generate)',
                'raw_material',
                'Yes',
                'No',
                'No',
                'No',
                10,
                '',
                'active',
            ],
        ];

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $sampleRows)
            : $this->writer->writeXlsx(self::HEADERS, $sampleRows, 'Template');

        return [
            'path' => $path,
            'filename' => "item-categories-template.{$ext}",
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string}
     */
    public function createExportFile(array $filters, string $format = 'xlsx'): array
    {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';

        $query = ItemCategory::query()->with('parent');
        $this->applyFilters($query, $filters);

        $categories = $query
            ->orderBy('category_level')
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get();

        $rows = $categories->map(static fn (ItemCategory $cat): array => [
            $cat->category_code,
            $cat->category_name,
            $cat->description ?? '',
            $cat->default_item_type?->value ?? '',
            $cat->track_inventory ? 'Yes' : 'No',
            $cat->allow_batch_tracking ? 'Yes' : 'No',
            $cat->allow_serial_tracking ? 'Yes' : 'No',
            $cat->allow_variants ? 'Yes' : 'No',
            $cat->display_order,
            $cat->remarks ?? '',
            $cat->status,
        ])->values()->all();

        $path = $ext === 'csv'
            ? $this->writer->writeCsv(self::HEADERS, $rows)
            : $this->writer->writeXlsx(self::HEADERS, $rows, 'Item Categories');

        $timestamp = now()->format('Ymd-His');

        return [
            'path' => $path,
            'filename' => "item-categories-{$timestamp}.{$ext}",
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
        if (! isset($headerMap['category_name'])) {
            throw ValidationException::withMessages([
                'file' => 'Missing required column: "Category Name".',
            ]);
        }

        $existingCodes = array_change_key_case(
            ItemCategory::withTrashed()
                ->pluck('id', 'category_code')
                ->all(),
            CASE_UPPER,
        );

        $existingActiveCategories = ItemCategory::query()
            ->get(['id', 'category_code', 'parent_id', 'normalized_name', 'category_level', 'status']);

        $activeParentByCode = [];
        $activeParentLevelByCode = [];
        $existingSiblings = [];
        foreach ($existingActiveCategories as $cat) {
            if ($cat->status === 'active') {
                $upperCode = strtoupper($cat->category_code);
                $activeParentByCode[$upperCode] = $cat->id;
                $activeParentLevelByCode[$upperCode] = $cat->category_level;
            }
            $parentKey = $cat->parent_id !== null ? 'id:'.$cat->parent_id : 'root';
            $existingSiblings[$parentKey.'|'.$cat->normalized_name] = true;
        }

        $fileCodes = [];

        // Pre-collect non-empty codes in file for parent-child batch references
        $batchCodeToRow = [];
        $batchCodeToParentCode = [];
        foreach ($dataRows as $idx => $row) {
            $code = strtoupper(trim($this->cell($row, $headerMap, 'category_code')));
            $pCode = strtoupper(trim($this->cell($row, $headerMap, 'parent_code')));
            if ($code !== '' && ! isset($batchCodeToRow[$code])) {
                $batchCodeToRow[$code] = $idx + 2;
                if ($pCode !== '') {
                    $batchCodeToParentCode[$code] = $pCode;
                }
            }
        }

        $parsedRows = [];
        $seenBatchSiblings = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($dataRows as $idx => $row) {
            $rowNumber = $idx + 2;
            $errors = [];

            $code = strtoupper(trim($this->cell($row, $headerMap, 'category_code')));
            $name = trim($this->cell($row, $headerMap, 'category_name'));
            $parentCode = strtoupper(trim($this->cell($row, $headerMap, 'parent_code')));
            $description = trim($this->cell($row, $headerMap, 'description'));
            $itemTypeRaw = trim($this->cell($row, $headerMap, 'default_item_type'));
            $trackInvRaw = $this->cell($row, $headerMap, 'track_inventory');
            $batchRaw = $this->cell($row, $headerMap, 'allow_batch_tracking');
            $serialRaw = $this->cell($row, $headerMap, 'allow_serial_tracking');
            $variantsRaw = $this->cell($row, $headerMap, 'allow_variants');
            $displayOrderRaw = trim($this->cell($row, $headerMap, 'display_order'));
            $remarks = trim($this->cell($row, $headerMap, 'remarks'));
            $statusRaw = strtolower(trim($this->cell($row, $headerMap, 'status')));

            if ($name === '') {
                $errors[] = 'Category Name is required.';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'Category Name must not exceed 150 characters.';
            }

            if ($code !== '') {
                if (mb_strlen($code) > 30) {
                    $errors[] = 'Category Code must not exceed 30 characters.';
                } elseif (preg_match('/^[A-Za-z0-9_-]+$/', $code) !== 1) {
                    $errors[] = 'Category Code may only contain letters, numbers, underscores, and hyphens.';
                } elseif (preg_match('/^CAT-(\d+)$/i', $code, $codeMatches) === 1 && (strlen($codeMatches[1]) > 8 || (int) $codeMatches[1] >= 90000000)) {
                    $errors[] = 'Category Code CAT- numeric suffix must be less than 90000000.';
                } elseif (isset($existingCodes[$code])) {
                    $errors[] = "Category Code '{$code}' already exists.";
                } elseif (isset($fileCodes[$code])) {
                    $errors[] = "Duplicate Category Code '{$code}' in import file.";
                } else {
                    $fileCodes[$code] = true;
                }
            }

            if ($description !== '' && mb_strlen($description) > 2000) {
                $errors[] = 'Description must not exceed 2000 characters.';
            }

            if ($remarks !== '' && mb_strlen($remarks) > 2000) {
                $errors[] = 'Remarks must not exceed 2000 characters.';
            }

            if ($parentCode !== '') {
                if ($code !== '' && $parentCode === $code) {
                    $errors[] = 'A category cannot reference itself as parent.';
                } elseif (! isset($activeParentByCode[$parentCode]) && ! isset($batchCodeToRow[$parentCode])) {
                    $errors[] = "Parent Category Code '{$parentCode}' was not found or is inactive.";
                } else {
                    $depthError = $this->validateBatchParentDepthAndCycle(
                        $code !== '' ? $code : null,
                        $parentCode,
                        $activeParentLevelByCode,
                        $batchCodeToParentCode,
                    );
                    if ($depthError !== null) {
                        $errors[] = $depthError;
                    }
                }
            }

            $itemType = $this->parseItemType($itemTypeRaw);
            if ($itemTypeRaw !== '' && $itemType === null) {
                $errors[] = "Invalid Default Item Type '{$itemTypeRaw}'.";
            }

            $displayOrder = 0;
            if ($displayOrderRaw !== '') {
                if (preg_match('/^\d+$/', $displayOrderRaw) !== 1 || (int) $displayOrderRaw > 999999) {
                    $errors[] = 'Display Order must be an integer between 0 and 999999.';
                } else {
                    $displayOrder = (int) $displayOrderRaw;
                }
            }

            $status = $statusRaw !== '' ? $statusRaw : 'active';
            if (! in_array($status, ['active', 'inactive'], true)) {
                $errors[] = "Status must be 'active' or 'inactive'.";
            }

            $normalizedName = ItemCategory::normalizeName($name);
            if ($name !== '') {
                $parentKey = 'root';
                if ($parentCode !== '') {
                    $parentKey = isset($activeParentByCode[$parentCode])
                        ? 'id:'.$activeParentByCode[$parentCode]
                        : 'code:'.$parentCode;
                }

                $siblingKey = $parentKey.'|'.$normalizedName;
                if (isset($existingSiblings[$siblingKey])) {
                    $errors[] = $parentCode === ''
                        ? 'A category with this name already exists.'
                        : 'A sibling category with this name already exists under the same parent.';
                } elseif (isset($seenBatchSiblings[$siblingKey])) {
                    $errors[] = $parentCode === ''
                        ? 'Duplicate category name in import file.'
                        : 'Duplicate sibling category name under the same parent in import file.';
                } else {
                    $seenBatchSiblings[$siblingKey] = true;
                }
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
            } else {
                $invalidCount++;
            }

            $rowData = [
                'category_code' => $code !== '' ? ($isValid ? $code : mb_substr($code, 0, 60)) : null,
                'category_name' => $isValid ? $name : mb_substr($name, 0, 200),
                'parent_code' => $parentCode !== '' ? ($isValid ? $parentCode : mb_substr($parentCode, 0, 60)) : null,
                'description' => $description !== '' ? ($isValid ? $description : mb_substr($description, 0, 200)) : null,
                'default_item_type' => $itemType,
                'track_inventory' => $this->parseBool($trackInvRaw, true),
                'allow_batch_tracking' => $this->parseBool($batchRaw, false),
                'allow_serial_tracking' => $this->parseBool($serialRaw, false),
                'allow_variants' => $this->parseBool($variantsRaw, false),
                'display_order' => $displayOrder,
                'remarks' => $remarks !== '' ? ($isValid ? $remarks : mb_substr($remarks, 0, 200)) : null,
                'status' => $status,
            ];

            $rowEntry = [
                'row_number' => $rowNumber,
                'valid' => $isValid,
                'errors' => $errors,
                'data' => $rowData,
            ];

            $parsedRows[] = $rowEntry;
            if ($isValid) {
                $stagedRows[] = $rowEntry;
            }
        }

        $token = Str::uuid()->toString();
        $expiresAt = now()->addMinutes(self::TTL_MINUTES)->toIso8601String();

        $stagingPayload = [
            'user_id' => $actor->id,
            'expires_at' => $expiresAt,
            'invalid_count' => $invalidCount,
            'rows' => $stagedRows ?? [],
        ];

        $encodedPayload = json_encode($stagingPayload, JSON_THROW_ON_ERROR);
        if (strlen($encodedPayload) > 15 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'file' => 'Import payload exceeds the maximum allowed staged size.',
            ]);
        }

        $stored = Storage::disk('local')->put(
            $this->stagingPath($token),
            $encodedPayload,
        );

        if ($stored === false) {
            throw new RuntimeException('Failed to persist import staging payload.');
        }

        return [
            'import_token' => $token,
            'expires_at' => $expiresAt,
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
        $lock = Cache::lock("item-category-import:{$token}", 60);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'import_token' => 'This import session is already being processed.',
            ]);
        }

        try {
            $path = $this->stagingPath($token);
            if (! Storage::disk('local')->exists($path)) {
                throw ValidationException::withMessages([
                    'import_token' => 'Import session not found or has expired. Please upload the file again.',
                ]);
            }

            $raw = Storage::disk('local')->get($path);
            $payload = json_decode((string) $raw, true);

            if (! is_array($payload) || (int) ($payload['user_id'] ?? 0) !== $actor->id) {
                throw ValidationException::withMessages([
                    'import_token' => 'You are not authorized to confirm this import session.',
                ]);
            }

            $expiresAt = CarbonImmutable::parse((string) ($payload['expires_at'] ?? '1970-01-01'));
            if (now()->greaterThan($expiresAt)) {
                Storage::disk('local')->delete($path);
                throw ValidationException::withMessages([
                    'import_token' => 'Import preview has expired. Please upload the file again.',
                ]);
            }

            $allRows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];
            $validRows = array_values(array_filter(
                $allRows,
                static fn (array $r): bool => (bool) ($r['valid'] ?? false)
            ));
            $skippedCount = (int) ($payload['invalid_count'] ?? 0) + (count($allRows) - count($validRows));

            if ($validRows === []) {
                throw ValidationException::withMessages([
                    'import_token' => 'There are no valid rows to import.',
                ]);
            }

            foreach ($validRows as $row) {
                $this->assertValidStagedRow($row);
            }

            $sortedRows = $this->topologicalSort($validRows);

            $importedCount = DB::transaction(function () use ($sortedRows, $actor): int {
                $count = 0;
                $createdByCode = [];

                foreach ($sortedRows as $row) {
                    $data = $row['data'];
                    $parentId = null;

                    if (! empty($data['parent_code'])) {
                        $parentCode = strtoupper((string) $data['parent_code']);
                        if (isset($createdByCode[$parentCode])) {
                            $parentId = $createdByCode[$parentCode];
                        } else {
                            $parent = ItemCategory::query()
                                ->where('category_code', $parentCode)
                                ->where('status', 'active')
                                ->first();
                            if ($parent === null) {
                                throw ValidationException::withMessages([
                                    'import_token' => "Row {$row['row_number']}: Parent Category '{$parentCode}' is missing or inactive.",
                                ]);
                            }
                            $parentId = $parent->id;
                        }
                    }

                    $created = $this->categoryService->create([
                        'category_code' => $data['category_code'],
                        'category_name' => $data['category_name'],
                        'parent_id' => $parentId,
                        'description' => $data['description'],
                        'default_item_type' => $data['default_item_type'],
                        'track_inventory' => $data['track_inventory'],
                        'allow_batch_tracking' => $data['allow_batch_tracking'],
                        'allow_serial_tracking' => $data['allow_serial_tracking'],
                        'allow_variants' => $data['allow_variants'],
                        'display_order' => $data['display_order'],
                        'remarks' => $data['remarks'],
                        'status' => $data['status'],
                    ], $actor);

                    $createdByCode[strtoupper($created->category_code)] = $created->id;
                    $count++;
                }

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
     * @param  array<string, int>  $activeParentLevelByCode
     * @param  array<string, string>  $batchCodeToParentCode
     */
    private function validateBatchParentDepthAndCycle(
        ?string $selfCode,
        string $parentCode,
        array $activeParentLevelByCode,
        array $batchCodeToParentCode,
    ): ?string {
        $visited = [];
        if ($selfCode !== null) {
            $visited[$selfCode] = true;
        }

        $depthFromNode = 1; // self
        $cursor = $parentCode;

        while ($cursor !== '') {
            if (isset($visited[$cursor])) {
                return 'Circular parent-child reference detected in import file.';
            }
            $visited[$cursor] = true;

            if (isset($activeParentLevelByCode[$cursor])) {
                $totalLevel = $activeParentLevelByCode[$cursor] + $depthFromNode;
                if ($totalLevel > ItemCategoryService::MAX_DEPTH) {
                    return 'Maximum category hierarchy depth ('.ItemCategoryService::MAX_DEPTH.') exceeded.';
                }

                return null;
            }

            $depthFromNode++;
            if ($depthFromNode > ItemCategoryService::MAX_DEPTH) {
                return 'Maximum category hierarchy depth ('.ItemCategoryService::MAX_DEPTH.') exceeded.';
            }

            $cursor = $batchCodeToParentCode[$cursor] ?? '';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertValidStagedRow(array $row): void
    {
        $rowNumber = (int) ($row['row_number'] ?? 0);
        $data = is_array($row['data'] ?? null) ? $row['data'] : [];

        $code = $data['category_code'] ?? null;
        if ($code !== null && $code !== '') {
            if (! is_string($code) || mb_strlen($code) > 30 || preg_match('/^[A-Za-z0-9_-]+$/', $code) !== 1) {
                throw ValidationException::withMessages([
                    'import_token' => "Row {$rowNumber}: Invalid category code format.",
                ]);
            }
            if (preg_match('/^CAT-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] > ItemCategoryService::MAX_SEQUENCE_NUMBER)) {
                throw ValidationException::withMessages([
                    'import_token' => "Row {$rowNumber}: Category code CAT- numeric suffix exceeds maximum allowed limit.",
                ]);
            }
        }

        $name = $data['category_name'] ?? '';
        if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 150) {
            throw ValidationException::withMessages([
                'import_token' => "Row {$rowNumber}: Invalid category name.",
            ]);
        }

        foreach (['description', 'remarks'] as $textField) {
            $val = $data[$textField] ?? null;
            if ($val !== null && (! is_string($val) || mb_strlen($val) > 2000)) {
                throw ValidationException::withMessages([
                    'import_token' => "Row {$rowNumber}: {$textField} exceeds 2000 characters.",
                ]);
            }
        }

        $displayOrder = $data['display_order'] ?? 0;
        if (! is_int($displayOrder) || $displayOrder < 0 || $displayOrder > 999999) {
            throw ValidationException::withMessages([
                'import_token' => "Row {$rowNumber}: Display order must be between 0 and 999999.",
            ]);
        }
    }

    /**
     * @return array{
     *     search: string,
     *     parent_id: string,
     *     default_item_type: string,
     *     status: string,
     *     sort: string,
     *     direction: string,
     *     per_page: int,
     *     view: string
     * }
     */
    public function extractFilters(Request $request, bool $strictPerPage = false): array
    {
        $rawSearch = $request->query('search', '');
        $search = is_string($rawSearch) ? Str::limit(trim($rawSearch), 100, '') : '';

        $rawParent = $request->query('parent_id', '');
        $parentId = is_string($rawParent) ? $rawParent : (is_numeric($rawParent) ? (string) $rawParent : '');

        $rawItemType = $request->query('default_item_type', '');
        $itemType = is_string($rawItemType) && ItemType::tryFrom($rawItemType) !== null ? $rawItemType : '';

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

        $rawView = $request->query('view', 'table');
        $view = is_string($rawView) && in_array($rawView, ['table', 'tree'], true) ? $rawView : 'table';

        return [
            'search' => $search,
            'parent_id' => $parentId,
            'default_item_type' => $itemType,
            'status' => $status,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $perPage,
            'view' => $view,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function buildTreeData(array $filters, Request $request): array
    {
        $hasFilter = $filters['search'] !== ''
            || $filters['parent_id'] !== ''
            || $filters['default_item_type'] !== ''
            || $filters['status'] !== 'all';

        $all = ItemCategory::query()
            ->with(['parent', 'defaultUnit', 'creator', 'updater'])
            ->withCount(['children', 'activeChildren'])
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get();

        $matchedIds = null;
        if ($hasFilter) {
            $filteredQuery = ItemCategory::query()->select('id');
            $this->applyFilters($filteredQuery, $filters);
            $matchedIds = $filteredQuery->pluck('id')->flip()->all();
        }

        $byParent = $all->groupBy(fn (ItemCategory $c): string => $c->parent_id !== null ? (string) $c->parent_id : 'root');

        $buildBranch = function (string $parentKey) use (&$buildBranch, $byParent, $matchedIds, $request): array {
            /** @var Collection<int, ItemCategory> $nodes */
            $nodes = $byParent->get($parentKey, collect());
            $result = [];

            foreach ($nodes as $node) {
                $children = $buildBranch((string) $node->id);
                if ($matchedIds !== null && ! isset($matchedIds[$node->id]) && $children === []) {
                    continue;
                }

                $resolved = (new ItemCategoryResource($node))->resolve($request);
                $resolved['children'] = $children;
                $result[] = $resolved;
            }

            return $result;
        };

        return $buildBranch('root');
    }

    /**
     * @param  Builder<ItemCategory>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = isset($filters['search']) && is_string($filters['search'])
            ? trim($filters['search'])
            : '';

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->where(function (Builder $sub) use ($escaped): void {
                $sub->whereRaw("category_code LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("category_name LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }

        if (isset($filters['parent_id']) && $filters['parent_id'] !== '' && $filters['parent_id'] !== null) {
            if ($filters['parent_id'] === 'root') {
                $query->whereNull('parent_id');
            } elseif (is_numeric($filters['parent_id'])) {
                $query->where('parent_id', (int) $filters['parent_id']);
            }
        }

        if (isset($filters['default_item_type']) && is_string($filters['default_item_type']) && $filters['default_item_type'] !== '') {
            $itemType = ItemType::tryFrom($filters['default_item_type']);
            if ($itemType !== null) {
                $query->where('default_item_type', $itemType->value);
            }
        }

        if (isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true)) {
            $query->where('status', $filters['status']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function topologicalSort(array $rows): array
    {
        $byCode = [];
        foreach ($rows as $idx => $row) {
            $code = $row['data']['category_code'] ?? null;
            if (is_string($code) && $code !== '') {
                $byCode[strtoupper($code)] = $idx;
            }
        }

        $sorted = [];
        $visited = [];
        $visiting = [];

        $visit = function (int $idx) use (&$visit, &$sorted, &$visited, &$visiting, $rows, $byCode): void {
            if (isset($visited[$idx])) {
                return;
            }
            if (isset($visiting[$idx])) {
                throw ValidationException::withMessages([
                    'import_token' => 'Circular parent-child reference detected in import file.',
                ]);
            }

            $visiting[$idx] = true;
            $parentCode = $rows[$idx]['data']['parent_code'] ?? null;
            if (is_string($parentCode) && $parentCode !== '') {
                $upperParent = strtoupper($parentCode);
                if (isset($byCode[$upperParent])) {
                    $visit($byCode[$upperParent]);
                }
            }

            unset($visiting[$idx]);
            $visited[$idx] = true;
            $sorted[] = $rows[$idx];
        };

        foreach (array_keys($rows) as $idx) {
            $visit($idx);
        }

        return $sorted;
    }

    /**
     * @param  list<string>  $headerRow
     * @return array<string, int>
     */
    private function mapHeaders(array $headerRow): array
    {
        $aliases = [
            'category_code' => 'category_code',
            'code' => 'category_code',
            'category_name' => 'category_name',
            'name' => 'category_name',
            'parent_category_code' => 'parent_code',
            'parent_code' => 'parent_code',
            'parent_category' => 'parent_code',
            'description' => 'description',
            'default_item_type' => 'default_item_type',
            'item_type' => 'default_item_type',
            'track_inventory' => 'track_inventory',
            'allow_batch_tracking' => 'allow_batch_tracking',
            'batch_tracking' => 'allow_batch_tracking',
            'allow_serial_tracking' => 'allow_serial_tracking',
            'serial_tracking' => 'allow_serial_tracking',
            'allow_variants' => 'allow_variants',
            'display_order' => 'display_order',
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

    private function parseItemType(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        $normalized = strtolower(str_replace([' ', '-'], '_', trim($raw)));
        if ($normalized === 'semi_finished') {
            return ItemType::SemiFinished->value;
        }

        $enum = ItemType::tryFrom($normalized);
        if ($enum !== null) {
            return $enum->value;
        }

        foreach (ItemType::cases() as $case) {
            if (strcasecmp($case->label(), trim($raw)) === 0) {
                return $case->value;
            }
        }

        return null;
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
}
