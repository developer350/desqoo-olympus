<?php

namespace App\Http\Controllers;

use App\Enums\RackBulkAction;
use App\Enums\RackType;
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
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\WarehouseRackBin;
use App\Models\WarehouseRackShelf;
use App\Services\RackImportExportService;
use App\Services\RackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RackController extends Controller
{
    public function __construct(
        private readonly RackService $rackService,
        private readonly RackImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', WarehouseRack::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = WarehouseRack::query()
            ->with(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
            ->withCount(['shelves', 'bins']);

        $this->importExportService->applyFilters($query, $filters);

        $racks = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/Racks/Index', [
            'racks' => RackResource::collection($racks),
            'filters' => $filters,
            'summary' => $this->rackService->getSummaryCounts(),
            'rackTypes' => RackType::options(),
            'warehouses' => Warehouse::query()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'storageLocations' => StorageLocation::query()
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'zone_code', 'aisle', 'row', 'status']),
            'zoneOptions' => WarehouseRack::query()
                ->whereNotNull('zone_code')
                ->where('zone_code', '!=', '')
                ->distinct()
                ->orderBy('zone_code')
                ->pluck('zone_code')
                ->values(),
            'units' => Unit::query()
                ->active()
                ->orderBy('unit_name')
                ->get(['id', 'unit_code', 'unit_name', 'unit_symbol']),
            'nextCodePreview' => $this->rackService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', WarehouseRack::class) ?? false,
                'import' => $actor?->can('import', WarehouseRack::class) ?? false,
                'export' => $actor?->can('export', WarehouseRack::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', WarehouseRack::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/Racks/Create', [
            'nextCodePreview' => $this->rackService->previewNextCode(),
            'rackTypes' => RackType::options(),
            'warehouses' => Warehouse::query()
                ->active()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'storageLocations' => StorageLocation::query()
                ->active()
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'zone_code', 'aisle', 'row', 'status']),
            'units' => Unit::query()
                ->active()
                ->orderBy('unit_name')
                ->get(['id', 'unit_code', 'unit_name', 'unit_symbol']),
            'defaultWarehouseId' => $request->query('warehouse_id'),
            'defaultStorageLocationId' => $request->query('storage_location_id'),
        ]);
    }

    public function store(StoreRackRequest $request): RedirectResponse
    {
        $rack = $this->rackService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()->back()->with('success', $message);
            }

            return redirect()
                ->route('masters.racks.create', [
                    'warehouse_id' => $rack->warehouse_id,
                    'storage_location_id' => $rack->master_storage_location_id,
                ])
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.racks.index')
            ->with('success', $message);
    }

    public function show(Request $request, WarehouseRack $rack): Response
    {
        Gate::authorize('view', $rack);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $rack->load([
            'warehouse',
            'masterStorageLocation',
            'capacityUnit',
            'creator',
            'updater',
            'shelves' => fn ($q) => $q->withCount('bins')->orderBy('level_number')->orderBy('display_order')->orderBy('shelf_code'),
            'bins' => fn ($q) => $q->with('shelf')->orderBy('display_order')->orderBy('bin_code'),
            'activityLogs.performer',
        ])->loadCount(['shelves', 'bins']);

        $actor = $request->user();

        return Inertia::render('Masters/Racks/Show', [
            'rack' => (new RackResource($rack))->resolve($request),
            'shelves' => RackShelfResource::collection($rack->shelves)->resolve($request),
            'bins' => RackBinResource::collection($rack->bins)->resolve($request),
            'storedItems' => $this->rackService->getStoredItems($rack),
            'capacityOverview' => $this->rackService->getCapacityOverview($rack),
            'activityLogs' => RackActivityLogResource::collection($rack->activityLogs)->resolve($request),
            'can' => [
                'create' => $actor?->can('create', WarehouseRack::class) ?? false,
                'update' => $actor?->can('update', $rack) ?? false,
                'delete' => $actor?->can('delete', $rack) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $rack) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, WarehouseRack $rack): Response
    {
        Gate::authorize('update', $rack);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $rack->load(['warehouse', 'masterStorageLocation', 'capacityUnit', 'creator', 'updater'])
            ->loadCount(['shelves', 'bins']);

        return Inertia::render('Masters/Racks/Edit', [
            'rack' => (new RackResource($rack))->resolve($request),
            'rackTypes' => RackType::options(),
            'warehouses' => Warehouse::query()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'storageLocations' => StorageLocation::query()
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'zone_code', 'aisle', 'row', 'status']),
            'units' => Unit::query()
                ->active()
                ->orderBy('unit_name')
                ->get(['id', 'unit_code', 'unit_name', 'unit_symbol']),
        ]);
    }

    public function update(UpdateRackRequest $request, WarehouseRack $rack): RedirectResponse
    {
        $updated = $this->rackService->update(
            $rack,
            $request->validated(),
            $request->user(),
        );

        $message = "Rack \"{$updated->rack_name}\" ({$updated->rack_code}) updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.racks.show', $updated)
            ->with('success', $message);
    }

    public function toggleStatus(ToggleRackStatusRequest $request, WarehouseRack $rack): RedirectResponse
    {
        $updated = $this->rackService->toggleStatus(
            $rack,
            (string) $request->validated('status'),
            $request->user(),
        );

        $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

        return redirect()
            ->back()
            ->with('success', "Rack \"{$updated->rack_name}\" {$verb} successfully.");
    }

    public function destroy(Request $request, WarehouseRack $rack): RedirectResponse
    {
        Gate::authorize('delete', $rack);

        $name = $rack->rack_name;
        $code = $rack->rack_code;

        $this->rackService->delete($rack, $request->user());

        return redirect()
            ->route('masters.racks.index')
            ->with('success', "Rack \"{$name}\" ({$code}) deleted successfully.");
    }

    public function bulk(BulkRackActionRequest $request): RedirectResponse
    {
        $action = RackBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', $request->validated('ids'));

        $result = $this->rackService->bulkAction($action, $ids, $request->user());

        $verb = match ($action) {
            RackBulkAction::Activate => 'activated',
            RackBulkAction::Deactivate => 'deactivated',
            RackBulkAction::Delete => 'deleted',
        };

        $message = "{$result['processed']} rack(s) {$verb}.";
        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} skipped.";
        }

        return redirect()->back()->with('success', $message);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WarehouseRack::class);

        $code = (string) $request->query('code', '');
        $ignoreId = $request->query('ignore_id');
        $ignore = is_numeric($ignoreId) ? (int) $ignoreId : null;

        return response()->json([
            'available' => $this->rackService->isCodeAvailable($code, $ignore),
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
        try {
            $preview = $this->importExportService->previewImport(
                $request->file('file'),
                $request->user(),
            );

            return response()->json($preview);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function importConfirm(ConfirmRackImportRequest $request): JsonResponse
    {
        try {
            $result = $this->importExportService->confirmImport(
                (string) $request->validated('token'),
                $request->user(),
            );

            return response()->json([
                'message' => "{$result['imported']} rack(s) imported successfully.",
                'imported' => $result['imported'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Import failed.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function storeShelf(StoreRackShelfRequest $request, WarehouseRack $rack): RedirectResponse
    {
        $shelf = $this->rackService->addShelf($rack, $request->validated(), $request->user());

        return redirect()
            ->back()
            ->with('success', "Shelf \"{$shelf->shelf_name}\" ({$shelf->shelf_code}) added.");
    }

    public function updateShelf(UpdateRackShelfRequest $request, WarehouseRack $rack, WarehouseRackShelf $shelf): RedirectResponse
    {
        $updated = $this->rackService->updateShelf($rack, $shelf, $request->validated(), $request->user());

        return redirect()
            ->back()
            ->with('success', "Shelf \"{$updated->shelf_name}\" ({$updated->shelf_code}) updated.");
    }

    public function destroyShelf(Request $request, WarehouseRack $rack, WarehouseRackShelf $shelf): RedirectResponse
    {
        Gate::authorize('update', $rack);

        $this->rackService->deleteShelf($rack, $shelf, $request->user());

        return redirect()
            ->back()
            ->with('success', 'Shelf removed successfully.');
    }

    public function storeBin(StoreRackBinRequest $request, WarehouseRack $rack): RedirectResponse
    {
        $bin = $this->rackService->addBin($rack, $request->validated(), $request->user());

        return redirect()
            ->back()
            ->with('success', "Bin \"{$bin->bin_name}\" ({$bin->bin_code}) added.");
    }

    public function updateBin(UpdateRackBinRequest $request, WarehouseRack $rack, WarehouseRackBin $bin): RedirectResponse
    {
        $updated = $this->rackService->updateBin($rack, $bin, $request->validated(), $request->user());

        return redirect()
            ->back()
            ->with('success', "Bin \"{$updated->bin_name}\" ({$updated->bin_code}) updated.");
    }

    public function destroyBin(Request $request, WarehouseRack $rack, WarehouseRackBin $bin): RedirectResponse
    {
        Gate::authorize('update', $rack);

        $this->rackService->deleteBin($rack, $bin, $request->user());

        return redirect()
            ->back()
            ->with('success', 'Bin removed successfully.');
    }
}
