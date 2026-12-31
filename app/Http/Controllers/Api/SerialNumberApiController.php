<?php

namespace App\Http\Controllers\Api;

use App\Enums\SerialNumberBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\SerialNumbers\BulkSerialNumberActionRequest;
use App\Http\Requests\SerialNumbers\StoreSerialNumberAttachmentRequest;
use App\Http\Requests\SerialNumbers\StoreSerialNumberRequest;
use App\Http\Requests\SerialNumbers\TransitionSerialLifecycleRequest;
use App\Http\Requests\SerialNumbers\UpdateSerialNumberRequest;
use App\Http\Resources\SerialNumberActivityLogResource;
use App\Http\Resources\SerialNumberAttachmentResource;
use App\Http\Resources\SerialNumberResource;
use App\Http\Resources\SerialNumberStatusHistoryResource;
use App\Models\SerialNumber;
use App\Models\SerialNumberAttachment;
use App\Services\SerialNumberImportExportService;
use App\Services\SerialNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SerialNumberApiController extends Controller
{
    public function __construct(
        private readonly SerialNumberService $serialNumberService,
        private readonly SerialNumberImportExportService $importExportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SerialNumber::class);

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

        return SerialNumberResource::collection($serialNumbers)->response();
    }

    /**
     * Selectable serial numbers for inventory/production transactions.
     * Excludes deactivated serial numbers and non-available lifecycle states.
     */
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SerialNumber::class);

        $query = SerialNumber::query()
            ->selectableForTransaction()
            ->whereHas('item', fn ($q) => $q->where('status', 'active'))
            ->with(['item.stockUom', 'warehouse', 'storageLocation', 'rack', 'stockStatus'])
            ->orderBy('serial_number');

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }
        if ($request->filled('search')) {
            $like = '%'.trim((string) $request->query('search')).'%';
            $query->where(function ($q) use ($like): void {
                $q->where('serial_number', 'like', $like)
                    ->orWhere('internal_reference', 'like', $like);
            });
        }

        $items = $query->limit(250)->get();

        return response()->json([
            'data' => SerialNumberResource::collection($items)->resolve($request),
        ]);
    }

    public function store(StoreSerialNumberRequest $request): JsonResponse
    {
        $serial = $this->serialNumberService->create(
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new SerialNumberResource($serial))->resolve($request),
            'message' => "Serial number \"{$serial->serial_number}\" created successfully.",
        ], 201);
    }

    public function show(Request $request, SerialNumber $serialNumber): JsonResponse
    {
        Gate::authorize('view', $serialNumber);

        $serialNumber->load([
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

        return response()->json([
            'data' => (new SerialNumberResource($serialNumber))->resolve($request),
        ]);
    }

    public function update(UpdateSerialNumberRequest $request, SerialNumber $serialNumber): JsonResponse
    {
        $updated = $this->serialNumberService->update(
            $serialNumber,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new SerialNumberResource($updated))->resolve($request),
            'message' => "Serial number \"{$updated->serial_number}\" updated successfully.",
        ]);
    }

    public function destroy(Request $request, SerialNumber $serialNumber): JsonResponse
    {
        Gate::authorize('delete', $serialNumber);

        $this->serialNumberService->delete($serialNumber, $request->user());

        return response()->json([
            'message' => 'Serial number deleted successfully.',
        ]);
    }

    public function transitionStatus(TransitionSerialLifecycleRequest $request, SerialNumber $serialNumber): JsonResponse
    {
        $updated = $this->serialNumberService->transitionLifecycle(
            $serialNumber,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => (new SerialNumberResource($updated))->resolve($request),
            'message' => "Serial number transitioned to {$updated->lifecycle_status->label()}.",
        ]);
    }

    public function bulk(BulkSerialNumberActionRequest $request): JsonResponse
    {
        $action = SerialNumberBulkAction::from((string) $request->validated('action'));
        $ids = array_map('intval', (array) $request->validated('ids'));

        return response()->json(
            $this->serialNumberService->bulkAction($action, $ids, $request->user()),
        );
    }

    public function statusHistory(Request $request, SerialNumber $serialNumber): JsonResponse
    {
        Gate::authorize('view', $serialNumber);

        $histories = $serialNumber->statusHistories()
            ->with([
                'fromWarehouse',
                'toWarehouse',
                'fromStorageLocation',
                'toStorageLocation',
                'fromRack',
                'toRack',
                'fromStockStatus',
                'toStockStatus',
                'changer',
            ])
            ->paginate(25);

        return SerialNumberStatusHistoryResource::collection($histories)->response();
    }

    public function activityLogs(Request $request, SerialNumber $serialNumber): JsonResponse
    {
        Gate::authorize('view', $serialNumber);

        $logs = $serialNumber->activityLogs()->with('performer')->paginate(25);

        return SerialNumberActivityLogResource::collection($logs)->response();
    }

    public function storeAttachment(StoreSerialNumberAttachmentRequest $request, SerialNumber $serialNumber): JsonResponse
    {
        $attachment = $this->serialNumberService->storeAttachment(
            $serialNumber,
            $request->file('file'),
            $request->user(),
        );

        return response()->json([
            'data' => (new SerialNumberAttachmentResource($attachment))->resolve($request),
            'message' => 'Attachment uploaded successfully.',
        ], 201);
    }

    public function destroyAttachment(Request $request, SerialNumber $serialNumber, SerialNumberAttachment $attachment): JsonResponse
    {
        Gate::authorize('update', $serialNumber);

        if ($attachment->serial_number_id !== $serialNumber->id) {
            abort(404);
        }

        $this->serialNumberService->deleteAttachment($serialNumber, $attachment, $request->user());

        return response()->json(['message' => 'Attachment removed.']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('export', SerialNumber::class);

        $filters = $this->importExportService->extractFilters($request, false);
        $format = strtolower((string) $request->query('format', 'xlsx'));

        return $this->importExportService->export($filters, $format);
    }
}
