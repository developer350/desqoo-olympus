<?php

namespace App\Http\Controllers;

use App\Enums\UnitBulkAction;
use App\Http\Requests\Units\BulkUnitActionRequest;
use App\Http\Requests\Units\ConfirmUnitImportRequest;
use App\Http\Requests\Units\PreviewUnitImportRequest;
use App\Http\Requests\Units\StoreUnitRequest;
use App\Http\Requests\Units\ToggleUnitStatusRequest;
use App\Http\Requests\Units\UpdateUnitRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Services\UnitImportExportService;
use App\Services\UnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UnitController extends Controller
{
    public function __construct(
        private readonly UnitService $unitService,
        private readonly UnitImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Unit::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = Unit::query()
            ->with(['baseUnit', 'creator', 'updater'])
            ->withCount(['derivedUnits', 'itemCategories']);

        $this->importExportService->applyFilters($query, $filters);

        $units = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/Units/Index', [
            'units' => UnitResource::collection($units),
            'filters' => $filters,
            'summary' => $this->unitService->getSummaryCounts(),
            'baseUnitOptions' => $this->unitService->getAvailableBaseUnits(),
            'nextCodePreview' => $this->unitService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', Unit::class) ?? false,
                'import' => $actor?->can('import', Unit::class) ?? false,
                'export' => $actor?->can('export', Unit::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Unit::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/Units/Create', [
            'nextCodePreview' => $this->unitService->previewNextCode(),
            'baseUnitOptions' => $this->unitService->getAvailableBaseUnits(),
        ]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse
    {
        $unit = $this->unitService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Unit \"{$unit->unit_name}\" ({$unit->unit_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()
                    ->back()
                    ->with('success', $message);
            }

            return redirect()
                ->route('masters.units.create')
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()
                ->back()
                ->with('success', $message);
        }

        return redirect()
            ->route('masters.units.index')
            ->with('success', $message);
    }

    public function show(Request $request, Unit $unit): Response
    {
        Gate::authorize('view', $unit);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $unit->load([
            'baseUnit',
            'creator',
            'updater',
            'derivedUnits',
        ])->loadCount(['derivedUnits', 'itemCategories']);

        $actor = $request->user();

        return Inertia::render('Masters/Units/Show', [
            'unit' => (new UnitResource($unit))->resolve($request),
            'derivedUnits' => UnitResource::collection($unit->derivedUnits)->resolve($request),
            'can' => [
                'create' => $actor?->can('create', Unit::class) ?? false,
                'update' => $actor?->can('update', $unit) ?? false,
                'delete' => $actor?->can('delete', $unit) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $unit) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, Unit $unit): Response
    {
        Gate::authorize('update', $unit);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $unit->load(['baseUnit', 'creator', 'updater'])
            ->loadCount(['derivedUnits', 'itemCategories']);

        return Inertia::render('Masters/Units/Edit', [
            'unit' => (new UnitResource($unit))->resolve($request),
            'baseUnitOptions' => $this->unitService->getAvailableBaseUnits($unit->id),
        ]);
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse
    {
        $updated = $this->unitService->update(
            $unit,
            $request->validated(),
            $request->user(),
        );

        $message = "Unit \"{$updated->unit_name}\" updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()
                ->back()
                ->with('success', $message);
        }

        return redirect()
            ->route('masters.units.index')
            ->with('success', $message);
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        Gate::authorize('delete', $unit);

        try {
            $id = $unit->id;
            $name = $unit->unit_name;
            $this->unitService->delete($unit);

            if (preg_match('#/masters/units/'.$id.'(?:/|$)#', url()->previous()) === 1) {
                return redirect()
                    ->route('masters.units.index')
                    ->with('success', "Unit \"{$name}\" deleted successfully.");
            }

            return redirect()
                ->back()
                ->with('success', "Unit \"{$name}\" deleted successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to delete unit.';

            return redirect()
                ->back()
                ->with('error', $message);
        }
    }

    public function toggleStatus(ToggleUnitStatusRequest $request, Unit $unit): RedirectResponse
    {
        $updated = $this->unitService->toggleStatus(
            $unit,
            $request->validated('status'),
            $request->user(),
        );

        $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

        return redirect()
            ->back()
            ->with('success', "Unit \"{$updated->unit_name}\" {$verb} successfully.");
    }

    public function bulk(BulkUnitActionRequest $request): RedirectResponse
    {
        $action = UnitBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->unitService->bulkAction($action, $ids, $request->user());

        return redirect()
            ->back()
            ->with($result['tone'], $result['message']);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        $rawCode = $request->query('code', '');
        $code = strtoupper(trim(is_string($rawCode) ? $rawCode : ''));
        $rawIgnoreId = $request->query('ignore_id');
        $ignoreId = is_string($rawIgnoreId) && ctype_digit($rawIgnoreId) ? (int) $rawIgnoreId : null;

        if ($code === '') {
            return response()->json(['exists' => false, 'message' => null]);
        }

        if (preg_match('/^UOM-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000)) {
            return response()->json([
                'exists' => true,
                'message' => 'The UOM- numeric suffix must be less than 90000000.',
            ]);
        }

        $exists = Unit::query()
            ->where('unit_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'This unit code is already in use.' : null,
        ]);
    }

    public function checkSymbol(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        $rawSymbol = $request->query('symbol', '');
        $symbol = trim(is_string($rawSymbol) ? $rawSymbol : '');
        $rawIgnoreId = $request->query('ignore_id');
        $ignoreId = is_string($rawIgnoreId) && ctype_digit($rawIgnoreId) ? (int) $rawIgnoreId : null;

        if ($symbol === '') {
            return response()->json(['exists' => false, 'message' => null]);
        }

        $normalized = Unit::normalizeSymbol($symbol);
        $exists = Unit::query()
            ->where('normalized_symbol', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'This unit symbol is already in use.' : null,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', Unit::class);

        $rawFormat = $request->query('format', 'xlsx');
        $format = strtolower(is_string($rawFormat) ? $rawFormat : 'xlsx');
        if (! in_array($format, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages([
                'format' => 'Unsupported export format. Allowed formats: xlsx, csv.',
            ]);
        }
        $filters = $this->importExportService->extractFilters($request, true);

        $result = $this->importExportService->createExportFile($filters, $format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', Unit::class);

        $rawFormat = $request->query('format', 'xlsx');
        $format = strtolower(is_string($rawFormat) ? $rawFormat : 'xlsx');
        if (! in_array($format, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages([
                'format' => 'Unsupported template format. Allowed formats: xlsx, csv.',
            ]);
        }
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewUnitImportRequest $request): JsonResponse
    {
        $preview = $this->importExportService->preview(
            $request->file('file'),
            $request->user(),
        );

        return response()->json($preview);
    }

    public function importConfirm(ConfirmUnitImportRequest $request): JsonResponse
    {
        $summary = $this->importExportService->confirm(
            (string) $request->validated('import_token'),
            $request->user(),
        );

        return response()->json([
            'message' => "{$summary['imported_count']} units imported successfully.",
            ...$summary,
        ]);
    }
}
