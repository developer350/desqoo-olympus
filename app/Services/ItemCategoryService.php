<?php

namespace App\Services;

use App\Enums\ItemCategoryBulkAction;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ItemCategoryService
{
    public const SEQUENCE_KEY = 'item_category';

    public const MAX_DEPTH = 20;

    public const MAX_SEQUENCE_NUMBER = 99999999;

    /**
     * Future tables that may reference item_categories.id.
     *
     * @var list<string>
     */
    private const DEPENDENT_TABLES = [
        'items',
        'stock_ledgers',
        'inventory_items',
        'bom_items',
        'production_orders',
    ];

    /** @var \WeakMap<object, array<string, bool>>|null */
    private static ?\WeakMap $requestSchemaCache = null;

    public function previewNextCode(): string
    {
        $sequence = DB::table('code_sequences')
            ->where('key', self::SEQUENCE_KEY)
            ->first();

        $maxExisting = $this->findMaxExistingCodeNumber();
        $current = $sequence !== null ? (int) $sequence->last_number : 0;

        return sprintf('CAT-%03d', max($current, $maxExisting) + 1);
    }

    public function generateNextCode(): string
    {
        return DB::transaction(function (): string {
            DB::table('code_sequences')->insertOrIgnore([
                'key' => self::SEQUENCE_KEY,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();

            $maxExisting = $this->findMaxExistingCodeNumber();
            $current = $sequence !== null ? (int) $sequence->last_number : 0;
            $next = max($current, $maxExisting) + 1;

            if ($next > self::MAX_SEQUENCE_NUMBER) {
                throw new \RuntimeException('Category code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('CAT-%03d', $next);
        });
    }

    public function reconcileCodeSequence(): void
    {
        DB::transaction(function (): void {
            DB::table('code_sequences')->insertOrIgnore([
                'key' => self::SEQUENCE_KEY,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();

            $maxExisting = $this->findMaxExistingCodeNumber();
            $current = $sequence !== null ? (int) $sequence->last_number : 0;

            if ($maxExisting > $current) {
                DB::table('code_sequences')
                    ->where('key', self::SEQUENCE_KEY)
                    ->update([
                        'last_number' => $maxExisting,
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    private function findMaxExistingCodeNumber(): int
    {
        $codes = ItemCategory::withTrashed()
            ->where('category_code', 'like', 'CAT-%')
            ->pluck('category_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^CAT-(\d+)$/', $code, $matches) === 1) {
                if (strlen($matches[1]) > 8) {
                    continue;
                }
                $num = (int) $matches[1];
                if ($num <= self::MAX_SEQUENCE_NUMBER && $num > $max) {
                    $max = $num;
                }
            }
        }

        return $max;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?UploadedFile $image = null): ItemCategory
    {
        $uploadedPath = null;

        try {
            if ($image !== null) {
                $uploadedPath = $this->storeImage($image);
            }

            return DB::transaction(function () use ($data, $actor, $uploadedPath): ItemCategory {
                $name = trim((string) ($data['category_name'] ?? ''));
                $normalizedName = ItemCategory::normalizeName($name);
                $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;

                $parent = $this->resolveAndValidateParent($parentId, null, true);
                $this->assertUniqueSiblingName($normalizedName, $parentId, null);

                $code = isset($data['category_code']) && trim((string) $data['category_code']) !== ''
                    ? strtoupper(trim((string) $data['category_code']))
                    : $this->generateNextCode();

                $this->assertValidAndUniqueCode($code);

                $defaultUnitId = isset($data['default_unit_id']) && $data['default_unit_id'] !== '' ? (int) $data['default_unit_id'] : null;
                if ($defaultUnitId !== null) {
                    $defaultUnit = Unit::query()->whereKey($defaultUnitId)->lockForUpdate()->first();
                    if ($defaultUnit === null || ! $defaultUnit->isActive()) {
                        throw ValidationException::withMessages([
                            'default_unit_id' => 'The selected default unit must be active.',
                        ]);
                    }
                }

                $category = new ItemCategory([
                    'category_code' => $code,
                    'category_name' => $name,
                    'parent_id' => $parent?->id,
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'category_image' => $uploadedPath,
                    'default_item_type' => $data['default_item_type'] ?? null ?: null,
                    'default_unit_id' => $defaultUnitId,
                    'track_inventory' => (bool) ($data['track_inventory'] ?? true),
                    'allow_batch_tracking' => (bool) ($data['allow_batch_tracking'] ?? false),
                    'allow_serial_tracking' => (bool) ($data['allow_serial_tracking'] ?? false),
                    'allow_variants' => (bool) ($data['allow_variants'] ?? false),
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'remarks' => $this->nullableTrim($data['remarks'] ?? null),
                    'status' => $data['status'] ?? 'active',
                ]);
                $category->forceFill([
                    'normalized_name' => $normalizedName,
                    'category_level' => $parent !== null ? $parent->category_level + 1 : 1,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $category->save();

                $this->reconcileCodeSequence();

                return $category->load(['parent', 'defaultUnit', 'creator', 'updater']);
            });
        } catch (Throwable $e) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        ItemCategory $category,
        array $data,
        User $actor,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): ItemCategory {
        $uploadedPath = null;
        $oldImagePath = $category->category_image;

        try {
            if ($image !== null) {
                $uploadedPath = $this->storeImage($image);
            }

            return DB::transaction(function () use ($category, $data, $actor, $uploadedPath, $removeImage, $oldImagePath): ItemCategory {
                $name = trim((string) ($data['category_name'] ?? $category->category_name));
                $normalizedName = ItemCategory::normalizeName($name);

                $hasParentKey = array_key_exists('parent_id', $data);
                $parentId = $hasParentKey
                    ? ($data['parent_id'] !== null && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null)
                    : $category->parent_id;

                $parentChanged = $parentId !== $category->parent_id;
                $parent = $this->resolveAndValidateParent($parentId, $category, $parentChanged);
                $this->assertUniqueSiblingName($normalizedName, $parentId, $category->id);

                $newLevel = $parent !== null ? $parent->category_level + 1 : 1;
                $levelChanged = $newLevel !== $category->category_level;

                $newImagePath = $oldImagePath;
                if ($uploadedPath !== null) {
                    $newImagePath = $uploadedPath;
                } elseif ($removeImage) {
                    $newImagePath = null;
                }

                $defaultUnitId = array_key_exists('default_unit_id', $data)
                    ? ($data['default_unit_id'] !== null && $data['default_unit_id'] !== '' ? (int) $data['default_unit_id'] : null)
                    : $category->default_unit_id;

                if ($defaultUnitId !== null && $defaultUnitId !== $category->default_unit_id) {
                    $defaultUnit = Unit::query()->whereKey($defaultUnitId)->lockForUpdate()->first();
                    if ($defaultUnit === null || ! $defaultUnit->isActive()) {
                        throw ValidationException::withMessages([
                            'default_unit_id' => 'The selected default unit must be active.',
                        ]);
                    }
                }

                $updatePayload = [
                    'category_name' => $name,
                    'parent_id' => $parent?->id,
                    'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $category->description,
                    'category_image' => $newImagePath,
                    'default_item_type' => array_key_exists('default_item_type', $data) ? ($data['default_item_type'] ?: null) : $category->default_item_type,
                    'default_unit_id' => $defaultUnitId,
                    'track_inventory' => array_key_exists('track_inventory', $data) ? (bool) $data['track_inventory'] : $category->track_inventory,
                    'allow_batch_tracking' => array_key_exists('allow_batch_tracking', $data) ? (bool) $data['allow_batch_tracking'] : $category->allow_batch_tracking,
                    'allow_serial_tracking' => array_key_exists('allow_serial_tracking', $data) ? (bool) $data['allow_serial_tracking'] : $category->allow_serial_tracking,
                    'allow_variants' => array_key_exists('allow_variants', $data) ? (bool) $data['allow_variants'] : $category->allow_variants,
                    'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $category->display_order,
                    'remarks' => array_key_exists('remarks', $data) ? $this->nullableTrim($data['remarks']) : $category->remarks,
                    'status' => $data['status'] ?? $category->status,
                ];

                $category->fill($updatePayload);
                $category->forceFill([
                    'normalized_name' => $normalizedName,
                    'category_level' => $newLevel,
                    'updated_by' => $actor->id,
                ]);
                $category->save();

                if ($levelChanged) {
                    $this->cascadeUpdateLevels($category);
                }

                if ($oldImagePath !== null && $oldImagePath !== $newImagePath) {
                    DB::afterCommit(static function () use ($oldImagePath): void {
                        Storage::disk('public')->delete($oldImagePath);
                    });
                }

                return $category->fresh(['parent', 'defaultUnit', 'creator', 'updater']) ?? $category;
            });
        } catch (Throwable $e) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }
            throw $e;
        }
    }

    public function toggleStatus(ItemCategory $category, ?string $status, User $actor): ItemCategory
    {
        $nextStatus = $status ?? ($category->status === 'active' ? 'inactive' : 'active');

        $category->forceFill([
            'status' => $nextStatus,
            'updated_by' => $actor->id,
        ])->save();

        return $category->fresh(['parent', 'defaultUnit', 'creator', 'updater']) ?? $category;
    }

    public function delete(ItemCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $locked = ItemCategory::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            $blocker = $this->getDeletionBlocker($locked);
            if ($blocker !== null) {
                throw ValidationException::withMessages([
                    'category' => $blocker,
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{processed: int, skipped: int, message: string, tone: 'success'|'warning'}
     */
    public function bulkAction(ItemCategoryBulkAction $action, array $ids, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($action, $uniqueIds, $actor): array {
            $categories = ItemCategory::query()
                ->whereIn('id', $uniqueIds)
                ->lockForUpdate()
                ->get();

            $processed = 0;
            $skipped = 0;

            foreach ($categories as $category) {
                if ($action === ItemCategoryBulkAction::Activate) {
                    if ($category->status === 'active') {
                        $skipped++;

                        continue;
                    }
                    $category->forceFill([
                        'status' => 'active',
                        'updated_by' => $actor->id,
                    ])->save();
                    $processed++;
                } elseif ($action === ItemCategoryBulkAction::Deactivate) {
                    if ($category->status === 'inactive') {
                        $skipped++;

                        continue;
                    }
                    $category->forceFill([
                        'status' => 'inactive',
                        'updated_by' => $actor->id,
                    ])->save();
                    $processed++;
                } elseif ($action === ItemCategoryBulkAction::Delete) {
                    if ($this->getDeletionBlocker($category) !== null) {
                        $skipped++;

                        continue;
                    }
                    $category->delete();
                    $processed++;
                }
            }

            $verb = match ($action) {
                ItemCategoryBulkAction::Activate => 'activated',
                ItemCategoryBulkAction::Deactivate => 'deactivated',
                ItemCategoryBulkAction::Delete => 'deleted',
            };

            if ($processed === 0) {
                return [
                    'processed' => 0,
                    'skipped' => $skipped,
                    'tone' => 'warning',
                    'message' => "No categories were {$verb} ({$skipped} skipped).",
                ];
            }

            $message = "{$processed} ".($processed === 1 ? 'category' : 'categories')." {$verb} successfully.";
            if ($skipped > 0) {
                $message .= " {$skipped} skipped.";
            }

            return [
                'processed' => $processed,
                'skipped' => $skipped,
                'tone' => $skipped > 0 ? 'warning' : 'success',
                'message' => $message,
            ];
        });
    }

    public function getDeletionBlocker(ItemCategory $category): ?string
    {
        if ($category->children()->exists()) {
            return 'Cannot delete a category that has subcategories. Please delete or reassign subcategories first.';
        }

        $linkedItemsCount = $this->countLinkedItems($category);
        if ($linkedItemsCount > 0) {
            return 'Cannot delete a category that is linked to existing inventory, BOM, or production records.';
        }

        return null;
    }

    public function countLinkedItems(ItemCategory $category): int
    {
        $total = 0;

        foreach (self::DEPENDENT_TABLES as $table) {
            if (! $this->hasTable($table)) {
                continue;
            }

            $column = null;
            if ($this->hasColumn($table, 'category_id')) {
                $column = 'category_id';
            } elseif ($this->hasColumn($table, 'item_category_id')) {
                $column = 'item_category_id';
            }

            if ($column === null) {
                continue;
            }

            $query = DB::table($table)->where($column, $category->id);
            if ($this->hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $total += $query->count();
        }

        return $total;
    }

    /**
     * @return array{total: int, active: int, inactive: int, parents: int, subcategories: int}
     */
    public function getSummaryCounts(): array
    {
        $base = ItemCategory::query();

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
            'inactive' => (clone $base)->where('status', 'inactive')->count(),
            'parents' => (clone $base)->whereNull('parent_id')->count(),
            'subcategories' => (clone $base)->whereNotNull('parent_id')->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAvailableParents(?int $excludeId = null): array
    {
        $excludedIds = [];
        if ($excludeId !== null) {
            $excludedIds[] = $excludeId;
            $target = ItemCategory::query()->find($excludeId);
            if ($target !== null) {
                $excludedIds = array_merge($excludedIds, $target->allDescendantIds());
            }
        }

        $categories = ItemCategory::query()
            ->active()
            ->when($excludedIds !== [], fn ($q) => $q->whereNotIn('id', $excludedIds))
            ->with('parent')
            ->orderBy('category_level')
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get();

        return $categories->map(static fn (ItemCategory $cat): array => [
            'id' => $cat->id,
            'category_code' => $cat->category_code,
            'category_name' => $cat->category_name,
            'category_level' => $cat->category_level,
            'full_path' => $cat->full_path,
        ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAvailableUnits(?int $includeUnitId = null): array
    {
        if (! $this->hasTable('units')) {
            return [];
        }

        $units = Unit::query()
            ->where(function ($query) use ($includeUnitId): void {
                $query->where('status', 'active');
                if ($includeUnitId !== null) {
                    $query->orWhere('id', $includeUnitId);
                }
            })
            ->orderBy('display_order')
            ->orderBy('unit_name')
            ->get();

        return $units->map(static fn (Unit $unit): array => [
            'id' => $unit->id,
            'name' => $unit->unit_name,
            'code' => $unit->unit_code,
            'unit_symbol' => $unit->unit_symbol,
            'category_name' => 'Units',
            'status' => $unit->status,
        ])->all();
    }

    private function resolveAndValidateParent(?int $parentId, ?ItemCategory $current, bool $requireActiveParent): ?ItemCategory
    {
        if ($parentId === null) {
            return null;
        }

        if ($current !== null && $parentId === $current->id) {
            throw ValidationException::withMessages([
                'parent_id' => 'A category cannot be its own parent.',
            ]);
        }

        $parent = ItemCategory::query()->find($parentId);
        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'The selected parent category does not exist.',
            ]);
        }

        if ($requireActiveParent && $parent->status !== 'active') {
            throw ValidationException::withMessages([
                'parent_id' => 'The selected parent category must be active.',
            ]);
        }

        if ($current !== null && in_array($parent->id, $current->allDescendantIds(), true)) {
            throw ValidationException::withMessages([
                'parent_id' => 'Circular hierarchy detected: a category cannot be moved under its own descendant.',
            ]);
        }

        $newLevel = $parent->category_level + 1;
        $subtreeDepth = $current !== null ? $this->getSubtreeDepth($current) : 1;
        if (($newLevel + $subtreeDepth - 1) > self::MAX_DEPTH) {
            throw ValidationException::withMessages([
                'parent_id' => 'Maximum category hierarchy depth ('.self::MAX_DEPTH.') exceeded.',
            ]);
        }

        return $parent;
    }

    private function getSubtreeDepth(ItemCategory $root): int
    {
        $maxLevel = $root->category_level;
        foreach ($root->allDescendants() as $descendant) {
            if ($descendant->category_level > $maxLevel) {
                $maxLevel = $descendant->category_level;
            }
        }

        return max(1, $maxLevel - $root->category_level + 1);
    }

    private function hasTable(string $table): bool
    {
        return $this->rememberSchemaCheck("table:{$table}", static fn (): bool => Schema::hasTable($table));
    }

    private function hasColumn(string $table, string $column): bool
    {
        return $this->rememberSchemaCheck("col:{$table}.{$column}", static fn (): bool => Schema::hasColumn($table, $column));
    }

    /**
     * @param  callable(): bool  $resolver
     */
    private function rememberSchemaCheck(string $key, callable $resolver): bool
    {
        if (! app()->bound('request')) {
            return $resolver();
        }

        $request = request();
        self::$requestSchemaCache ??= new \WeakMap;

        $cache = self::$requestSchemaCache[$request] ?? [];
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $value = $resolver();
        $cache[$key] = $value;
        self::$requestSchemaCache[$request] = $cache;

        return $value;
    }

    private function assertValidAndUniqueCode(string $code, ?int $ignoreId = null): void
    {
        if (preg_match('/^CAT-(\d+)$/i', $code, $codeMatches) === 1 && (strlen($codeMatches[1]) > 8 || (int) $codeMatches[1] >= 90000000)) {
            throw ValidationException::withMessages([
                'category_code' => 'The CAT- numeric suffix must be less than 90000000.',
            ]);
        }

        $exists = ItemCategory::withTrashed()
            ->where('category_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'category_code' => 'The category code has already been taken.',
            ]);
        }
    }

    private function assertUniqueSiblingName(string $normalizedName, ?int $parentId, ?int $ignoreId): void
    {
        $query = ItemCategory::query()
            ->where('normalized_name', $normalizedName);

        if ($parentId === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parentId);
        }

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            $message = $parentId === null
                ? 'A category with this name already exists.'
                : 'A category with this name already exists under the selected parent.';

            throw ValidationException::withMessages([
                'category_name' => $message,
            ]);
        }
    }

    private function cascadeUpdateLevels(ItemCategory $root): void
    {
        $visited = [$root->id => true];
        $queue = [['id' => $root->id, 'level' => $root->category_level]];

        while ($queue !== []) {
            $nextQueue = [];
            foreach ($queue as $node) {
                $children = ItemCategory::query()
                    ->where('parent_id', $node['id'])
                    ->get();

                foreach ($children as $child) {
                    if (isset($visited[$child->id])) {
                        continue;
                    }
                    $visited[$child->id] = true;
                    $expectedLevel = $node['level'] + 1;
                    if ($child->category_level !== $expectedLevel) {
                        $child->forceFill(['category_level' => $expectedLevel])->save();
                    }
                    $nextQueue[] = ['id' => $child->id, 'level' => $expectedLevel];
                }
            }
            $queue = $nextQueue;
        }
    }

    private function storeImage(UploadedFile $image): string
    {
        $extension = strtolower($image->extension() ?: $image->getClientOriginalExtension() ?: 'png');
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        if (! in_array($extension, ['jpg', 'png', 'webp'], true)) {
            $extension = 'png';
        }

        $filename = Str::uuid()->toString().'.'.$extension;
        $path = $image->storeAs('item-categories', $filename, 'public');

        if ($path === false) {
            throw new \RuntimeException('Failed to store category image.');
        }

        return $path;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
