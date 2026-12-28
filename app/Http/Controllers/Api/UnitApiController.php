<?php

namespace App\Http\Controllers\Api;

use App\Enums\UnitBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Units\BulkUnitActionRequest;
use App\Http\Requests\Units\ConfirmUnitImportRequest;
use App\Http\Requests\Units\ConvertUnitRequest;
use App\Http\Requests\Units\PreviewUnitImportRequest;
use App\Http\Requests\Units\StoreUnitRequest;
use App\Http\Requests\Units\ToggleUnitStatusRequest;
use App\Http\Requests\Units\UpdateUnitRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Services\UnitConversionService;
use App\Services\UnitImportExportService;
use App\Services\UnitService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UnitApiController extends Controller
{
    public function __construct(
        private readonly UnitService $unitService,
        private readonly UnitConversionService $conversionService,
        private readonly UnitImportExportService $importExportService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Unit::class);

        $filters = $this->importExportService->extractFilters($request);

        $query = Unit::query()
            ->with(['baseUnit', 'creator', 'updater'])
            ->withCount(['derivedUnits', 'itemCategories']);

        $this->importExportService->applyFilters($query, $filters);

        $units = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return UnitResource::collection($units);
    }

    public function store(StoreUnitRequest $request): JsonResponse
    {
        $unit = $this->unitService->create(
            $request->validated(),
            $request->user(),
        );

        return (new UnitResource($unit))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Unit $unit): UnitResource
    {
        Gate::authorize('view', $unit);

        $unit->load(['baseUnit', 'creator', 'updater'])
            ->loadCount(['derivedUnits', 'itemCategories']);

        return new UnitResource($unit);
    }

    public function update(UpdateUnitRequest $request, Unit $unit): UnitResource
    {
        $updated = $this->unitService->update(
            $unit,
            $request->validated(),
            $request->user(),
        );

        return new UnitResource($updated);
    }

    public function destroy(Unit $unit): JsonResponse
    {
        Gate::authorize('delete', $unit);

        $this->unitService->delete($unit);

        return response()->json([
            'message' => 'Unit deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleUnitStatusRequest $request, Unit $unit): UnitResource
    {
        $updated = $this->unitService->toggleStatus(
            $unit,
            $request->validated('status'),
            $request->user(),
        );

        return new UnitResource($updated);
    }

    public function bulk(BulkUnitActionRequest $request): JsonResponse
    {
        $action = UnitBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->unitService->bulkAction($action, $ids, $request->user());

        return response()->json($result);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        return response()->json([
            'data' => $this->unitService->getOptions(),
        ]);
    }

    public function baseUnits(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        $rawExclude = $request->query('exclude_id');
        $excludeId = is_string($rawExclude) && ctype_digit($rawExclude) ? (int) $rawExclude : null;

        return response()->json([
            'data' => $this->unitService->getAvailableBaseUnits($excludeId),
        ]);
    }

    public function convert(ConvertUnitRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $fromUnit = Unit::query()->with('baseUnit')->findOrFail((int) $validated['from_unit_id']);
        $toUnit = Unit::query()->with('baseUnit')->findOrFail((int) $validated['to_unit_id']);
        $precision = isset($validated['precision']) ? (int) $validated['precision'] : null;

        try {
            $result = $this->conversionService->convert(
                $validated['quantity'],
                $fromUnit,
                $toUnit,
                $precision,
            );
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => [
                    'conversion' => [$e->getMessage()],
                ],
            ], 422);
        }

        return response()->json([
            'data' => $result,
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
        $filters = $this->importExportService->extractFilters($request);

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
