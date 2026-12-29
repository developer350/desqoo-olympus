<?php

namespace App\Http\Controllers\Api;

use App\Enums\WarehouseBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouses\BulkWarehouseActionRequest;
use App\Http\Requests\Warehouses\ConfirmWarehouseImportRequest;
use App\Http\Requests\Warehouses\PreviewWarehouseImportRequest;
use App\Http\Requests\Warehouses\StoreRackRequest;
use App\Http\Requests\Warehouses\StoreStorageLocationRequest;
use App\Http\Requests\Warehouses\StoreWarehouseRequest;
use App\Http\Requests\Warehouses\ToggleWarehouseStatusRequest;
use App\Http\Requests\Warehouses\UpdateRackRequest;
use App\Http\Requests\Warehouses\UpdateStorageLocationRequest;
use App\Http\Requests\Warehouses\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseActivityLogResource;
use App\Http\Resources\WarehouseRackResource;
use App\Http\Resources\WarehouseResource;
use App\Http\Resources\WarehouseStorageLocationResource;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\WarehouseStorageLocation;
use App\Services\WarehouseImportExportService;
use App\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseApiController extends Controller
{
    public function __construct(
        private readonly WarehouseService $warehouseService,
        private readonly WarehouseImportExportService $importExportService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Warehouse::class);

        $filters = $this->importExportService->extractFilters($request, true);

        $query = Warehouse::query()
            ->with(['creator', 'updater'])
            ->withCount(['storageLocations', 'racks']);

        $this->importExportService->applyFilters($query, $filters);

        $warehouses = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return WarehouseResource::collection($warehouses);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        $warehouses = Warehouse::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('display_order')
            ->orderBy('warehouse_name')
            ->get([
                'id',
                'warehouse_code',
                'warehouse_name',
                'warehouse_type',
                'is_default',
                'allow_stock_receipt',
                'allow_stock_issue',
                'allow_stock_transfer',
                'allow_production_issue',
                'allow_finished_goods_storage',
                'allow_negative_stock',
                'track_storage_locations',
                'track_rack_shelf_bin',
            ]);

        return response()->json(['data' => $warehouses]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $warehouse = $this->warehouseService->create(
            $request->validated(),
            $request->user(),
        );

        return (new WarehouseResource($warehouse))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Warehouse $warehouse): WarehouseResource
    {
        Gate::authorize('view', $warehouse);

        $warehouse->load(['creator', 'updater', 'storageLocations', 'racks'])
            ->loadCount(['storageLocations', 'racks']);

        return new WarehouseResource($warehouse);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): WarehouseResource
    {
        $updated = $this->warehouseService->update(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        return new WarehouseResource($updated);
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        Gate::authorize('delete', $warehouse);

        $this->warehouseService->delete($warehouse);

        return response()->json(['message' => 'Warehouse deleted successfully.']);
    }

    public function toggleStatus(ToggleWarehouseStatusRequest $request, Warehouse $warehouse): WarehouseResource
    {
        $updated = $this->warehouseService->toggleStatus(
            $warehouse,
            $request->validated('status'),
            $request->user(),
        );

        return new WarehouseResource($updated);
    }

    public function bulk(BulkWarehouseActionRequest $request): JsonResponse
    {
        $action = WarehouseBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->warehouseService->bulkAction($action, $ids, $request->user());

        return response()->json($result);
    }

    public function storageLocations(Warehouse $warehouse): AnonymousResourceCollection
    {
        Gate::authorize('view', $warehouse);

        $locations = $warehouse->storageLocations()->withCount('racks')->get();

        return WarehouseStorageLocationResource::collection($locations);
    }

    public function storeStorageLocation(StoreStorageLocationRequest $request, Warehouse $warehouse): JsonResponse
    {
        $location = $this->warehouseService->createStorageLocation(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        return (new WarehouseStorageLocationResource($location))
            ->response()
            ->setStatusCode(201);
    }

    public function updateStorageLocation(
        UpdateStorageLocationRequest $request,
        Warehouse $warehouse,
        WarehouseStorageLocation $storageLocation,
    ): WarehouseStorageLocationResource {
        $updated = $this->warehouseService->updateStorageLocation(
            $warehouse,
            $storageLocation,
            $request->validated(),
            $request->user(),
        );

        return new WarehouseStorageLocationResource($updated);
    }

    public function destroyStorageLocation(
        Request $request,
        Warehouse $warehouse,
        WarehouseStorageLocation $storageLocation,
    ): JsonResponse {
        Gate::authorize('update', $warehouse);

        $this->warehouseService->deleteStorageLocation($warehouse, $storageLocation, $request->user());

        return response()->json(['message' => 'Storage location deleted successfully.']);
    }

    public function racks(Warehouse $warehouse): AnonymousResourceCollection
    {
        Gate::authorize('view', $warehouse);

        $racks = $warehouse->racks()->with('storageLocation')->get();

        return WarehouseRackResource::collection($racks);
    }

    public function storeRack(StoreRackRequest $request, Warehouse $warehouse): JsonResponse
    {
        $rack = $this->warehouseService->createRack(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        return (new WarehouseRackResource($rack))
            ->response()
            ->setStatusCode(201);
    }

    public function updateRack(
        UpdateRackRequest $request,
        Warehouse $warehouse,
        WarehouseRack $rack,
    ): WarehouseRackResource {
        $updated = $this->warehouseService->updateRack(
            $warehouse,
            $rack,
            $request->validated(),
            $request->user(),
        );

        return new WarehouseRackResource($updated);
    }

    public function destroyRack(
        Request $request,
        Warehouse $warehouse,
        WarehouseRack $rack,
    ): JsonResponse {
        Gate::authorize('update', $warehouse);

        $this->warehouseService->deleteRack($warehouse, $rack, $request->user());

        return response()->json(['message' => 'Rack deleted successfully.']);
    }

    public function activityLogs(Warehouse $warehouse): AnonymousResourceCollection
    {
        Gate::authorize('view', $warehouse);

        $logs = $warehouse->activityLogs()->with('performer')->limit(100)->get();

        return WarehouseActivityLogResource::collection($logs);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', Warehouse::class);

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
        Gate::authorize('import', Warehouse::class);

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

    public function importPreview(PreviewWarehouseImportRequest $request): JsonResponse
    {
        $preview = $this->importExportService->preview(
            $request->file('file'),
            $request->user(),
        );

        return response()->json($preview);
    }

    public function importConfirm(ConfirmWarehouseImportRequest $request): JsonResponse
    {
        $summary = $this->importExportService->confirm(
            (string) $request->validated('import_token'),
            $request->user(),
        );

        return response()->json([
            'message' => "{$summary['imported_count']} warehouses imported successfully.",
            ...$summary,
        ]);
    }
}
