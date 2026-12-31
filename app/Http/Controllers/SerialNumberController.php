<?php

namespace App\Http\Controllers;

use App\Enums\SerialLifecycleStatus;
use App\Enums\SerialNumberBulkAction;
use App\Http\Requests\SerialNumbers\BulkSerialNumberActionRequest;
use App\Http\Requests\SerialNumbers\StoreSerialNumberAttachmentRequest;
use App\Http\Requests\SerialNumbers\StoreSerialNumberRequest;
use App\Http\Requests\SerialNumbers\TransitionSerialLifecycleRequest;
use App\Http\Requests\SerialNumbers\UpdateSerialNumberRequest;
use App\Http\Resources\SerialNumberActivityLogResource;
use App\Http\Resources\SerialNumberAttachmentResource;
use App\Http\Resources\SerialNumberResource;
use App\Http\Resources\SerialNumberStatusHistoryResource;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\SerialNumberAttachment;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Services\SerialNumberImportExportService;
use App\Services\SerialNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SerialNumberController extends Controller
{
    public function __construct(
        private readonly SerialNumberService $serialNumberService,
        private readonly SerialNumberImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SerialNumber::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = SerialNumber::query()->with([
            'item.category',
            'item.itemType',
            'item.stockUom',
            'warehouse',
            'storageLocation',
            'rack',
            'stockStatus',
            'creator',
            'updater',
        ]);

        $this->importExportService->applyFilters($query, $filters);

        $serialNumbers = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/SerialNumbers/Index', [
            'serialNumbers' => SerialNumberResource::collection($serialNumbers),
            'filters' => $filters,
            'summary' => $this->serialNumberService->getSummaryCounts(),
            'filterOptions' => [
                'items' => Item::query()
                    ->orderBy('item_name')
                    ->get(['id', 'item_code', 'item_name', 'status']),
                'warehouses' => Warehouse::query()
                    ->orderBy('warehouse_name')
                    ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
                'storageLocations' => StorageLocation::query()
                    ->orderBy('location_name')
                    ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
                'lifecycleStatuses' => SerialLifecycleStatus::options(),
            ],
            'can' => [
                'create' => $actor?->can('create', SerialNumber::class) ?? false,
                'export' => $actor?->can('export', SerialNumber::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', SerialNumber::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/SerialNumbers/Create', [
            'formOptions' => $this->formOptions(),
            'nextCodePreview' => $this->serialNumberService->previewNextCode(),
        ]);
    }

    public function store(StoreSerialNumberRequest $request): RedirectResponse
    {
        $serial = $this->serialNumberService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Serial number \"{$serial->serial_number}\" created successfully.";

        if ($request->boolean('save_and_another')) {
            return redirect()
                ->route('masters.serial-numbers.create')
                ->with('success', $message);
        }

        return redirect()
            ->route('masters.serial-numbers.show', $serial->id)
            ->with('success', $message);
    }

    public function show(Request $request, SerialNumber $serialNumber): Response
    {
        Gate::authorize('view', $serialNumber);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $actor = $request->user();
        $canViewAttachments = $actor?->can('viewAttachments', $serialNumber) ?? false;

        $relations = [
            'item.category',
            'item.itemType',
            'item.stockUom',
            'warehouse',
            'storageLocation',
            'rack',
            'stockStatus',
            'creator',
            'updater',
            'statusHistories' => fn ($q) => $q->with([
                'fromWarehouse',
                'toWarehouse',
                'fromStorageLocation',
                'toStorageLocation',
                'fromRack',
                'toRack',
                'fromStockStatus',
                'toStockStatus',
                'changer',
            ])->limit(100),
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ];

        if ($canViewAttachments) {
            $relations['attachments'] = fn ($q) => $q->with('uploader');
        }

        $serialNumber->load($relations);

        return Inertia::render('Masters/SerialNumbers/Show', [
            'serialNumber' => (new SerialNumberResource($serialNumber))->resolve($request),
            'statusHistories' => SerialNumberStatusHistoryResource::collection($serialNumber->statusHistories)->resolve($request),
            'transactionHistories' => [],
            'attachments' => $canViewAttachments
                ? SerialNumberAttachmentResource::collection($serialNumber->attachments)->resolve($request)
                : [],
            'activityLogs' => SerialNumberActivityLogResource::collection($serialNumber->activityLogs)->resolve($request),
            'locationOptions' => [
                'warehouses' => Warehouse::query()
                    ->where('status', 'active')
                    ->orderBy('warehouse_name')
                    ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
                'storageLocations' => StorageLocation::query()
                    ->where('status', 'active')
                    ->orderBy('location_name')
                    ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
                'racks' => WarehouseRack::query()
                    ->where('status', 'active')
                    ->orderBy('rack_name')
                    ->get(['id', 'warehouse_id', 'master_storage_location_id', 'rack_code', 'rack_name', 'status']),
                'stockStatuses' => StockStatus::query()
                    ->where('status', 'active')
                    ->orderBy('display_order')
                    ->orderBy('status_name')
                    ->get(['id', 'status_code', 'status_name', 'status_color', 'status']),
            ],
            'can' => [
                'update' => $actor?->can('update', $serialNumber) ?? false,
                'delete' => $actor?->can('delete', $serialNumber) ?? false,
                'transition_status' => $actor?->can('transitionStatus', $serialNumber) ?? false,
                'view_attachments' => $canViewAttachments,
            ],
        ]);
    }

    public function edit(Request $request, SerialNumber $serialNumber): Response
    {
        Gate::authorize('update', $serialNumber);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $serialNumber->load([
            'item.category',
            'item.itemType',
            'item.stockUom',
            'warehouse',
            'storageLocation',
            'rack',
            'stockStatus',
            'statusHistories',
        ]);

        return Inertia::render('Masters/SerialNumbers/Edit', [
            'serialNumber' => (new SerialNumberResource($serialNumber))->resolve($request),
            'formOptions' => $this->formOptions($serialNumber),
        ]);
    }

    public function update(UpdateSerialNumberRequest $request, SerialNumber $serialNumber): RedirectResponse
    {
        $updated = $this->serialNumberService->update(
            $serialNumber,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->route('masters.serial-numbers.show', $updated->id)
            ->with('success', "Serial number \"{$updated->serial_number}\" updated successfully.");
    }

    public function destroy(Request $request, SerialNumber $serialNumber): RedirectResponse
    {
        Gate::authorize('delete', $serialNumber);

        $serialText = $serialNumber->serial_number;

        try {
            $this->serialNumberService->delete($serialNumber, $request->user());
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Cannot delete this serial number.';

            return redirect()->back()->with('error', $msg);
        }

        return redirect()
            ->route('masters.serial-numbers.index')
            ->with('success', "Serial number \"{$serialText}\" deleted successfully.");
    }

    public function transitionStatus(TransitionSerialLifecycleRequest $request, SerialNumber $serialNumber): RedirectResponse
    {
        $updated = $this->serialNumberService->transitionLifecycle(
            $serialNumber,
            $request->validated(),
            $request->user(),
        );

        return redirect()->back()->with(
            'success',
            "Serial number \"{$updated->serial_number}\" transitioned to {$updated->lifecycle_status->label()}.",
        );
    }

    public function bulk(BulkSerialNumberActionRequest $request): RedirectResponse
    {
        $action = SerialNumberBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->serialNumberService->bulkAction($action, $ids, $request->user());

        return redirect()->back()->with('success', $result['message']);
    }

    public function checkSerial(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SerialNumber::class);

        $serial = (string) $request->query('serial_number', '');
        $ignoreId = $request->filled('ignore_id') ? $request->integer('ignore_id') : null;

        return response()->json(
            $this->serialNumberService->checkSerialAvailability($serial, $ignoreId),
        );
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', SerialNumber::class);

        $filters = $this->importExportService->extractFilters($request, false);
        $format = strtolower((string) $request->query('format', 'xlsx'));

        return $this->importExportService->export($filters, $format);
    }

    public function storeAttachment(StoreSerialNumberAttachmentRequest $request, SerialNumber $serialNumber): RedirectResponse
    {
        $this->serialNumberService->storeAttachment(
            $serialNumber,
            $request->file('file'),
            $request->user(),
        );

        return redirect()->back()->with('success', 'Attachment uploaded successfully.');
    }

    public function downloadAttachment(Request $request, SerialNumber $serialNumber, SerialNumberAttachment $attachment): StreamedResponse
    {
        Gate::authorize('viewAttachments', $serialNumber);

        if ($attachment->serial_number_id !== $serialNumber->id) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($attachment->file_path)) {
            abort(404);
        }

        return Storage::disk('local')->download($attachment->file_path, $attachment->file_name);
    }

    public function destroyAttachment(Request $request, SerialNumber $serialNumber, SerialNumberAttachment $attachment): RedirectResponse
    {
        Gate::authorize('update', $serialNumber);

        if ($attachment->serial_number_id !== $serialNumber->id) {
            abort(404);
        }

        $this->serialNumberService->deleteAttachment($serialNumber, $attachment, $request->user());

        return redirect()->back()->with('success', 'Attachment removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?SerialNumber $serialNumber = null): array
    {
        $items = Item::query()
            ->with(['category', 'itemType', 'stockUom'])
            ->where(function ($q) use ($serialNumber): void {
                $q->where('status', 'active');
                if ($serialNumber?->item_id !== null) {
                    $q->orWhere('id', $serialNumber->item_id);
                }
            })
            ->orderBy('item_name')
            ->get()
            ->map(static fn (Item $item): array => [
                'id' => $item->id,
                'item_code' => $item->item_code,
                'item_name' => $item->item_name,
                'status' => $item->status,
                'category_name' => $item->category?->category_name,
                'item_type_name' => $item->itemType?->item_type_name,
                'stock_uom_name' => $item->stockUom?->unit_name,
                'stock_uom_symbol' => $item->stockUom?->unit_symbol,
                'default_warehouse_id' => $item->default_warehouse_id,
                'default_storage_location_id' => $item->default_storage_location_id,
                'default_rack_id' => $item->default_rack_id,
                'default_stock_status_id' => $item->default_stock_status_id,
            ]);

        return [
            'items' => $items,
            'warehouses' => Warehouse::query()
                ->where(function ($q) use ($serialNumber): void {
                    $q->where('status', 'active');
                    if ($serialNumber?->warehouse_id !== null) {
                        $q->orWhere('id', $serialNumber->warehouse_id);
                    }
                })
                ->orderBy('warehouse_name')
                ->get(['id', 'warehouse_code', 'warehouse_name', 'status']),
            'storageLocations' => StorageLocation::query()
                ->where(function ($q) use ($serialNumber): void {
                    $q->where('status', 'active');
                    if ($serialNumber?->storage_location_id !== null) {
                        $q->orWhere('id', $serialNumber->storage_location_id);
                    }
                })
                ->orderBy('location_name')
                ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']),
            'racks' => WarehouseRack::query()
                ->where(function ($q) use ($serialNumber): void {
                    $q->where('status', 'active');
                    if ($serialNumber?->rack_id !== null) {
                        $q->orWhere('id', $serialNumber->rack_id);
                    }
                })
                ->orderBy('rack_name')
                ->get(['id', 'warehouse_id', 'master_storage_location_id', 'rack_code', 'rack_name', 'status']),
            'stockStatuses' => StockStatus::query()
                ->where(function ($q) use ($serialNumber): void {
                    $q->where('status', 'active');
                    if ($serialNumber?->stock_status_id !== null) {
                        $q->orWhere('id', $serialNumber->stock_status_id);
                    }
                })
                ->orderBy('display_order')
                ->orderBy('status_name')
                ->get(['id', 'status_code', 'status_name', 'status_color', 'status']),
            'initialLifecycleOptions' => array_map(
                static fn (SerialLifecycleStatus $status): array => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ],
                SerialLifecycleStatus::allowedInitialStates(),
            ),
        ];
    }
}
