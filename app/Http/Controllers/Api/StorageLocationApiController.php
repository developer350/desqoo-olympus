<?php

namespace App\Http\Controllers\Api;

use App\Enums\StorageLocationBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorageLocations\BulkStorageLocationActionRequest;
use App\Http\Requests\StorageLocations\ConfirmStorageLocationImportRequest;
use App\Http\Requests\StorageLocations\PreviewStorageLocationImportRequest;
use App\Http\Requests\StorageLocations\StoreStorageLocationRequest;
use App\Http\Requests\StorageLocations\ToggleStorageLocationStatusRequest;
use App\Http\Requests\StorageLocations\UpdateStorageLocationRequest;
use App\Http\Resources\StorageLocationActivityLogResource;
use App\Http\Resources\StorageLocationResource;
use App\Http\Resources\WarehouseRackResource;
use App\Models\StorageLocation;
use App\Services\StorageLocationImportExportService;
use App\Services\StorageLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StorageLocationApiController extends Controller
{
    public function __construct(
        private readonly StorageLocationService $storageLocationService,
        private readonly StorageLocationImportExportService $importExportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StorageLocation::class);

        $filters = $this->importExportService->extractFilters($request, true);

        $query = StorageLocation::query()
            ->with(['warehouse', 'parent', 'capacityUnit'])
            ->withCount(['racks', 'children']);

        $this->importExportService->applyFilters($query, $filters);

        $locations = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return response()->json([
            'data' => StorageLocationResource::collection($locations->items())->resolve($request),
            'meta' => [
                'current_page' => $locations->currentPage(),
                'last_page' => $locations->lastPage(),
                'per_page' => $locations->perPage(),
                'total' => $locations->total(),
            ],
            'summary' => $this->storageLocationService->getSummaryCounts(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StorageLocation::class);

        $warehouseId = $request->query('warehouse_id');
        $operation = $request->query('operation');

        $query = StorageLocation::query()
            ->active()
            ->with(['warehouse'])
            ->when(
                $warehouseId !== null && is_numeric($warehouseId),
                fn ($q) => $q->where('warehouse_id', (int) $warehouseId),
            );

        if (is_string($operation) && in_array($operation, [
            'allow_stock_receipt',
            'allow_stock_issue',
            'allow_stock_transfer',
            'allow_production_issue',
            'allow_finished_goods',
        ], true)) {
            $query->where($operation, true);
        }

        $items = $query
            ->orderBy('display_order')
            ->orderBy('location_name')
            ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'location_type', 'zone_code']);

        return response()->json([
            'data' => $items,
        ]);
    }

    public function parents(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StorageLocation::class);

        $warehouseId = $request->query('warehouse_id');
        $excludeId = $request->query('exclude_id');

        $query = StorageLocation::query()
            ->when(
                $warehouseId !== null && is_numeric($warehouseId),
                fn ($q) => $q->where('warehouse_id', (int) $warehouseId),
            );

        if ($excludeId !== null && is_numeric($excludeId)) {
            $self = StorageLocation::query()->find((int) $excludeId);
            if ($self !== null) {
                $excluded = array_merge([$self->id], $this->storageLocationService->getDescendantIds($self));
                $query->whereNotIn('id', $excluded);
            }
        }

        return response()->json([
            'data' => $query
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
        ]);
    }

    public function store(StoreStorageLocationRequest $request): JsonResponse
    {
        $location = $this->storageLocationService->create(
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new StorageLocationResource($location))->resolve($request),
            'message' => 'Storage location created successfully.',
        ], 201);
    }

    public function show(Request $request, StorageLocation $storageLocation): JsonResponse
    {
        Gate::authorize('view', $storageLocation);

        $storageLocation->load(['warehouse', 'parent', 'capacityUnit', 'creator', 'updater'])
            ->loadCount(['racks', 'children']);

        return response()->json([
            'data' => (new StorageLocationResource($storageLocation))->resolve($request),
            'capacity_overview' => $this->storageLocationService->getCapacityOverview($storageLocation),
        ]);
    }

    public function update(UpdateStorageLocationRequest $request, StorageLocation $storageLocation): JsonResponse
    {
        $updated = $this->storageLocationService->update(
            $storageLocation,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new StorageLocationResource($updated))->resolve($request),
            'message' => 'Storage location updated successfully.',
        ]);
    }

    public function destroy(Request $request, StorageLocation $storageLocation): JsonResponse
    {
        Gate::authorize('delete', $storageLocation);

        $this->storageLocationService->delete($storageLocation, $request->user());

        return response()->json([
            'message' => 'Storage location deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleStorageLocationStatusRequest $request, StorageLocation $storageLocation): JsonResponse
    {
        $updated = $this->storageLocationService->toggleStatus(
            $storageLocation,
            $request->validated('status'),
            $request->user(),
        );

        return response()->json([
            'data' => (new StorageLocationResource($updated))->resolve($request),
            'message' => 'Storage location status updated.',
        ]);
    }

    public function bulk(BulkStorageLocationActionRequest $request): JsonResponse
    {
        $action = StorageLocationBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', $request->validated('ids'));

        $result = $this->storageLocationService->bulkAction($action, $ids, $request->user());

        return response()->json($result);
    }

    public function children(Request $request, StorageLocation $storageLocation): JsonResponse
    {
        Gate::authorize('view', $storageLocation);

        $children = $storageLocation->children()
            ->with(['warehouse', 'capacityUnit'])
            ->withCount(['racks', 'children'])
            ->get();

        return response()->json([
            'data' => StorageLocationResource::collection($children)->resolve($request),
        ]);
    }

    public function racks(Request $request, StorageLocation $storageLocation): JsonResponse
    {
        Gate::authorize('view', $storageLocation);

        $racks = $storageLocation->racks()->with('storageLocation')->get();

        return response()->json([
            'data' => WarehouseRackResource::collection($racks)->resolve($request),
        ]);
    }

    public function activityLogs(Request $request, StorageLocation $storageLocation): JsonResponse
    {
        Gate::authorize('view', $storageLocation);

        $logs = $storageLocation->activityLogs()->with('performer')->limit(100)->get();

        return response()->json([
            'data' => StorageLocationActivityLogResource::collection($logs)->resolve($request),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', StorageLocation::class);

        $filters = $this->importExportService->extractFilters($request, true);
        $format = strtolower((string) $request->query('format', 'xlsx'));
        $file = $this->importExportService->createExportFile($filters, $format);

        return response()
            ->download($file['path'], $file['filename'])
            ->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', StorageLocation::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $file = $this->importExportService->createTemplateFile($format);

        return response()
            ->download($file['path'], $file['filename'])
            ->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewStorageLocationImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->previewImport($request->file('file'), $request->user())
        );
    }

    public function importConfirm(ConfirmStorageLocationImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->confirmImport($request->validated('token'), $request->user())
        );
    }
}
