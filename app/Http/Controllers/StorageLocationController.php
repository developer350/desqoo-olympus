<?php

namespace App\Http\Controllers;

use App\Enums\StorageLocationBulkAction;
use App\Enums\StorageLocationType;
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
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Services\StorageLocationImportExportService;
use App\Services\StorageLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StorageLocationController extends Controller
{
    public function __construct(
        private readonly StorageLocationService $storageLocationService,
        private readonly StorageLocationImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StorageLocation::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = StorageLocation::query()
            ->with(['warehouse', 'parent', 'capacityUnit', 'creator', 'updater'])
            ->withCount(['racks', 'children']);

        $this->importExportService->applyFilters($query, $filters);

        $storageLocations = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/StorageLocations/Index', [
            'storageLocations' => StorageLocationResource::collection($storageLocations),
            'filters' => $filters,
            'summary' => $this->storageLocationService->getSummaryCounts(),
            'locationTypes' => StorageLocationType::options(),
            'warehouses' => Warehouse::query()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'parentOptions' => StorageLocation::query()
                ->when(
                    $filters['warehouse_id'] !== '' && is_numeric($filters['warehouse_id']),
                    fn ($q) => $q->where('warehouse_id', (int) $filters['warehouse_id']),
                )
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
            'zoneOptions' => StorageLocation::query()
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
            'nextCodePreview' => $this->storageLocationService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', StorageLocation::class) ?? false,
                'import' => $actor?->can('import', StorageLocation::class) ?? false,
                'export' => $actor?->can('export', StorageLocation::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StorageLocation::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/StorageLocations/Create', [
            'nextCodePreview' => $this->storageLocationService->previewNextCode(),
            'locationTypes' => StorageLocationType::options(),
            'warehouses' => Warehouse::query()
                ->active()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'parentLocations' => StorageLocation::query()
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
            'units' => Unit::query()
                ->active()
                ->orderBy('unit_name')
                ->get(['id', 'unit_code', 'unit_name', 'unit_symbol']),
            'defaultWarehouseId' => $request->query('warehouse_id'),
            'defaultParentId' => $request->query('parent_location_id'),
        ]);
    }

    public function store(StoreStorageLocationRequest $request): RedirectResponse
    {
        $location = $this->storageLocationService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Storage location \"{$location->location_name}\" ({$location->location_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()->back()->with('success', $message);
            }

            return redirect()
                ->route('masters.storage-locations.create', [
                    'warehouse_id' => $location->warehouse_id,
                ])
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.storage-locations.index')
            ->with('success', $message);
    }

    public function show(Request $request, StorageLocation $storageLocation): Response
    {
        Gate::authorize('view', $storageLocation);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $storageLocation->load([
            'warehouse',
            'parent',
            'capacityUnit',
            'creator',
            'updater',
            'children' => fn ($q) => $q->withCount(['racks', 'children']),
            'racks' => fn ($q) => $q->with('storageLocation'),
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ])->loadCount(['racks', 'children']);

        $actor = $request->user();

        $availableRacks = WarehouseRack::query()
            ->where('warehouse_id', $storageLocation->warehouse_id)
            ->where(function ($q) use ($storageLocation): void {
                $q->whereNull('master_storage_location_id')
                    ->orWhere('master_storage_location_id', '!=', $storageLocation->id);
            })
            ->orderBy('rack_name')
            ->get(['id', 'rack_code', 'rack_name', 'rack_type', 'aisle', 'status']);

        return Inertia::render('Masters/StorageLocations/Show', [
            'storageLocation' => (new StorageLocationResource($storageLocation))->resolve($request),
            'childLocations' => StorageLocationResource::collection($storageLocation->children)->resolve($request),
            'racks' => WarehouseRackResource::collection($storageLocation->racks)->resolve($request),
            'availableRacks' => $availableRacks,
            'storedItems' => $this->storageLocationService->getStoredItems($storageLocation),
            'capacityOverview' => $this->storageLocationService->getCapacityOverview($storageLocation),
            'activityLogs' => StorageLocationActivityLogResource::collection($storageLocation->activityLogs)->resolve($request),
            'can' => [
                'create' => $actor?->can('create', StorageLocation::class) ?? false,
                'update' => $actor?->can('update', $storageLocation) ?? false,
                'delete' => $actor?->can('delete', $storageLocation) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $storageLocation) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, StorageLocation $storageLocation): Response
    {
        Gate::authorize('update', $storageLocation);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $storageLocation->load(['warehouse', 'parent', 'capacityUnit']);
        $excludedIds = array_merge([$storageLocation->id], $this->storageLocationService->getDescendantIds($storageLocation));

        return Inertia::render('Masters/StorageLocations/Edit', [
            'storageLocation' => (new StorageLocationResource($storageLocation))->resolve($request),
            'locationTypes' => StorageLocationType::options(),
            'warehouses' => Warehouse::query()
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'parentLocations' => StorageLocation::query()
                ->whereNotIn('id', $excludedIds)
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
            'excludedParentIds' => $excludedIds,
            'units' => Unit::query()
                ->active()
                ->orderBy('unit_name')
                ->get(['id', 'unit_code', 'unit_name', 'unit_symbol']),
        ]);
    }

    public function update(UpdateStorageLocationRequest $request, StorageLocation $storageLocation): RedirectResponse
    {
        $updated = $this->storageLocationService->update(
            $storageLocation,
            $request->validated(),
            $request->user(),
        );

        $message = "Storage location \"{$updated->location_name}\" ({$updated->location_code}) updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.storage-locations.show', $updated->id)
            ->with('success', $message);
    }

    public function destroy(Request $request, StorageLocation $storageLocation): RedirectResponse
    {
        Gate::authorize('delete', $storageLocation);

        $name = $storageLocation->location_name;
        $code = $storageLocation->location_code;

        try {
            $this->storageLocationService->delete($storageLocation, $request->user());
        } catch (ValidationException $e) {
            return redirect()
                ->back()
                ->withErrors($e->errors())
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Cannot delete storage location.');
        }

        return redirect()
            ->route('masters.storage-locations.index')
            ->with('success', "Storage location \"{$name}\" ({$code}) deleted successfully.");
    }

    public function toggleStatus(ToggleStorageLocationStatusRequest $request, StorageLocation $storageLocation): RedirectResponse
    {
        $updated = $this->storageLocationService->toggleStatus(
            $storageLocation,
            $request->validated('status'),
            $request->user(),
        );

        $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

        return redirect()
            ->back()
            ->with('success', "Storage location \"{$updated->location_name}\" {$verb}.");
    }

    public function bulk(BulkStorageLocationActionRequest $request): RedirectResponse
    {
        $action = StorageLocationBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', $request->validated('ids'));

        $result = $this->storageLocationService->bulkAction($action, $ids, $request->user());

        $message = "{$result['processed']} storage location(s) {$action->label()}d.";
        if ($result['skipped'] !== []) {
            $message .= ' '.count($result['skipped']).' skipped.';
        }

        return redirect()
            ->back()
            ->with('success', $message);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StorageLocation::class);

        $code = (string) $request->query('code', '');
        $ignoreId = $request->query('ignore_id') !== null ? (int) $request->query('ignore_id') : null;

        return response()->json([
            'available' => $this->storageLocationService->isCodeAvailable($code, $ignoreId),
        ]);
    }

    public function storeRack(Request $request, StorageLocation $storageLocation): RedirectResponse
    {
        Gate::authorize('update', $storageLocation);

        $validated = $request->validate([
            'rack_id' => ['nullable', 'integer', 'exists:warehouse_racks,id'],
            'rack_code' => ['required_without:rack_id', 'nullable', 'string', 'max:30'],
            'rack_name' => ['required_without:rack_id', 'nullable', 'string', 'max:120'],
            'rack_type' => ['nullable', 'string', 'max:40'],
            'aisle' => ['nullable', 'string', 'max:40'],
            'shelf_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'bin_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'status' => ['nullable', 'string', 'in:active,inactive'],
        ]);

        $rack = $this->storageLocationService->assignOrCreateRack($storageLocation, $validated, $request->user());

        return redirect()
            ->back()
            ->with('success', "Rack \"{$rack->rack_name}\" ({$rack->rack_code}) assigned to {$storageLocation->location_name}.");
    }

    public function destroyRack(Request $request, StorageLocation $storageLocation, WarehouseRack $rack): RedirectResponse
    {
        Gate::authorize('update', $storageLocation);

        $this->storageLocationService->unassignRack($storageLocation, $rack, $request->user());

        return redirect()
            ->back()
            ->with('success', "Rack \"{$rack->rack_name}\" unassigned from {$storageLocation->location_name}.");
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
        $result = $this->importExportService->previewImport(
            $request->file('file'),
            $request->user(),
        );

        return response()->json($result);
    }

    public function importConfirm(ConfirmStorageLocationImportRequest $request): JsonResponse
    {
        $result = $this->importExportService->confirmImport(
            $request->validated('token'),
            $request->user(),
        );

        return response()->json($result);
    }
}
