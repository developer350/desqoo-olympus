<?php

namespace App\Http\Controllers;

use App\Enums\ItemBulkAction;
use App\Http\Requests\Items\BulkItemActionRequest;
use App\Http\Requests\Items\ConfirmItemImportRequest;
use App\Http\Requests\Items\PreviewItemImportRequest;
use App\Http\Requests\Items\StoreItemAttachmentRequest;
use App\Http\Requests\Items\StoreItemRequest;
use App\Http\Requests\Items\ToggleItemStatusRequest;
use App\Http\Requests\Items\UpdateItemRequest;
use App\Http\Resources\ItemActivityLogResource;
use App\Http\Resources\ItemAttachmentResource;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Models\ItemAttachment;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Services\ItemImportExportService;
use App\Services\ItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $itemService,
        private readonly ItemImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Item::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = Item::query()->with([
            'category',
            'itemType',
            'stockUom',
            'creator',
            'updater',
        ]);

        $this->importExportService->applyFilters($query, $filters);

        $items = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $this->itemService->attachCurrentStock($items->getCollection());

        $actor = $request->user();

        return Inertia::render('Masters/Items/Index', [
            'items' => ItemResource::collection($items),
            'filters' => $filters,
            'summary' => $this->itemService->getSummaryCounts(),
            'filterOptions' => [
                'categories' => ItemCategory::query()
                    ->orderBy('display_order')
                    ->orderBy('category_name')
                    ->get(['id', 'category_code', 'category_name', 'status']),
                'itemTypes' => ItemType::query()
                    ->orderBy('display_order')
                    ->orderBy('item_type_name')
                    ->get(['id', 'item_type_code', 'item_type_name', 'status_color', 'status']),
                'uoms' => Unit::query()
                    ->orderBy('display_order')
                    ->orderBy('unit_name')
                    ->get(['id', 'unit_code', 'unit_name', 'unit_symbol', 'status']),
            ],
            'can' => [
                'create' => $actor?->can('create', Item::class) ?? false,
                'import' => $actor?->can('import', Item::class) ?? false,
                'export' => $actor?->can('export', Item::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Item::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/Items/Create', [
            'formOptions' => $this->formOptions(),
            'nextCodePreview' => $this->itemService->previewNextCode(null),
        ]);
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        $item = $this->itemService->create(
            $request->validated(),
            $request->user(),
            $request->file('item_image'),
        );

        $message = "Item \"{$item->item_name}\" ({$item->item_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            return redirect()
                ->route('masters.items.create')
                ->with('success', $message);
        }

        return redirect()
            ->route('masters.items.show', $item->id)
            ->with('success', $message);
    }

    public function show(Request $request, Item $item): Response
    {
        Gate::authorize('view', $item);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $actor = $request->user();
        $canViewStock = $actor?->can('viewStock', $item) ?? false;
        $canViewAttachments = $actor?->can('viewAttachments', $item) ?? false;

        $relations = [
            'category',
            'itemType',
            'stockUom',
            'purchaseUom',
            'productionUom',
            'salesUom',
            'defaultStockStatus',
            'defaultWarehouse',
            'defaultStorageLocation',
            'defaultRack',
            'creator',
            'updater',
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ];

        if ($canViewAttachments) {
            $relations['attachments'] = fn ($q) => $q->with('uploader');
        }

        $item->load($relations);

        return Inertia::render('Masters/Items/Show', [
            'item' => (new ItemResource($item))->resolve($request),
            'stockOverview' => $canViewStock ? $this->itemService->getStockOverview($item) : null,
            'attachments' => $canViewAttachments
                ? ItemAttachmentResource::collection($item->attachments)->resolve($request)
                : [],
            'activityLogs' => ItemActivityLogResource::collection($item->activityLogs)->resolve($request),
            'can' => [
                'update' => $actor?->can('update', $item) ?? false,
                'delete' => $actor?->can('delete', $item) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $item) ?? false,
                'view_stock' => $canViewStock,
                'view_attachments' => $canViewAttachments,
            ],
        ]);
    }

    public function edit(Request $request, Item $item): Response
    {
        Gate::authorize('update', $item);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $item->load([
            'category',
            'itemType',
            'stockUom',
            'purchaseUom',
            'productionUom',
            'salesUom',
            'defaultStockStatus',
            'defaultWarehouse',
            'defaultStorageLocation',
            'defaultRack',
        ]);

        return Inertia::render('Masters/Items/Edit', [
            'item' => (new ItemResource($item))->resolve($request),
            'formOptions' => $this->formOptions($item),
        ]);
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        $updated = $this->itemService->update(
            $item,
            $request->validated(),
            $request->user(),
            $request->file('item_image'),
            $request->boolean('remove_image'),
        );

        return redirect()
            ->route('masters.items.show', $updated->id)
            ->with('success', "Item \"{$updated->item_name}\" ({$updated->item_code}) updated successfully.");
    }

    public function destroy(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $name = $item->item_name;
        $code = $item->item_code;

        try {
            $this->itemService->delete($item, $request->user());
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Cannot delete this item.';

            return redirect()->back()->with('error', $msg);
        }

        return redirect()
            ->route('masters.items.index')
            ->with('success', "Item \"{$name}\" ({$code}) deleted successfully.");
    }

    public function toggleStatus(ToggleItemStatusRequest $request, Item $item): RedirectResponse
    {
        $updated = $this->itemService->toggleStatus(
            $item,
            (string) $request->validated('status'),
            $request->user(),
        );

        $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

        return redirect()->back()->with('success', "Item \"{$updated->item_name}\" ({$updated->item_code}) {$verb}.");
    }

    public function bulk(BulkItemActionRequest $request): JsonResponse|RedirectResponse
    {
        $action = ItemBulkAction::from((string) $request->validated('action'));
        $ids = array_values(array_map('intval', $request->validated('ids')));

        $summary = $this->itemService->bulkAction($action, $ids, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($summary);
        }

        $message = sprintf(
            'Bulk %s completed: %d processed%s.',
            $action->value,
            $summary['processed'],
            $summary['skipped'] > 0 ? sprintf(', %d skipped', $summary['skipped']) : '',
        );

        return redirect()->back()->with('success', $message);
    }

    public function previewCode(Request $request): JsonResponse
    {
        Gate::authorize('create', Item::class);

        $itemTypeId = $request->integer('item_type_id');
        $itemType = $itemTypeId > 0 ? ItemType::query()->find($itemTypeId) : null;

        return response()->json([
            'next_code' => $this->itemService->previewNextCode($itemType),
            'prefix' => $this->itemService->resolvePrefixForItemType($itemType),
        ]);
    }

    public function checkName(Request $request): JsonResponse
    {
        if (! ($request->user()?->hasPermission('items.create') || $request->user()?->hasPermission('items.update'))) {
            abort(403);
        }

        $name = trim((string) $request->query('name', ''));
        $ignoreId = $request->integer('ignore_id');

        if ($name === '') {
            return response()->json(['available' => true]);
        }

        $normalized = Item::normalizeName($name);
        $query = Item::query()->where('normalized_name', $normalized);
        if ($ignoreId > 0) {
            $query->where('id', '!=', $ignoreId);
        }

        return response()->json([
            'available' => ! $query->exists(),
        ]);
    }

    public function storeAttachment(StoreItemAttachmentRequest $request, Item $item): RedirectResponse|JsonResponse
    {
        $attachment = $this->itemService->addAttachment(
            $item,
            $request->file('file'),
            $request->validated(),
            $request->user(),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'attachment' => (new ItemAttachmentResource($attachment))->resolve($request),
            ], 201);
        }

        return redirect()->back()->with('success', "Document \"{$attachment->file_name}\" uploaded successfully.");
    }

    public function downloadAttachment(Request $request, Item $item, ItemAttachment $attachment): StreamedResponse
    {
        Gate::authorize('viewAttachments', $item);

        if ($attachment->item_id !== $item->id) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($attachment->file_path)) {
            abort(404, 'Attachment file not found.');
        }

        return Storage::disk('local')->download($attachment->file_path, $attachment->file_name);
    }

    public function destroyAttachment(Request $request, Item $item, ItemAttachment $attachment): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $item);

        $this->itemService->removeAttachment($item, $attachment, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->back()->with('success', 'Document removed successfully.');
    }

    public function export(Request $request): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('export', Item::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $filters = $this->importExportService->extractFilters($request, false);

        try {
            $result = $this->importExportService->export($filters, $format);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Export failed.';

            return redirect()->back()->with('error', $msg);
        }

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', Item::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewItemImportRequest $request): JsonResponse
    {
        try {
            $preview = $this->importExportService->previewImport($request->file('file'), $request->user());

            return response()->json($preview);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['file' => [$e->getMessage()]],
            ], 422);
        }
    }

    public function importConfirm(ConfirmItemImportRequest $request): JsonResponse
    {
        $result = $this->importExportService->confirmImport(
            (string) $request->validated('token'),
            $request->user(),
        );

        return response()->json([
            'imported_count' => $result['imported_count'],
            'message' => sprintf('%d items imported successfully.', $result['imported_count']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?Item $item = null): array
    {
        $categories = ItemCategory::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item !== null) {
                    $q->orWhere('id', $item->item_category_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get(['id', 'category_code', 'category_name', 'default_item_type', 'default_unit_id', 'status']);

        $itemTypes = ItemType::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item !== null) {
                    $q->orWhere('id', $item->item_type_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('item_type_name')
            ->get([
                'id',
                'item_type_code',
                'item_type_name',
                'system_key',
                'status_color',
                'status',
                'maintain_stock',
                'allow_purchase',
                'allow_production',
                'allow_stock_issue',
                'allow_stock_transfer',
                'allow_stock_adjustment',
                'allow_negative_stock',
                'track_batch_lot',
                'track_serial_number',
                'can_be_produced',
                'can_be_used_in_production',
                'can_be_dispatched',
            ]);

        $uoms = Unit::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item !== null) {
                    $ids = array_filter([
                        $item->stock_uom_id,
                        $item->purchase_uom_id,
                        $item->production_uom_id,
                        $item->sales_uom_id,
                    ]);
                    if ($ids !== []) {
                        $q->orWhereIn('id', $ids);
                    }
                }
            })
            ->orderBy('display_order')
            ->orderBy('unit_name')
            ->get(['id', 'unit_code', 'unit_name', 'unit_symbol', 'allow_decimal_quantity', 'decimal_precision', 'status']);

        $stockStatuses = StockStatus::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item?->default_stock_status_id !== null) {
                    $q->orWhere('id', $item->default_stock_status_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('status_name')
            ->get(['id', 'status_code', 'status_name', 'status_color', 'status']);

        $warehouses = Warehouse::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item?->default_warehouse_id !== null) {
                    $q->orWhere('id', $item->default_warehouse_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('warehouse_name')
            ->get(['id', 'warehouse_code', 'warehouse_name', 'status']);

        $storageLocations = StorageLocation::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item?->default_storage_location_id !== null) {
                    $q->orWhere('id', $item->default_storage_location_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('location_name')
            ->get(['id', 'warehouse_id', 'location_code', 'location_name', 'status']);

        $racks = WarehouseRack::query()
            ->where(function ($q) use ($item): void {
                $q->where('status', 'active');
                if ($item?->default_rack_id !== null) {
                    $q->orWhere('id', $item->default_rack_id);
                }
            })
            ->orderBy('display_order')
            ->orderBy('rack_name')
            ->get(['id', 'warehouse_id', 'master_storage_location_id', 'rack_code', 'rack_name', 'status']);

        return [
            'categories' => $categories,
            'itemTypes' => $itemTypes,
            'uoms' => $uoms,
            'stockStatuses' => $stockStatuses,
            'warehouses' => $warehouses,
            'storageLocations' => $storageLocations,
            'racks' => $racks,
        ];
    }
}
