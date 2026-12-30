<?php

namespace App\Http\Controllers\Api;

use App\Enums\ItemBulkAction;
use App\Http\Controllers\Controller;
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
use App\Services\ItemImportExportService;
use App\Services\ItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItemApiController extends Controller
{
    public function __construct(
        private readonly ItemService $itemService,
        private readonly ItemImportExportService $importExportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Item::class);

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

        return ItemResource::collection($items)->response();
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Item::class);

        $query = Item::query()
            ->selectableForTransaction()
            ->with(['category', 'itemType', 'stockUom'])
            ->orderBy('display_order')
            ->orderBy('item_name');

        if ($request->filled('item_category_id')) {
            $query->where('item_category_id', $request->integer('item_category_id'));
        }
        if ($request->filled('item_type_id')) {
            $query->where('item_type_id', $request->integer('item_type_id'));
        }
        if ($request->boolean('allow_purchase')) {
            $query->where('allow_purchase', true);
        }
        if ($request->boolean('can_be_produced')) {
            $query->where('can_be_produced', true);
        }

        $items = $query->limit(250)->get();

        return response()->json([
            'data' => ItemResource::collection($items)->resolve($request),
        ]);
    }

    public function store(StoreItemRequest $request): JsonResponse
    {
        $item = $this->itemService->create(
            $request->validated(),
            $request->user(),
            $request->file('item_image'),
        );

        return response()->json([
            'data' => (new ItemResource($item))->resolve($request),
            'message' => "Item \"{$item->item_name}\" ({$item->item_code}) created successfully.",
        ], 201);
    }

    public function show(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);

        $actor = $request->user();
        $canViewStock = $actor?->can('viewStock', $item) ?? false;
        $canViewAttachments = $actor?->can('viewAttachments', $item) ?? false;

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
            'creator',
            'updater',
        ]);

        $payload = [
            'data' => (new ItemResource($item))->resolve($request),
        ];

        if ($canViewStock) {
            $payload['stock_overview'] = $this->itemService->getStockOverview($item);
        }

        if ($canViewAttachments) {
            $item->load('attachments.uploader');
            $payload['attachments'] = ItemAttachmentResource::collection($item->attachments)->resolve($request);
        }

        return response()->json($payload);
    }

    public function update(UpdateItemRequest $request, Item $item): JsonResponse
    {
        $updated = $this->itemService->update(
            $item,
            $request->validated(),
            $request->user(),
            $request->file('item_image'),
            $request->boolean('remove_image'),
        );

        return response()->json([
            'data' => (new ItemResource($updated))->resolve($request),
            'message' => "Item \"{$updated->item_name}\" ({$updated->item_code}) updated successfully.",
        ]);
    }

    public function destroy(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('delete', $item);

        $this->itemService->delete($item, $request->user());

        return response()->json([
            'message' => 'Item deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleItemStatusRequest $request, Item $item): JsonResponse
    {
        $updated = $this->itemService->toggleStatus(
            $item,
            (string) $request->validated('status'),
            $request->user(),
        );

        return response()->json([
            'data' => (new ItemResource($updated))->resolve($request),
            'message' => "Item status updated to {$updated->status}.",
        ]);
    }

    public function bulk(BulkItemActionRequest $request): JsonResponse
    {
        $action = ItemBulkAction::from((string) $request->validated('action'));
        $ids = array_values(array_map('intval', $request->validated('ids')));

        return response()->json(
            $this->itemService->bulkAction($action, $ids, $request->user()),
        );
    }

    public function activityLogs(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);

        $logs = $item->activityLogs()->with('performer')->limit(100)->get();

        return response()->json([
            'data' => ItemActivityLogResource::collection($logs)->resolve($request),
        ]);
    }

    public function storeAttachment(StoreItemAttachmentRequest $request, Item $item): JsonResponse
    {
        $attachment = $this->itemService->addAttachment(
            $item,
            $request->file('file'),
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new ItemAttachmentResource($attachment))->resolve($request),
        ], 201);
    }

    public function destroyAttachment(Request $request, Item $item, ItemAttachment $attachment): JsonResponse
    {
        Gate::authorize('update', $item);

        $this->itemService->removeAttachment($item, $attachment, $request->user());

        return response()->json(['deleted' => true]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', Item::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $filters = $this->importExportService->extractFilters($request, false);
        $result = $this->importExportService->export($filters, $format);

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
            return response()->json(
                $this->importExportService->previewImport($request->file('file'), $request->user()),
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['file' => [$e->getMessage()]],
            ], 422);
        }
    }

    public function importConfirm(ConfirmItemImportRequest $request): JsonResponse
    {
        return response()->json(
            $this->importExportService->confirmImport(
                (string) $request->validated('token'),
                $request->user(),
            ),
        );
    }
}
