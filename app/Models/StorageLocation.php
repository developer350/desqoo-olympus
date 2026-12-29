<?php

namespace App\Models;

use App\Enums\StorageLocationType;
use Database\Factories\StorageLocationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageLocation extends Model
{
    /** @use HasFactory<StorageLocationFactory> */
    use HasFactory;

    protected $table = 'storage_locations';

    protected $fillable = [
        'warehouse_id',
        'parent_location_id',
        'location_code',
        'location_name',
        'location_type',
        'description',
        'zone_code',
        'aisle',
        'row',
        'area_name',
        'location_barcode',
        'qr_code',
        'allow_stock_receipt',
        'allow_stock_issue',
        'allow_stock_transfer',
        'allow_production_issue',
        'allow_finished_goods',
        'allow_mixed_items',
        'capacity_tracking',
        'maximum_capacity',
        'capacity_unit_id',
        'display_order',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'parent_location_id' => 'integer',
            'parent_scope_id' => 'integer',
            'location_type' => StorageLocationType::class,
            'allow_stock_receipt' => 'boolean',
            'allow_stock_issue' => 'boolean',
            'allow_stock_transfer' => 'boolean',
            'allow_production_issue' => 'boolean',
            'allow_finished_goods' => 'boolean',
            'allow_mixed_items' => 'boolean',
            'capacity_tracking' => 'boolean',
            'maximum_capacity' => 'decimal:3',
            'capacity_unit_id' => 'integer',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StorageLocation $location): void {
            if ($location->isDirty('location_name') || empty($location->normalized_name)) {
                $location->normalized_name = Warehouse::normalizeName((string) $location->location_name);
            }

            $location->parent_scope_id = $location->parent_location_id !== null
                ? (int) $location->parent_location_id
                : 0;

            if (empty($location->qr_code) && ! empty($location->location_code)) {
                $location->qr_code = 'DESQOO:LOC:'.strtoupper(trim((string) $location->location_code));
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
     * @return BelongsTo<StorageLocation, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'parent_location_id');
    }

    /**
     * @return HasMany<StorageLocation, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(StorageLocation::class, 'parent_location_id')
            ->orderBy('display_order')
            ->orderBy('location_name');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function capacityUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'capacity_unit_id');
    }

    /**
     * @return HasMany<WarehouseRack, $this>
     */
    public function racks(): HasMany
    {
        return $this->hasMany(WarehouseRack::class, 'master_storage_location_id')
            ->orderBy('display_order')
            ->orderBy('rack_name');
    }

    /**
     * @return HasMany<StorageLocationActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(StorageLocationActivityLog::class, 'storage_location_id')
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
     * @param  Builder<StorageLocation>  $query
     * @return Builder<StorageLocation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
