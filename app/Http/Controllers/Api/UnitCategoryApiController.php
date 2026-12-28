<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitCategories\StoreUnitCategoryRequest;
use App\Http\Requests\UnitCategories\ToggleUnitCategoryStatusRequest;
use App\Http\Requests\UnitCategories\UpdateUnitCategoryRequest;
use App\Http\Resources\UnitCategoryResource;
use App\Models\UnitCategory;
use App\Services\UnitCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class UnitCategoryApiController extends Controller
{
    public function __construct(
        private readonly UnitCategoryService $unitCategoryService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', UnitCategory::class);

        $query = UnitCategory::query()
            ->with(['creator', 'updater'])
            ->withCount(['units', 'activeUnits']);

        $status = $request->query('status');
        if (is_string($status) && in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        $categories = $query
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get();

        return UnitCategoryResource::collection($categories);
    }

    public function store(StoreUnitCategoryRequest $request): JsonResponse
    {
        $category = $this->unitCategoryService->create(
            $request->validated(),
            $request->user(),
        );

        return (new UnitCategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function show(UnitCategory $unitCategory): UnitCategoryResource
    {
        Gate::authorize('view', $unitCategory);

        $unitCategory->load(['creator', 'updater'])
            ->loadCount(['units', 'activeUnits']);

        return new UnitCategoryResource($unitCategory);
    }

    public function update(UpdateUnitCategoryRequest $request, UnitCategory $unitCategory): UnitCategoryResource
    {
        $updated = $this->unitCategoryService->update(
            $unitCategory,
            $request->validated(),
            $request->user(),
        );

        return new UnitCategoryResource($updated);
    }

    public function destroy(UnitCategory $unitCategory): JsonResponse
    {
        Gate::authorize('delete', $unitCategory);

        $this->unitCategoryService->delete($unitCategory);

        return response()->json([
            'message' => 'Unit category deleted successfully.',
        ]);
    }

    public function toggleStatus(ToggleUnitCategoryStatusRequest $request, UnitCategory $unitCategory): UnitCategoryResource
    {
        $updated = $this->unitCategoryService->toggleStatus(
            $unitCategory,
            $request->validated('status'),
            $request->user(),
        );

        return new UnitCategoryResource($updated);
    }
}
