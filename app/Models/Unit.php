<?php

namespace App\Models;

use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    protected $fillable = [
        'unit_code',
        'unit_name',
        'unit_symbol',
        'is_base_unit',
        'base_unit_id',
        'conversion_factor',
        'is_variable_factor',
        'decimal_precision',
        'allow_decimal_quantity',
        'display_order',
        'description',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_base_unit' => 'boolean',
            'base_unit_id' => 'integer',
            'conversion_factor' => 'string',
            'is_variable_factor' => 'boolean',
            'decimal_precision' => 'integer',
            'allow_decimal_quantity' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Unit $unit): void {
            if ($unit->isDirty('unit_name') || empty($unit->normalized_name)) {
                $unit->normalized_name = self::normalizeName((string) $unit->unit_name);
            }

            if ($unit->isDirty('unit_symbol') || empty($unit->normalized_symbol)) {
                $unit->normalized_symbol = self::normalizeSymbol((string) $unit->unit_symbol);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name));

        return mb_strtolower($collapsed ?? trim($name), 'UTF-8');
    }

    public static function normalizeSymbol(string $symbol): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($symbol));

        return mb_strtolower($collapsed ?? trim($symbol), 'UTF-8');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_unit_id');
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function derivedUnits(): HasMany
    {
        return $this->hasMany(self::class, 'base_unit_id')
            ->orderBy('display_order')
            ->orderBy('unit_name');
    }

    /**
     * @return HasMany<ItemCategory, $this>
     */
    public function itemCategories(): HasMany
    {
        return $this->hasMany(ItemCategory::class, 'default_unit_id');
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
     * @param  Builder<Unit>  $query
     * @return Builder<Unit>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * @param  Builder<Unit>  $query
     * @return Builder<Unit>
     */
    public function scopeBaseUnits(Builder $query): Builder
    {
        return $query->where('is_base_unit', true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
