<?php

namespace App\Http\Controllers;

use App\Enums\ItemCategoryBulkAction;
use App\Enums\ItemType;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItemCategoryController extends Controller
{
    public function __construct(
        private readonly ItemCategoryService $categoryService,
        private readonly ItemCategoryImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ItemCategory::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = ItemCategory::query()
            ->with(['parent', 'defaultUnit', 'creator', 'updater'])
            ->withCount(['children', 'activeChildren']);

        $this->importExportService->applyFilters($query, $filters);

        $categories = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $treeNodes = $filters['view'] === 'tree'
            ? $this->importExportService->buildTreeData($filters, $request)
            : [];
        $actor = $request->user();

        return Inertia::render('Masters/ItemCategories/Index', [
            'categories' => ItemCategoryResource::collection($categories),
            'tree' => $treeNodes,
            'filters' => $filters,
            'summary' => $this->categoryService->getSummaryCounts(),
            'itemTypes' => ItemType::options(),
            'parentOptions' => $this->categoryService->getAvailableParents(),
            'unitOptions' => $this->categoryService->getAvailableUnits(),
            'nextCodePreview' => $this->categoryService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', ItemCategory::class) ?? false,
                'import' => $actor?->can('import', ItemCategory::class) ?? false,
                'export' => $actor?->can('export', ItemCategory::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ItemCategory::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $rawParentId = $request->query('parent_id');
        $preselectedParentId = is_numeric($rawParentId) ? (int) $rawParentId : null;

        return Inertia::render('Masters/ItemCategories/Create', [
            'nextCodePreview' => $this->categoryService->previewNextCode(),
            'parentOptions' => $this->categoryService->getAvailableParents(),
            'itemTypes' => ItemType::options(),
            'unitOptions' => $this->categoryService->getAvailableUnits(),
            'preselectedParentId' => $preselectedParentId,
        ]);
    }

    public function store(StoreItemCategoryRequest $request): RedirectResponse
    {
        $category = $this->categoryService->create(
            $request->validated(),
            $request->user(),
            $request->file('category_image'),
        );

        $message = "Category \"{$category->category_name}\" ({$category->category_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()
                    ->back()
                    ->with('success', $message);
            }

            return redirect()
                ->route('masters.item-categories.create')
                ->with('success', $message);
        }

        return redirect()
            ->route('masters.item-categories.index')
            ->with('success', $message);
    }

    public function show(Request $request, ItemCategory $itemCategory): Response
    {
        Gate::authorize('view', $itemCategory);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $itemCategory->load(['parent', 'defaultUnit', 'creator', 'updater', 'children' => fn ($q) => $q->withCount('children')])
            ->loadCount(['children', 'activeChildren']);

        $actor = $request->user();

        return Inertia::render('Masters/ItemCategories/Show', [
            'category' => (new ItemCategoryResource($itemCategory))->resolve($request),
            'children' => ItemCategoryResource::collection($itemCategory->children)->resolve($request),
            'can' => [
                'create' => $actor?->can('create', ItemCategory::class) ?? false,
                'update' => $actor?->can('update', $itemCategory) ?? false,
                'delete' => $actor?->can('delete', $itemCategory) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $itemCategory) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, ItemCategory $itemCategory): Response
    {
        Gate::authorize('update', $itemCategory);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $itemCategory->load(['parent', 'defaultUnit', 'creator', 'updater'])
            ->loadCount(['children', 'activeChildren']);

        return Inertia::render('Masters/ItemCategories/Edit', [
            'category' => (new ItemCategoryResource($itemCategory))->resolve($request),
            'parentOptions' => $this->categoryService->getAvailableParents($itemCategory->id),
            'itemTypes' => ItemType::options(),
            'unitOptions' => $this->categoryService->getAvailableUnits($itemCategory->default_unit_id),
        ]);
    }

    public function update(UpdateItemCategoryRequest $request, ItemCategory $itemCategory): RedirectResponse
    {
        $updated = $this->categoryService->update(
            $itemCategory,
            $request->validated(),
            $request->user(),
            $request->file('category_image'),
            $request->boolean('remove_image'),
        );

        return redirect()
            ->route('masters.item-categories.index')
            ->with('success', "Category \"{$updated->category_name}\" updated successfully.");
    }

    public function destroy(ItemCategory $itemCategory): RedirectResponse
    {
        Gate::authorize('delete', $itemCategory);

        try {
            $id = $itemCategory->id;
            $name = $itemCategory->category_name;
            $this->categoryService->delete($itemCategory);

            if (Str::contains(url()->previous(), "/masters/item-categories/{$id}")) {
                return redirect()
                    ->route('masters.item-categories.index')
                    ->with('success', "Category \"{$name}\" deleted successfully.");
            }

            return redirect()
                ->back()
                ->with('success', "Category \"{$name}\" deleted successfully.");
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'Unable to delete category.';

            return redirect()
                ->back()
                ->with('error', $message);
        }
    }

    public function toggleStatus(ToggleItemCategoryStatusRequest $request, ItemCategory $itemCategory): RedirectResponse
    {
        $updated = $this->categoryService->toggleStatus(
            $itemCategory,
            $request->validated('status'),
            $request->user(),
        );

        $verb = $updated->status === 'active' ? 'activated' : 'deactivated';

        return redirect()
            ->back()
            ->with('success', "Category \"{$updated->category_name}\" {$verb} successfully.");
    }

    public function bulk(BulkItemCategoryActionRequest $request): RedirectResponse
    {
        $action = ItemCategoryBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        $result = $this->categoryService->bulkAction($action, $ids, $request->user());

        return redirect()
            ->back()
            ->with($result['tone'], $result['message']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', ItemCategory::class);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $filters = $this->importExportService->extractFilters($request, true);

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

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ItemCategory::class);

        $rawCode = $request->query('code', '');
        $code = is_string($rawCode) ? strtoupper(trim($rawCode)) : '';
        $ignoreId = is_numeric($request->query('ignore_id')) ? (int) $request->query('ignore_id') : null;

        if ($code === '') {
            return response()->json(['exists' => false]);
        }

        $exists = ItemCategory::withTrashed()
            ->where('category_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? "Category code '{$code}' already exists." : null,
        ]);
    }
}
