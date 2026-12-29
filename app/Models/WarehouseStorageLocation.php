<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseStorageLocation extends Model
{
    protected $fillable = [
        'warehouse_id',
        'location_code',
        'location_name',
        'location_type',
        'description',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseStorageLocation $location): void {
            if ($location->isDirty('location_name') || empty($location->normalized_name)) {
                $location->normalized_name = Warehouse::normalizeName((string) $location->location_name);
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
     * @return HasMany<WarehouseRack, $this>
     */
    public function racks(): HasMany
    {
        return $this->hasMany(WarehouseRack::class, 'storage_location_id')
            ->orderBy('display_order')
            ->orderBy('rack_name');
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
     * @param  Builder<WarehouseStorageLocation>  $query
     * @return Builder<WarehouseStorageLocation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
