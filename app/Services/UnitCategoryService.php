<?php

namespace App\Services;

use App\Models\UnitCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnitCategoryService
{
    public const SEQUENCE_KEY = 'unit_category';

    public const MAX_SEQUENCE_NUMBER = 99999999;

    public function previewNextCode(): string
    {
        $sequence = DB::table('code_sequences')
            ->where('key', self::SEQUENCE_KEY)
            ->first();

        $maxExisting = $this->findMaxExistingCodeNumber();
        $current = $sequence !== null ? (int) $sequence->last_number : 0;

        return sprintf('UCAT-%03d', max($current, $maxExisting) + 1);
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
                throw new \RuntimeException('Unit category code sequence has reached its maximum allowed limit.');
            }

            DB::table('code_sequences')
                ->where('key', self::SEQUENCE_KEY)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('UCAT-%03d', $next);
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
        $codes = UnitCategory::query()
            ->where('category_code', 'like', 'UCAT-%')
            ->pluck('category_code');

        $max = 0;
        foreach ($codes as $code) {
            if (is_string($code) && preg_match('/^UCAT-(\d+)$/', $code, $matches) === 1) {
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
    public function create(array $data, User $actor): UnitCategory
    {
        return DB::transaction(function () use ($data, $actor): UnitCategory {
            $name = trim((string) ($data['category_name'] ?? ''));
            $normalizedName = UnitCategory::normalizeName($name);

            $this->assertUniqueName($normalizedName, null);

            $code = isset($data['category_code']) && trim((string) $data['category_code']) !== ''
                ? strtoupper(trim((string) $data['category_code']))
                : $this->generateNextCode();

            $this->assertValidAndUniqueCode($code);

            $category = new UnitCategory([
                'category_code' => $code,
                'category_name' => $name,
                'description' => $this->nullableTrim($data['description'] ?? null),
                'allows_standard_conversion' => (bool) ($data['allows_standard_conversion'] ?? true),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'status' => $data['status'] ?? 'active',
            ]);
            $category->forceFill([
                'normalized_name' => $normalizedName,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $category->save();

            $this->reconcileCodeSequence();

            return $category->load(['creator', 'updater'])->loadCount(['units', 'activeUnits']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(UnitCategory $category, array $data, User $actor): UnitCategory
    {
        return DB::transaction(function () use ($category, $data, $actor): UnitCategory {
            $name = trim((string) ($data['category_name'] ?? $category->category_name));
            $normalizedName = UnitCategory::normalizeName($name);

            $this->assertUniqueName($normalizedName, $category->id);

            $nextStatus = (string) ($data['status'] ?? $category->status);
            if ($nextStatus === 'inactive' && $category->status === 'active' && $category->activeUnits()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot deactivate a unit category that still has active units.',
                ]);
            }

            $category->fill([
                'category_name' => $name,
                'description' => array_key_exists('description', $data) ? $this->nullableTrim($data['description']) : $category->description,
                'allows_standard_conversion' => array_key_exists('allows_standard_conversion', $data)
                    ? (bool) $data['allows_standard_conversion']
                    : $category->allows_standard_conversion,
                'display_order' => array_key_exists('display_order', $data)
                    ? (int) $data['display_order']
                    : $category->display_order,
                'status' => $nextStatus,
            ]);
            $category->forceFill([
                'normalized_name' => $normalizedName,
                'updated_by' => $actor->id,
            ]);
            $category->save();

            return ($category->fresh(['creator', 'updater']) ?? $category)->loadCount(['units', 'activeUnits']);
        });
    }

    public function toggleStatus(UnitCategory $category, ?string $status, User $actor): UnitCategory
    {
        return DB::transaction(function () use ($category, $status, $actor): UnitCategory {
            $locked = UnitCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $nextStatus = $status ?? ($locked->status === 'active' ? 'inactive' : 'active');

            if ($nextStatus === 'inactive' && $locked->activeUnits()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot deactivate a unit category that has active units. Deactivate or reassign its units first.',
                ]);
            }

            $locked->forceFill([
                'status' => $nextStatus,
                'updated_by' => $actor->id,
            ])->save();

            return ($locked->fresh(['creator', 'updater']) ?? $locked)->loadCount(['units', 'activeUnits']);
        });
    }

    public function delete(UnitCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $locked = UnitCategory::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            if ($locked->units()->exists()) {
                throw ValidationException::withMessages([
                    'unit_category' => 'Cannot delete a unit category that has units assigned to it.',
                ]);
            }

            $locked->delete();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAvailableCategories(?int $includeId = null): array
    {
        $categories = UnitCategory::query()
            ->where(function ($query) use ($includeId): void {
                $query->where('status', 'active');
                if ($includeId !== null) {
                    $query->orWhere('id', $includeId);
                }
            })
            ->orderBy('display_order')
            ->orderBy('category_name')
            ->get();

        return $categories->map(static fn (UnitCategory $cat): array => [
            'id' => $cat->id,
            'category_code' => $cat->category_code,
            'category_name' => $cat->category_name,
            'allows_standard_conversion' => (bool) $cat->allows_standard_conversion,
            'status' => $cat->status,
        ])->values()->all();
    }

    private function assertValidAndUniqueCode(string $code, ?int $ignoreId = null): void
    {
        if (preg_match('/^UCAT-(\d+)$/i', $code, $matches) === 1 && (strlen($matches[1]) > 8 || (int) $matches[1] >= 90000000)) {
            throw ValidationException::withMessages([
                'category_code' => 'The UCAT- numeric suffix must be less than 90000000.',
            ]);
        }

        $exists = UnitCategory::query()
            ->where('category_code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'category_code' => 'The unit category code has already been taken.',
            ]);
        }
    }

    private function assertUniqueName(string $normalizedName, ?int $ignoreId): void
    {
        $exists = UnitCategory::query()
            ->where('normalized_name', $normalizedName)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'category_name' => 'A unit category with this name already exists.',
            ]);
        }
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
