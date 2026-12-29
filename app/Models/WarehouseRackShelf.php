<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseRackShelf extends Model
{
    protected $table = 'warehouse_rack_shelves';

    protected $fillable = [
        'rack_id',
        'shelf_code',
        'shelf_name',
        'level_number',
        'max_weight',
        'max_capacity',
        'description',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rack_id' => 'integer',
            'level_number' => 'integer',
            'max_weight' => 'decimal:3',
            'max_capacity' => 'decimal:3',
            'display_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'rack_id');
    }

    /**
     * @return HasMany<WarehouseRackBin, $this>
     */
    public function bins(): HasMany
    {
        return $this->hasMany(WarehouseRackBin::class, 'shelf_id')
            ->orderBy('display_order')
            ->orderBy('bin_code');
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
     * @param  Builder<WarehouseRackShelf>  $query
     * @return Builder<WarehouseRackShelf>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
