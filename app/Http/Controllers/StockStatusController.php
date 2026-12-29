<?php

namespace App\Http\Controllers;

use App\Enums\StockStatusBulkAction;
use App\Http\Requests\StockStatuses\BulkStockStatusActionRequest;
use App\Http\Requests\StockStatuses\ConfirmStockStatusImportRequest;
use App\Http\Requests\StockStatuses\PreviewStockStatusImportRequest;
use App\Http\Requests\StockStatuses\StoreStockStatusRequest;
use App\Http\Requests\StockStatuses\ToggleStockStatusStatusRequest;
use App\Http\Requests\StockStatuses\UpdateStockStatusRequest;
use App\Http\Resources\StockStatusActivityLogResource;
use App\Http\Resources\StockStatusResource;
use App\Models\StockStatus;
use App\Services\StockStatusImportExportService;
use App\Services\StockStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockStatusController extends Controller
{
    public function __construct(
        private readonly StockStatusService $stockStatusService,
        private readonly StockStatusImportExportService $importExportService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StockStatus::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $filters = $this->importExportService->extractFilters($request, true);

        $query = StockStatus::query()
            ->with(['creator', 'updater']);

        $this->importExportService->applyFilters($query, $filters);

        $stockStatuses = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $actor = $request->user();

        return Inertia::render('Masters/StockStatuses/Index', [
            'stockStatuses' => StockStatusResource::collection($stockStatuses),
            'filters' => $filters,
            'summary' => $this->stockStatusService->getSummaryCounts(),
            'nextCodePreview' => $this->stockStatusService->previewNextCode(),
            'can' => [
                'create' => $actor?->can('create', StockStatus::class) ?? false,
                'import' => $actor?->can('import', StockStatus::class) ?? false,
                'export' => $actor?->can('export', StockStatus::class) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockStatus::class);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Masters/StockStatuses/Create', [
            'nextCodePreview' => $this->stockStatusService->previewNextCode(),
        ]);
    }

    public function store(StoreStockStatusRequest $request): RedirectResponse
    {
        $stockStatus = $this->stockStatusService->create(
            $request->validated(),
            $request->user(),
        );

        $message = "Stock status \"{$stockStatus->status_name}\" ({$stockStatus->status_code}) created successfully.";

        if ($request->boolean('save_and_another')) {
            if ($request->boolean('from_modal')) {
                return redirect()->back()->with('success', $message);
            }

            return redirect()
                ->route('masters.stock-statuses.create')
                ->with('success', $message);
        }

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.stock-statuses.index')
            ->with('success', $message);
    }

    public function show(Request $request, StockStatus $stockStatus): Response
    {
        Gate::authorize('view', $stockStatus);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $stockStatus->load([
            'creator',
            'updater',
            'activityLogs' => fn ($q) => $q->with('performer')->limit(100),
        ]);

        $actor = $request->user();

        return Inertia::render('Masters/StockStatuses/Show', [
            'stockStatus' => (new StockStatusResource($stockStatus))->resolve($request),
            'linkedStock' => $this->stockStatusService->getLinkedStock($stockStatus),
            'activityLogs' => StockStatusActivityLogResource::collection($stockStatus->activityLogs)->resolve($request),
            'can' => [
                'update' => $actor?->can('update', $stockStatus) ?? false,
                'delete' => $actor?->can('delete', $stockStatus) ?? false,
                'toggle_status' => $actor?->can('toggleStatus', $stockStatus) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, StockStatus $stockStatus): Response
    {
        Gate::authorize('update', $stockStatus);

        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        $stockStatus->load(['creator', 'updater']);

        return Inertia::render('Masters/StockStatuses/Edit', [
            'stockStatus' => (new StockStatusResource($stockStatus))->resolve($request),
        ]);
    }

    public function update(UpdateStockStatusRequest $request, StockStatus $stockStatus): RedirectResponse
    {
        $updated = $this->stockStatusService->update(
            $stockStatus,
            $request->validated(),
            $request->user(),
        );

        $message = "Stock status \"{$updated->status_name}\" ({$updated->status_code}) updated successfully.";

        if ($request->boolean('from_modal')) {
            return redirect()->back()->with('success', $message);
        }

        return redirect()
            ->route('masters.stock-statuses.show', $updated)
            ->with('success', $message);
    }

    public function toggleStatus(
        ToggleStockStatusStatusRequest $request,
        StockStatus $stockStatus,
    ): RedirectResponse {
        $updated = $this->stockStatusService->toggleStatus(
            $stockStatus,
            $request->validated('status'),
            $request->user(),
        );

        return redirect()
            ->back()
            ->with('success', "Stock status \"{$updated->status_name}\" is now {$updated->status}.");
    }

    public function destroy(Request $request, StockStatus $stockStatus): RedirectResponse
    {
        Gate::authorize('delete', $stockStatus);

        $name = $stockStatus->status_name;
        $code = $stockStatus->status_code;

        $this->stockStatusService->delete($stockStatus, $request->user());

        return redirect()
            ->route('masters.stock-statuses.index')
            ->with('success', "Stock status \"{$name}\" ({$code}) deleted.");
    }

    public function bulk(BulkStockStatusActionRequest $request): RedirectResponse
    {
        $action = StockStatusBulkAction::from($request->validated('action'));
        $ids = $request->validated('ids');

        $result = $this->stockStatusService->bulkAction($action, $ids, $request->user());

        $message = match ($action) {
            StockStatusBulkAction::Activate => "{$result['processed']} stock status(es) activated.",
            StockStatusBulkAction::Deactivate => "{$result['processed']} stock status(es) deactivated.",
            StockStatusBulkAction::Delete => "{$result['processed']} stock status(es) deleted.",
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
        Gate::authorize('viewAny', StockStatus::class);

        $code = (string) $request->query('code', '');
        $ignoreId = $request->query('ignore_id');
        $ignore = is_numeric($ignoreId) ? (int) $ignoreId : null;

        return response()->json([
            'available' => $this->stockStatusService->isCodeAvailable($code, $ignore),
        ]);
    }

    public function checkName(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', StockStatus::class);

        $name = (string) $request->query('name', '');
        $ignoreId = $request->query('ignore_id');
        $ignore = is_numeric($ignoreId) ? (int) $ignoreId : null;

        return response()->json([
            'available' => $this->stockStatusService->isNameAvailable($name, $ignore),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', StockStatus::class);

        $filters = $this->importExportService->extractFilters($request);
        $format = (string) $request->query('format', 'xlsx');

        $result = $this->importExportService->export($filters, $format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importTemplate(Request $request): BinaryFileResponse
    {
        Gate::authorize('import', StockStatus::class);

        $format = (string) $request->query('format', 'xlsx');
        $result = $this->importExportService->createTemplateFile($format);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function importPreview(PreviewStockStatusImportRequest $request): JsonResponse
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
        }
    }

    public function importConfirm(ConfirmStockStatusImportRequest $request): JsonResponse
    {
        try {
            $result = $this->importExportService->confirmImport(
                $request->validated('token'),
                $request->user(),
            );

            return response()->json([
                'message' => "{$result['imported_count']} stock status(es) imported successfully.",
                'imported_count' => $result['imported_count'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }
    }
}
