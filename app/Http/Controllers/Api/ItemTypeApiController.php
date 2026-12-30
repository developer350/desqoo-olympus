<?php

namespace App\Http\Controllers\Api;

use App\Enums\ItemTypeBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ItemTypes\BulkItemTypeActionRequest;
use App\Http\Requests\ItemTypes\ConfirmItemTypeImportRequest;
use App\Http\Requests\ItemTypes\PreviewItemTypeImportRequest;
use App\Http\Requests\ItemTypes\StoreItemTypeRequest;
use App\Http\Requests\ItemTypes\ToggleItemTypeStatusRequest;
use App\Http\Requests\ItemTypes\UpdateItemTypeRequest;
use App\Http\Resources\ItemTypeActivityLogResource;
use App\Http\Resources\ItemTypeResource;
use App\Models\ItemType;
use App\Services\ItemTypeImportExportService;
use App\Services\ItemTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItemTypeApiController extends Controller
{
    public function __construct(
        private readonly ItemTypeService $itemTypeService,
        private readonly ItemTypeImportExportService $importExportService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ItemType::class);

        $filters = $this->importExportService->extractFilters($request, true);

        $query = ItemType::query()
            ->with(['creator', 'updater']);

        $this->importExportService->applyFilters($query, $filters);

        $itemTypes = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        $this->itemTypeService->attachLinkedItemsCounts($itemTypes->getCollection());

        return ItemTypeResource::collection($itemTypes);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemType::class);

        $operation = $request->query('operation');

        $query = ItemType::query()
            ->selectableForItem()
            ->orderBy('display_order')
            ->orderBy('item_type_name');

        if ($operation !== null && $operation !== '') {
            if (! is_string($operation)) {
                throw ValidationException::withMessages([
                    'operation' => 'Invalid operation filter.',
                ]);
            }

            match ($operation) {
                'maintain_stock' => $query->where('maintain_stock', true),
                'purchase' => $query->where('allow_purchase', true),
                'production' => $query->where('allow_production', true),
                'stock_issue', 'issue' => $query->where('maintain_stock', true)->where('allow_stock_issue', true),
                'stock_transfer', 'transfer' => $query->where('maintain_stock', true)->where('allow_stock_transfer', true),
                'stock_adjustment', 'adjustment' => $query->where('maintain_stock', true)->where('allow_stock_adjustment', true),
                'negative_stock' => $query->where('maintain_stock', true)->where('allow_negative_stock', true),
                'batch_lot' => $query->where('maintain_stock', true)->where('track_batch_lot', true),
                'serial_number' => $query->where('maintain_stock', true)->where('track_serial_number', true),
                'bom_component' => $query->where('can_be_used_as_bom_component', true),
                'can_be_produced' => $query->where('allow_production', true)->where('can_be_produced', true),
                'used_in_production' => $query->where('can_be_used_in_production', true),
                'dispatch' => $query->where('can_be_dispatched', true),
                default => throw ValidationException::withMessages([
                    'operation' => 'Invalid operation filter.',
                ]),
            };
        }

        return response()->json([
            'data' => $query->get([
                'id',
                'item_type_code',
                'item_type_name',
                'system_key',
                'status_color',
                'maintain_stock',
                'allow_purchase',
                'allow_production',
                'allow_stock_issue',
                'allow_stock_transfer',
                'allow_stock_adjustment',
                'allow_negative_stock',
                'track_batch_lot',
                'track_serial_number',
                'can_be_used_as_bom_component',
                'can_be_produced',
                'can_be_used_in_production',
                'can_be_dispatched',
            ]),
        ]);
    }

    public function store(StoreItemTypeRequest $request): JsonResponse
    {
        $itemType = $this->itemTypeService->create(
            $request->validated(),
            $request->user(),
        );

        return (new ItemTypeResource($itemType))
            ->response()
            ->setStatusCode(201);
    }

    public function show(ItemType $itemType): ItemTypeResource
    {
        Gate::authorize('view', $itemType);

        $itemType->load(['creator', 'updater']);
        $itemType->setAttribute('linked_items_count', $this->itemTypeService->countLinkedItems($itemType));

        return new ItemTypeResource($itemType);
    }

    public function update(UpdateItemTypeRequest $request, ItemType $itemType): ItemTypeResource
    {
        $updated = $this->itemTypeService->update(
            $itemType,
            $request->validated(),
            $request->user(),
        );

        return new ItemTypeResource($updated);
    }

    public function destroy(Request $request, ItemType $itemType): JsonResponse
    {
        Gate::authorize('delete', $itemType);

        $this->itemTypeService->delete($itemType, $request->user());

        return response()->json([
            'message' => 'Item type deleted successfully.',
        ]);
    }

    public function toggleStatus(
        ToggleItemTypeStatusRequest $request,
        ItemType $itemType,
    ): ItemTypeResource {
        $updated = $this->itemTypeService->toggleStatus(
            $itemType,
            $request->validated('status'),
            $request->user(),
        );

        return new ItemTypeResource($updated);
    }

    public function bulk(BulkItemTypeActionRequest $request): JsonResponse
    {
        $action = ItemTypeBulkAction::from($request->validated('action'));
        $result = $this->itemTypeService->bulkAction(
            $action,
            $request->validated('ids'),
            $request->user(),
        );

        return response()->json($result);
    }

    public function activityLogs(ItemType $itemType): AnonymousResourceCollection
    {
        Gate::authorize('view', $itemType);

        $logs = $itemType->activityLogs()
            ->with('performer')
            ->paginate(25);

        return ItemTypeActivityLogResource::collection($logs);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', ItemType::class);

        $filters = $this->importExportService->extractFilters($request);
        $rawFormat = $request->query('format', 'xlsx');
        $format = is_string($rawFormat) ? $rawFormat : 'xlsx';
        $result = $this->importExportService->export($filters, $format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', ItemType::class);

        $rawFormat = $request->query('format', 'xlsx');
        $format = is_string($rawFormat) ? $rawFormat : 'xlsx';
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewItemTypeImportRequest $request): JsonResponse
    {
        try {
            return response()->json(
                $this->importExportService->previewImport($request->file('file'), $request->user())
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['file' => [$e->getMessage()]],
            ], 422);
        }
    }

    public function importConfirm(ConfirmItemTypeImportRequest $request): JsonResponse
    {
        try {
            $result = $this->importExportService->confirmImport(
                $request->validated('token'),
                $request->user(),
            );

            return response()->json([
                'message' => "{$result['imported_count']} item type(s) imported successfully.",
                'imported_count' => $result['imported_count'],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['token' => [$e->getMessage()]],
            ], 422);
        }
    }
}
