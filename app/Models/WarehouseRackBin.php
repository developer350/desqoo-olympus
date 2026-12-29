<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseRackBin extends Model
{
    protected $table = 'warehouse_rack_bins';

    protected $fillable = [
        'rack_id',
        'shelf_id',
        'bin_code',
        'bin_name',
        'bin_barcode',
        'max_capacity',
        'description',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rack_id' => 'integer',
            'shelf_id' => 'integer',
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
     * @return BelongsTo<WarehouseRackShelf, $this>
     */
    public function shelf(): BelongsTo
    {
        return $this->belongsTo(WarehouseRackShelf::class, 'shelf_id');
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
     * @param  Builder<WarehouseRackBin>  $query
     * @return Builder<WarehouseRackBin>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
