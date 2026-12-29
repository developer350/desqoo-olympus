<?php

namespace App\Http\Controllers;

use App\Enums\WarehouseBulkAction;
use App\Enums\WarehouseType;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseController extends Controller
{
    public function __construct(
        private readonly WarehouseService $warehouseService,
        private readonly WarehouseImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Warehouse::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = Warehouse::query()
            ->with(['creator', 'updater'])
            ->withCount(['storageLocations', 'racks']);

        $this->importExportService->applyFilters($query, $filters);

        $warehouses = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/Warehouses/Index', [
            'warehouses' => WarehouseResource::collection($warehouses),
            'filters' => $filters,
            'summary' => $this->warehouseService->getSummaryCounts(),
            'warehouseTypes' => WarehouseType::options(),
            'nextCodePreview' => $this->warehouseService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', Warehouse::class) ?? false,
                'import' => $actor?->can('import', Warehouse::class) ?? false,
                'export' => $actor?->can('export', Warehouse::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Warehouse::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/Warehouses/Create', [
            'nextCodePreview' => $this->warehouseService->previewNextCode(),
            'warehouseTypes' => WarehouseType::options(),
        ]);
    }

    public function store(StoreWarehouseRequest $request): RedirectResponse
    {
        $warehouse = $this->warehouseService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Warehouse \"{$warehouse->warehouse_name}\" ({$warehouse->warehouse_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()->back()->with('success', $message);
            }

            return redirect()
                ->route('masters.warehouses.create')
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.warehouses.index')
            ->with('success', $message);
    }

    public function show(Request $request, Warehouse $warehouse): Response
    {
        Gate::authorize('view', $warehouse);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $warehouse->load([
            'creator',
            'updater',
            'storageLocations' => fn ($q) => $q->withCount('racks'),
            'racks' => fn ($q) => $q->with('storageLocation'),
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ])->loadCount(['storageLocations', 'racks']);

        $actor = $request->user();

        return Inertia::render('Masters/Warehouses/Show', [
            'warehouse' => (new WarehouseResource($warehouse))->resolve($request),
            'storageLocations' => WarehouseStorageLocationResource::collection($warehouse->storageLocations)->resolve($request),
            'racks' => WarehouseRackResource::collection($warehouse->racks)->resolve($request),
            'stockOverview' => $this->warehouseService->getStockOverview($warehouse),
            'stockMovements' => $this->warehouseService->getStockMovements($warehouse),
            'activityLogs' => WarehouseActivityLogResource::collection($warehouse->activityLogs)->resolve($request),
            'warehouseTypes' => WarehouseType::options(),
            'can' => [
                'create' => $actor?->can('create', Warehouse::class) ?? false,
                'update' => $actor?->can('update', $warehouse) ?? false,
                'delete' => $actor?->can('delete', $warehouse) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $warehouse) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, Warehouse $warehouse): Response
    {
        Gate::authorize('update', $warehouse);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $warehouse->load(['creator', 'updater'])
            ->loadCount(['storageLocations', 'racks']);

        return Inertia::render('Masters/Warehouses/Edit', [
            'warehouse' => (new WarehouseResource($warehouse))->resolve($request),
            'warehouseTypes' => WarehouseType::options(),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $updated = $this->warehouseService->update(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        $message = "Warehouse \"{$updated->warehouse_name}\" updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.warehouses.index')
            ->with('success', $message);
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        Gate::authorize('delete', $warehouse);

        try {
            $id = $warehouse->id;
            $name = $warehouse->warehouse_name;
            $this->warehouseService->delete($warehouse);

            if (preg_match('#/masters/warehouses/'.$id.'(?:/|$)#', url()->previous()) === 1) {
                return redirect()
                    ->route('masters.warehouses.index')
                    ->with('success', "Warehouse \"{$name}\" deleted successfully.");
            }

            return redirect()
                ->back()
                ->with('success', "Warehouse \"{$name}\" deleted successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to delete warehouse.';

            return redirect()->back()->with('error', $message);
        }
    }

    public function toggleStatus(ToggleWarehouseStatusRequest $request, Warehouse $warehouse): RedirectResponse
    {
        try {
            $updated = $this->warehouseService->toggleStatus(
                $warehouse,
                $request->validated('status'),
                $request->user(),
            );

            $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

            return redirect()
                ->back()
                ->with('success', "Warehouse \"{$updated->warehouse_name}\" {$verb} successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to update warehouse status.';

            return redirect()->back()->with('error', $message);
        }
    }

    public function bulk(BulkWarehouseActionRequest $request): RedirectResponse
    {
        $action = WarehouseBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->warehouseService->bulkAction($action, $ids, $request->user());

        return redirect()
            ->back()
            ->with($result['tone'], $result['message']);
    }

    public function storeStorageLocation(StoreStorageLocationRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $location = $this->warehouseService->createStorageLocation(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Storage location \"{$location->location_name}\" created successfully.");
    }

    public function updateStorageLocation(
        UpdateStorageLocationRequest $request,
        Warehouse $warehouse,
        WarehouseStorageLocation $storageLocation,
    ): RedirectResponse {
        $location = $this->warehouseService->updateStorageLocation(
            $warehouse,
            $storageLocation,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Storage location \"{$location->location_name}\" updated successfully.");
    }

    public function destroyStorageLocation(
        Request $request,
        Warehouse $warehouse,
        WarehouseStorageLocation $storageLocation,
    ): RedirectResponse {
        Gate::authorize('update', $warehouse);

        try {
            $name = $storageLocation->location_name;
            $this->warehouseService->deleteStorageLocation($warehouse, $storageLocation, $request->user());

            return redirect()
                ->back()
                ->with('success', "Storage location \"{$name}\" deleted successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to delete storage location.';

            return redirect()->back()->with('error', $message);
        }
    }

    public function storeRack(StoreRackRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $rack = $this->warehouseService->createRack(
            $warehouse,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Rack \"{$rack->rack_name}\" created successfully.");
    }

    public function updateRack(
        UpdateRackRequest $request,
        Warehouse $warehouse,
        WarehouseRack $rack,
    ): RedirectResponse {
        $updated = $this->warehouseService->updateRack(
            $warehouse,
            $rack,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Rack \"{$updated->rack_name}\" updated successfully.");
    }

    public function destroyRack(
        Request $request,
        Warehouse $warehouse,
        WarehouseRack $rack,
    ): RedirectResponse {
        Gate::authorize('update', $warehouse);

        try {
            $name = $rack->rack_name;
            $this->warehouseService->deleteRack($warehouse, $rack, $request->user());

            return redirect()
                ->back()
                ->with('success', "Rack \"{$name}\" deleted successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to delete rack.';

            return redirect()->back()->with('error', $message);
        }
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        $rawCode = $request->query('code', '');
        $code = strtoupper(trim(is_string($rawCode) ? $rawCode : ''));
        $rawIgnoreId = $request->query('ignore_id');
        $ignoreId = is_string($rawIgnoreId) && ctype_digit($rawIgnoreId) ? (int) $rawIgnoreId : null;

        if ($code === '') {
            return response()->json(['exists' => false, 'message' => null]);
        }

        if (preg_match('/^WH-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000)) {
            return response()->json([
                'exists' => true,
                'message' => 'The WH- numeric suffix must be less than 90000000.',
            ]);
        }

        $exists = Warehouse::query()
            ->where('warehouse_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'This warehouse code is already in use.' : null,
        ]);
    }

    public function checkName(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        $rawName = $request->query('name', '');
        $name = trim(is_string($rawName) ? $rawName : '');
        $rawIgnoreId = $request->query('ignore_id');
        $ignoreId = is_string($rawIgnoreId) && ctype_digit($rawIgnoreId) ? (int) $rawIgnoreId : null;

        if ($name === '') {
            return response()->json(['exists' => false, 'message' => null]);
        }

        $normalized = Warehouse::normalizeName($name);
        $exists = Warehouse::query()
            ->where('normalized_name', $normalized)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'This warehouse name is already in use.' : null,
        ]);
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
