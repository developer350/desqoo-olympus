<?php

namespace App\Http\Controllers\Api;

use App\Enums\RackBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Racks\BulkRackActionRequest;
use App\Http\Requests\Racks\ConfirmRackImportRequest;
use App\Http\Requests\Racks\PreviewRackImportRequest;
use App\Http\Requests\Racks\StoreRackBinRequest;
use App\Http\Requests\Racks\StoreRackRequest;
use App\Http\Requests\Racks\StoreRackShelfRequest;
use App\Http\Requests\Racks\ToggleRackStatusRequest;
use App\Http\Requests\Racks\UpdateRackBinRequest;
use App\Http\Requests\Racks\UpdateRackRequest;
use App\Http\Requests\Racks\UpdateRackShelfRequest;
use App\Http\Resources\RackActivityLogResource;
use App\Http\Resources\RackBinResource;
use App\Http\Resources\RackResource;
use App\Http\Resources\RackShelfResource;
use App\Models\WarehouseRack;
use App\Models\WarehouseRackBin;
use App\Models\WarehouseRackShelf;
use App\Services\RackImportExportService;
use App\Services\RackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RackApiController extends Controller
{
    public function __construct(
        private readonly RackService $rackService,
        private readonly RackImportExportService $importExportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WarehouseRack::class);

        $filters = $this->importExportService->extractFilters($request, true);

        $query = WarehouseRack::query()
            ->with(['warehouse', 'masterStorageLocation', 'capacityUnit'])
            ->withCount(['shelves', 'bins']);

        $this->importExportService->applyFilters($query, $filters);

        $racks = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return response()->json([
            'data' => RackResource::collection($racks->items())->resolve($request),
            'meta' => [
                'current_page' => $racks->currentPage(),
                'last_page' => $racks->lastPage(),
                'per_page' => $racks->perPage(),
                'total' => $racks->total(),
            ],
            'summary' => $this->rackService->getSummaryCounts(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WarehouseRack::class);

        $warehouseId = $request->query('warehouse_id');
        $storageLocationId = $request->query('storage_location_id');

        $query = WarehouseRack::query()
            ->active()
            ->whereHas('warehouse', fn ($q) => $q->where('status', 'active'))
            ->whereHas('masterStorageLocation', fn ($q) => $q->where('status', 'active'))
            ->when(
                $warehouseId !== null && is_numeric($warehouseId),
                fn ($q) => $q->where('warehouse_id', (int) $warehouseId),
            )
            ->when(
                $storageLocationId !== null && is_numeric($storageLocationId),
                fn ($q) => $q->where('master_storage_location_id', (int) $storageLocationId),
            );

        $items = $query
            ->orderBy('display_order')
            ->orderBy('rack_name')
            ->get(['id', 'warehouse_id', 'master_storage_location_id', 'rack_code', 'rack_name', 'rack_type', 'rack_number', 'zone_code', 'aisle']);

        return response()->json([
            'data' => $items,
        ]);
    }

    public function show(Request $request, WarehouseRack $rack): JsonResponse
    {
        Gate::authorize('view', $rack);

        $rack->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
            ->loadCount(['shelves', 'bins']);

        return response()->json([
            'data' => (new RackResource($rack))->resolve($request),
        ]);
    }

    public function store(StoreRackRequest $request): JsonResponse
    {
        $rack = $this->rackService->create($request->validated(), $request->user());

        return response()->json([
            'message' => "Rack \"{$rack->rack_name}\" created successfully.",
            'data' => (new RackResource($rack))->resolve($request),
        ], 201);
    }

    public function update(UpdateRackRequest $request, WarehouseRack $rack): JsonResponse
    {
        $updated = $this->rackService->update($rack, $request->validated(), $request->user());

        return response()->json([
            'message' => "Rack \"{$updated->rack_name}\" updated successfully.",
            'data' => (new RackResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, WarehouseRack $rack): JsonResponse
    {
        Gate::authorize('delete', $rack);

        $this->rackService->delete($rack, $request->user());

        return response()->json([
            'message' => 'Rack deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleRackStatusRequest $request, WarehouseRack $rack): JsonResponse
    {
        $updated = $this->rackService->toggleStatus(
            $rack,
            (string) $request->validated('status'),
            $request->user(),
        );

        return response()->json([
            'message' => "Rack status changed to {$updated->status}.",
            'data' => (new RackResource($updated))->resolve($request),
        ]);
    }

    public function bulk(BulkRackActionRequest $request): JsonResponse
    {
        $action = RackBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', $request->validated('ids'));

        $result = $this->rackService->bulkAction($action, $ids, $request->user());

        return response()->json($result);
    }

    public function shelves(Request $request, WarehouseRack $rack): JsonResponse
    {
        Gate::authorize('view', $rack);

        $shelves = $rack->shelves()->withCount('bins')->get();

        return response()->json([
            'data' => RackShelfResource::collection($shelves)->resolve($request),
        ]);
    }

    public function storeShelf(StoreRackShelfRequest $request, WarehouseRack $rack): JsonResponse
    {
        $shelf = $this->rackService->addShelf($rack, $request->validated(), $request->user());

        return response()->json([
            'message' => "Shelf \"{$shelf->shelf_name}\" added.",
            'data' => (new RackShelfResource($shelf))->resolve($request),
        ], 201);
    }

    public function updateShelf(UpdateRackShelfRequest $request, WarehouseRack $rack, WarehouseRackShelf $shelf): JsonResponse
    {
        $updated = $this->rackService->updateShelf($rack, $shelf, $request->validated(), $request->user());

        return response()->json([
            'message' => "Shelf \"{$updated->shelf_name}\" updated.",
            'data' => (new RackShelfResource($updated))->resolve($request),
        ]);
    }

    public function destroyShelf(Request $request, WarehouseRack $rack, WarehouseRackShelf $shelf): JsonResponse
    {
        Gate::authorize('update', $rack);

        $this->rackService->deleteShelf($rack, $shelf, $request->user());

        return response()->json([
            'message' => 'Shelf removed successfully.',
        ]);
    }

    public function bins(Request $request, WarehouseRack $rack): JsonResponse
    {
        Gate::authorize('view', $rack);

        $bins = $rack->bins()->with('shelf')->get();

        return response()->json([
            'data' => RackBinResource::collection($bins)->resolve($request),
        ]);
    }

    public function storeBin(StoreRackBinRequest $request, WarehouseRack $rack): JsonResponse
    {
        $bin = $this->rackService->addBin($rack, $request->validated(), $request->user());

        return response()->json([
            'message' => "Bin \"{$bin->bin_name}\" added.",
            'data' => (new RackBinResource($bin))->resolve($request),
        ], 201);
    }

    public function updateBin(UpdateRackBinRequest $request, WarehouseRack $rack, WarehouseRackBin $bin): JsonResponse
    {
        $updated = $this->rackService->updateBin($rack, $bin, $request->validated(), $request->user());

        return response()->json([
            'message' => "Bin \"{$updated->bin_name}\" updated.",
            'data' => (new RackBinResource($updated))->resolve($request),
        ]);
    }

    public function destroyBin(Request $request, WarehouseRack $rack, WarehouseRackBin $bin): JsonResponse
    {
        Gate::authorize('update', $rack);

        $this->rackService->deleteBin($rack, $bin, $request->user());

        return response()->json([
            'message' => 'Bin removed successfully.',
        ]);
    }

    public function activityLogs(Request $request, WarehouseRack $rack): JsonResponse
    {
        Gate::authorize('view', $rack);

        $logs = $rack->activityLogs()->with('performer')->get();

        return response()->json([
            'data' => RackActivityLogResource::collection($logs)->resolve($request),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', WarehouseRack::class);

        $filters = $this->importExportService->extractFilters($request, false);
        $format = (string) $request->query('format', 'xlsx');
        $result = $this->importExportService->createExportFile($filters, $format);

        return response()
            ->download($result['path'], $result['filename'])
            ->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', WarehouseRack::class);

        $format = (string) $request->query('format', 'xlsx');
        $result = $this->importExportService->createTemplateFile($format);

        return response()
            ->download($result['path'], $result['filename'])
            ->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewRackImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->previewImport($request->file('file'), $request->user())
        );
    }

    public function importConfirm(ConfirmRackImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->confirmImport((string) $request->validated('token'), $request->user())
        );
    }
}
