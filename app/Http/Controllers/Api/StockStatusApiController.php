<?php

namespace App\Http\Controllers\Api;

use App\Enums\StockStatusBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockStatuses\BulkStockStatusActionRequest;
use App\Http\Requests\StockStatuses\ConfirmStockStatusImportRequest;
use App\Http\Requests\StockStatuses\PreviewStockStatusImportRequest;
use App\Http\Requests\StockStatuses\StoreStockStatusRequest;
use App\Http\Requests\StockStatuses\ToggleStockStatusStatusRequest;
use App\Http\Requests\StockStatuses\UpdateStockStatusRequest;
use App\Http\Resources\StockStatusActivityLogResource;
use App\Http\Resources\StockStatusResource;
use App\Models\StockStatus;
use App\Services\StockStatusImportExportService;
use App\Services\StockStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockStatusApiController extends Controller
{
    public function __construct(
        private readonly StockStatusService $stockStatusService,
        private readonly StockStatusImportExportService $importExportService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', StockStatus::class);

        $filters = $this->importExportService->extractFilters($request, true);

        $query = StockStatus::query()
            ->with(['creator', 'updater']);

        $this->importExportService->applyFilters($query, $filters);

        $stockStatuses = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return StockStatusResource::collection($stockStatuses);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StockStatus::class);

        $operation = $request->query('operation');

        $query = StockStatus::query()
            ->selectableForTransaction()
            ->orderBy('display_order')
            ->orderBy('status_name');

        if (is_string($operation) && $operation !== '') {
            match ($operation) {
                'production' => $query->where('available_for_production', true),
                'stock_issue' => $query->where('available_for_stock_issue', true),
                'transfer' => $query->where('available_for_transfer', true),
                'dispatch' => $query->where('available_for_dispatch', true),
                'reservation' => $query->where('allow_stock_reservation', true),
                'adjustment' => $query->where('allow_stock_adjustment', true),
                default => null,
            };
        }

        return response()->json([
            'data' => $query->get([
                'id',
                'status_code',
                'status_name',
                'status_color',
                'available_for_production',
                'available_for_stock_issue',
                'available_for_transfer',
                'available_for_dispatch',
                'allow_stock_reservation',
                'requires_quality_inspection',
                'requires_approval_to_release',
                'allow_stock_adjustment',
            ]),
        ]);
    }

    public function store(StoreStockStatusRequest $request): JsonResponse
    {
        $stockStatus = $this->stockStatusService->create(
            $request->validated(),
            $request->user(),
        );

        return (new StockStatusResource($stockStatus))
            ->response()
            ->setStatusCode(201);
    }

    public function show(StockStatus $stockStatus): StockStatusResource
    {
        Gate::authorize('view', $stockStatus);

        $stockStatus->load(['creator', 'updater']);

        return new StockStatusResource($stockStatus);
    }

    public function update(UpdateStockStatusRequest $request, StockStatus $stockStatus): StockStatusResource
    {
        $updated = $this->stockStatusService->update(
            $stockStatus,
            $request->validated(),
            $request->user(),
        );

        return new StockStatusResource($updated);
    }

    public function destroy(Request $request, StockStatus $stockStatus): JsonResponse
    {
        Gate::authorize('delete', $stockStatus);

        $this->stockStatusService->delete($stockStatus, $request->user());

        return response()->json([
            'message' => 'Stock status deleted successfully.',
        ]);
    }

    public function toggleStatus(
        ToggleStockStatusStatusRequest $request,
        StockStatus $stockStatus,
    ): StockStatusResource {
        $updated = $this->stockStatusService->toggleStatus(
            $stockStatus,
            $request->validated('status'),
            $request->user(),
        );

        return new StockStatusResource($updated);
    }

    public function bulk(BulkStockStatusActionRequest $request): JsonResponse
    {
        $action = StockStatusBulkAction::from($request->validated('action'));
        $result = $this->stockStatusService->bulkAction(
            $action,
            $request->validated('ids'),
            $request->user(),
        );

        return response()->json($result);
    }

    public function activityLogs(StockStatus $stockStatus): AnonymousResourceCollection
    {
        Gate::authorize('view', $stockStatus);

        $logs = $stockStatus->activityLogs()
            ->with('performer')
            ->paginate(25);

        return StockStatusActivityLogResource::collection($logs);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', StockStatus::class);

        $filters = $this->importExportService->extractFilters($request);
        $format = (string) $request->query('format', 'xlsx');
        $result = $this->importExportService->export($filters, $format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', StockStatus::class);

        $format = (string) $request->query('format', 'xlsx');
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewStockStatusImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->previewImport($request->file('file'), $request->user())
        );
    }

    public function importConfirm(ConfirmStockStatusImportRequest $request): JsonResponse
    {
        $result = $this->importExportService->confirmImport(
            $request->validated('token'),
            $request->user(),
        );

        return response()->json([
            'message' => "{$result['imported_count']} stock status(es) imported successfully.",
            'imported_count' => $result['imported_count'],
        ]);
    }
}
