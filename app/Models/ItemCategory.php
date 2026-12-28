<?php

namespace App\Models;

use App\Enums\ItemType;
use Database\Factories\ItemCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ItemCategory extends Model
{
    /** @use HasFactory<ItemCategoryFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_code',
        'category_name',
        'parent_id',
        'description',
        'category_image',
        'default_item_type',
        'default_unit_id',
        'track_inventory',
        'allow_batch_tracking',
        'allow_serial_tracking',
        'allow_variants',
        'display_order',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'default_item_type' => ItemType::class,
            'track_inventory' => 'boolean',
            'allow_batch_tracking' => 'boolean',
            'allow_serial_tracking' => 'boolean',
            'allow_variants' => 'boolean',
            'category_level' => 'integer',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ItemCategory $category): void {
            if ($category->isDirty('category_name') || empty($category->normalized_name)) {
                $category->normalized_name = self::normalizeName((string) $category->category_name);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name));

        return mb_strtolower($collapsed ?? trim($name), 'UTF-8');
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    /**
     * @return HasMany<ItemCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('display_order')
            ->orderBy('category_name');
    }

    /**
     * @return HasMany<ItemCategory, $this>
     */
    public function activeChildren(): HasMany
    {
        return $this->children()->where('status', 'active');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  Builder<ItemCategory>  $query
     * @return Builder<ItemCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * @param  Builder<ItemCategory>  $query
     * @return Builder<ItemCategory>
     */
    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Collect all non-deleted descendants safely with cycle protection.
     *
     * @return Collection<int, ItemCategory>
     */
    public function allDescendants(): Collection
    {
        $descendants = new Collection;
        $visited = [$this->id => true];
        $queue = [$this->id];

        while ($queue !== []) {
            $children = self::query()
                ->whereIn('parent_id', $queue)
                ->orderBy('display_order')
                ->orderBy('category_name')
                ->get();

            $queue = [];
            foreach ($children as $child) {
                if (isset($visited[$child->id])) {
                    continue;
                }
                $visited[$child->id] = true;
                $descendants->push($child);
                $queue[] = $child->id;
            }
        }

        return $descendants;
    }

    /**
     * @return list<int>
     */
    public function allDescendantIds(): array
    {
        return $this->allDescendants()->pluck('id')->all();
    }

    public function getFullPathAttribute(): string
    {
        $segments = [$this->category_name];
        $visited = [$this->id => true];
        $current = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

        while ($current !== null) {
            if (isset($visited[$current->id])) {
                break;
            }
            $visited[$current->id] = true;
            array_unshift($segments, $current->category_name);
            $current = $current->relationLoaded('parent') ? $current->parent : $current->parent()->first();
        }

        return implode(' > ', $segments);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
