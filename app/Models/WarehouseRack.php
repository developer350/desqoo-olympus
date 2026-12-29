<?php

namespace App\Models;

use Database\Factories\WarehouseRackFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseRack extends Model
{
    /** @use HasFactory<WarehouseRackFactory> */
    use HasFactory;

    protected $table = 'warehouse_racks';

    protected $fillable = [
        'warehouse_id',
        'storage_location_id',
        'master_storage_location_id',
        'rack_code',
        'rack_name',
        'rack_type',
        'zone_code',
        'aisle',
        'row',
        'rack_number',
        'shelf_count',
        'bin_count',
        'capacity_tracking',
        'maximum_capacity',
        'capacity_unit_id',
        'max_weight_per_shelf',
        'description',
        'display_order',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'storage_location_id' => 'integer',
            'master_storage_location_id' => 'integer',
            'shelf_count' => 'integer',
            'bin_count' => 'integer',
            'capacity_tracking' => 'boolean',
            'maximum_capacity' => 'decimal:3',
            'capacity_unit_id' => 'integer',
            'max_weight_per_shelf' => 'decimal:3',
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
     * Legacy warehouse_storage_locations link (kept for Warehouse Master compatibility).
     *
     * @return BelongsTo<WarehouseStorageLocation, $this>
     */
    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseStorageLocation::class, 'storage_location_id');
    }

    /**
     * Storage Location Master link (storage_locations table).
     *
     * @return BelongsTo<StorageLocation, $this>
     */
    public function masterStorageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'master_storage_location_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function capacityUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'capacity_unit_id');
    }

    /**
     * @return HasMany<WarehouseRackShelf, $this>
     */
    public function shelves(): HasMany
    {
        return $this->hasMany(WarehouseRackShelf::class, 'rack_id')
            ->orderBy('level_number')
            ->orderBy('display_order')
            ->orderBy('shelf_code');
    }

    /**
     * @return HasMany<WarehouseRackBin, $this>
     */
    public function bins(): HasMany
    {
        return $this->hasMany(WarehouseRackBin::class, 'rack_id')
            ->orderBy('display_order')
            ->orderBy('bin_code');
    }

    /**
     * @return HasMany<WarehouseRackActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(WarehouseRackActivityLog::class, 'rack_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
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
