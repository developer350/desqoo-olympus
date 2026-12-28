<?php

namespace App\Http\Controllers\Api;

use App\Enums\ItemCategoryBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ItemCategories\BulkItemCategoryActionRequest;
use App\Http\Requests\ItemCategories\ConfirmItemCategoryImportRequest;
use App\Http\Requests\ItemCategories\PreviewItemCategoryImportRequest;
use App\Http\Requests\ItemCategories\StoreItemCategoryRequest;
use App\Http\Requests\ItemCategories\ToggleItemCategoryStatusRequest;
use App\Http\Requests\ItemCategories\UpdateItemCategoryRequest;
use App\Http\Resources\ItemCategoryResource;
use App\Models\ItemCategory;
use App\Services\ItemCategoryImportExportService;
use App\Services\ItemCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItemCategoryApiController extends Controller
{
    public function __construct(
        private readonly ItemCategoryService $categoryService,
        private readonly ItemCategoryImportExportService $importExportService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ItemCategory::class);

        $filters = $this->importExportService->extractFilters($request);

        $query = ItemCategory::query()
            ->with(['parent', 'defaultUnit', 'creator', 'updater'])
            ->withCount(['children', 'activeChildren']);

        $this->importExportService->applyFilters($query, $filters);

        $categories = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page']);

        return ItemCategoryResource::collection($categories);
    }

    public function store(StoreItemCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->create(
            $request->validated(),
            $request->user(),
            $request->file('category_image'),
        );

        $category->loadCount(['children', 'activeChildren']);

        return (new ItemCategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function show(ItemCategory $itemCategory): ItemCategoryResource
    {
        Gate::authorize('view', $itemCategory);

        $itemCategory->load(['parent', 'defaultUnit', 'creator', 'updater'])
            ->loadCount(['children', 'activeChildren']);

        return new ItemCategoryResource($itemCategory);
    }

    public function update(UpdateItemCategoryRequest $request, ItemCategory $itemCategory): ItemCategoryResource
    {
        $updated = $this->categoryService->update(
            $itemCategory,
            $request->validated(),
            $request->user(),
            $request->file('category_image'),
            $request->boolean('remove_image'),
        );

        $updated->loadCount(['children', 'activeChildren']);

        return new ItemCategoryResource($updated);
    }

    public function destroy(ItemCategory $itemCategory): JsonResponse
    {
        Gate::authorize('delete', $itemCategory);

        $this->categoryService->delete($itemCategory);

        return response()->json([
            'message' => 'Category deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleItemCategoryStatusRequest $request, ItemCategory $itemCategory): ItemCategoryResource
    {
        $updated = $this->categoryService->toggleStatus(
            $itemCategory,
            $request->validated('status'),
            $request->user(),
        );

        $updated->loadCount(['children', 'activeChildren']);

        return new ItemCategoryResource($updated);
    }

    public function bulk(BulkItemCategoryActionRequest $request): JsonResponse
    {
        $action = ItemCategoryBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->categoryService->bulkAction($action, $ids, $request->user());

        return response()->json($result);
    }

    public function children(ItemCategory $itemCategory): AnonymousResourceCollection
    {
        Gate::authorize('view', $itemCategory);

        $children = $itemCategory->children()
            ->with(['parent', 'defaultUnit', 'creator', 'updater'])
            ->withCount(['children', 'activeChildren'])
            ->get();

        return ItemCategoryResource::collection($children);
    }

    public function tree(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemCategory::class);

        $filters = $this->importExportService->extractFilters($request);

        return response()->json([
            'data' => $this->importExportService->buildTreeData($filters, $request),
        ]);
    }

    public function parents(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemCategory::class);

        $excludeId = is_numeric($request->query('exclude_id')) ? (int) $request->query('exclude_id') : null;

        return response()->json([
            'data' => $this->categoryService->getAvailableParents($excludeId),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', ItemCategory::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $filters = $this->importExportService->extractFilters($request);

        $result = $this->importExportService->createExportFile($filters, $format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', ItemCategory::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewItemCategoryImportRequest $request): JsonResponse
    {
        $preview = $this->importExportService->preview(
            $request->file('file'),
            $request->user(),
        );

        return response()->json($preview);
    }

    public function importConfirm(ConfirmItemCategoryImportRequest $request): JsonResponse
    {
        $summary = $this->importExportService->confirm(
            (string) $request->validated('import_token'),
            $request->user(),
        );

        return response()->json([
            'message' => "{$summary['imported_count']} categories imported successfully.",
            ...$summary,
        ]);
    }
}
