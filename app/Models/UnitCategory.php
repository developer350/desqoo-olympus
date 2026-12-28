<?php

namespace App\Models;

use Database\Factories\UnitCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitCategory extends Model
{
    /** @use HasFactory<UnitCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'category_code',
        'category_name',
        'description',
        'allows_standard_conversion',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'allows_standard_conversion' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (UnitCategory $category): void {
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
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class, 'unit_category_id')
            ->orderBy('display_order')
            ->orderBy('unit_name');
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function activeUnits(): HasMany
    {
        return $this->units()->where('status', 'active');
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
     * @param  Builder<UnitCategory>  $query
     * @return Builder<UnitCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
