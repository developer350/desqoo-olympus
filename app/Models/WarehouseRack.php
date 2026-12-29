<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseRack extends Model
{
    protected $fillable = [
        'warehouse_id',
        'storage_location_id',
        'rack_code',
        'rack_name',
        'rack_type',
        'aisle',
        'shelf_count',
        'bin_count',
        'description',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'storage_location_id' => 'integer',
            'shelf_count' => 'integer',
            'bin_count' => 'integer',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseRack $rack): void {
            if ($rack->isDirty('rack_name') || empty($rack->normalized_name)) {
                $rack->normalized_name = Warehouse::normalizeName((string) $rack->rack_name);
            }
        });
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /**
     * @return BelongsTo<WarehouseStorageLocation, $this>
     */
    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseStorageLocation::class, 'storage_location_id');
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
     * @param  Builder<WarehouseRack>  $query
     * @return Builder<WarehouseRack>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
