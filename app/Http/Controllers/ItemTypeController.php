<?php

namespace App\Http\Controllers;

use App\Enums\ItemTypeBulkAction;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItemTypeController extends Controller
{
    public function __construct(
        private readonly ItemTypeService $itemTypeService,
        private readonly ItemTypeImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ItemType::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = ItemType::query()
            ->with(['creator', 'updater']);

        $this->importExportService->applyFilters($query, $filters);

        $itemTypes = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $this->itemTypeService->attachLinkedItemsCounts($itemTypes->getCollection());

        $actor = $request->user();

        return Inertia::render('Masters/ItemTypes/Index', [
            'itemTypes' => ItemTypeResource::collection($itemTypes),
            'filters' => $filters,
            'summary' => $this->itemTypeService->getSummaryCounts(),
            'nextCodePreview' => $this->itemTypeService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', ItemType::class) ?? false,
                'import' => $actor?->can('import', ItemType::class) ?? false,
                'export' => $actor?->can('export', ItemType::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ItemType::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/ItemTypes/Create', [
            'nextCodePreview' => $this->itemTypeService->previewNextCode(),
        ]);
    }

    public function store(StoreItemTypeRequest $request): RedirectResponse
    {
        $itemType = $this->itemTypeService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Item type \"{$itemType->item_type_name}\" ({$itemType->item_type_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()->back()->with('success', $message);
            }

            return redirect()
                ->route('masters.item-types.create')
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.item-types.index')
            ->with('success', $message);
    }

    public function show(Request $request, ItemType $itemType): Response
    {
        Gate::authorize('view', $itemType);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $itemType->load([
            'creator',
            'updater',
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ]);
        $itemType->setAttribute('linked_items_count', $this->itemTypeService->countLinkedItems($itemType));

        $actor = $request->user();

        return Inertia::render('Masters/ItemTypes/Show', [
            'itemType' => (new ItemTypeResource($itemType))->resolve($request),
            'linkedItems' => ($actor?->hasPermission('items.view') ?? false)
                ? $this->itemTypeService->getLinkedItems($itemType)
                : [],
            'activityLogs' => ItemTypeActivityLogResource::collection($itemType->activityLogs)->resolve($request),
            'can' => [
                'update' => $actor?->can('update', $itemType) ?? false,
                'delete' => $actor?->can('delete', $itemType) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $itemType) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, ItemType $itemType): Response
    {
        Gate::authorize('update', $itemType);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $itemType->load(['creator', 'updater']);
        $itemType->setAttribute('linked_items_count', $this->itemTypeService->countLinkedItems($itemType));

        return Inertia::render('Masters/ItemTypes/Edit', [
            'itemType' => (new ItemTypeResource($itemType))->resolve($request),
        ]);
    }

    public function update(UpdateItemTypeRequest $request, ItemType $itemType): RedirectResponse
    {
        $updated = $this->itemTypeService->update(
            $itemType,
            $request->validated(),
            $request->user(),
        );

        $message = "Item type \"{$updated->item_type_name}\" ({$updated->item_type_code}) updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.item-types.show', $updated)
            ->with('success', $message);
    }

    public function toggleStatus(
        ToggleItemTypeStatusRequest $request,
        ItemType $itemType,
    ): RedirectResponse {
        $updated = $this->itemTypeService->toggleStatus(
            $itemType,
            $request->validated('status'),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Item type \"{$updated->item_type_name}\" is now {$updated->status}.");
    }

    public function destroy(Request $request, ItemType $itemType): RedirectResponse
    {
        Gate::authorize('delete', $itemType);

        $name = $itemType->item_type_name;
        $code = $itemType->item_type_code;

        $this->itemTypeService->delete($itemType, $request->user());

        return redirect()
            ->route('masters.item-types.index')
            ->with('success', "Item type \"{$name}\" ({$code}) deleted.");
    }

    public function bulk(BulkItemTypeActionRequest $request): RedirectResponse
    {
        $action = ItemTypeBulkAction::from($request->validated('action'));
        $ids = $request->validated('ids');

        $result = $this->itemTypeService->bulkAction($action, $ids, $request->user());

        $message = match ($action) {
            ItemTypeBulkAction::Activate => "{$result['processed']} item type(s) activated.",
            ItemTypeBulkAction::Deactivate => "{$result['processed']} item type(s) deactivated.",
            ItemTypeBulkAction::Delete => "{$result['processed']} item type(s) deleted.",
        };

        if ($result['skipped'] !== []) {
            $firstReason = $result['skipped'][0]['reason'] ?? 'Some records could not be processed.';
            $message .= ' '.count($result['skipped'])." skipped ({$firstReason})";
        }

        return redirect()
            ->back()
            ->with($result['processed'] > 0 ? 'success' : 'warning', $message);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemType::class);

        $rawCode = $request->query('code', '');
        $code = is_string($rawCode) ? $rawCode : '';
        $ignoreId = $request->query('ignore_id');
        $ignore = is_numeric($ignoreId) ? (int) $ignoreId : null;

        return response()->json([
            'available' => $this->itemTypeService->isCodeAvailable($code, $ignore),
        ]);
    }

    public function checkName(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemType::class);

        $rawName = $request->query('name', '');
        $name = is_string($rawName) ? $rawName : '';
        $ignoreId = $request->query('ignore_id');
        $ignore = is_numeric($ignoreId) ? (int) $ignoreId : null;

        return response()->json([
            'available' => $this->itemTypeService->isNameAvailable($name, $ignore),
        ]);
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
            $preview = $this->importExportService->previewImport(
                $request->file('file'),
                $request->user(),
            );

            return response()->json($preview);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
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
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['token' => [$e->getMessage()]],
            ], 422);
        }
    }
}
