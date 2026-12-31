<?php

namespace App\Models;

use App\Enums\SerialLifecycleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialNumberStatusHistory extends Model
{
    public $timestamps = false;

    protected $table = 'serial_number_status_histories';

    protected $fillable = [
        'serial_number_id',
        'from_lifecycle_status',
        'to_lifecycle_status',
        'from_warehouse_id',
        'to_warehouse_id',
        'from_storage_location_id',
        'to_storage_location_id',
        'from_rack_id',
        'to_rack_id',
        'from_stock_status_id',
        'to_stock_status_id',
        'reason',
        'remarks',
        'reference_type',
        'reference_id',
        'changed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'serial_number_id' => 'integer',
            'from_lifecycle_status' => SerialLifecycleStatus::class,
            'to_lifecycle_status' => SerialLifecycleStatus::class,
            'from_warehouse_id' => 'integer',
            'to_warehouse_id' => 'integer',
            'from_storage_location_id' => 'integer',
            'to_storage_location_id' => 'integer',
            'from_rack_id' => 'integer',
            'to_rack_id' => 'integer',
            'from_stock_status_id' => 'integer',
            'to_stock_status_id' => 'integer',
            'reference_id' => 'integer',
            'changed_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SerialNumber, $this>
     */
    public function serialNumber(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'serial_number_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /**
     * @return BelongsTo<StorageLocation, $this>
     */
    public function fromStorageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'from_storage_location_id');
    }

    /**
     * @return BelongsTo<StorageLocation, $this>
     */
    public function toStorageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'to_storage_location_id');
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function fromRack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'from_rack_id');
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function toRack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'to_rack_id');
    }

    /**
     * @return BelongsTo<StockStatus, $this>
     */
    public function fromStockStatus(): BelongsTo
    {
        return $this->belongsTo(StockStatus::class, 'from_stock_status_id');
    }

    /**
     * @return BelongsTo<StockStatus, $this>
     */
    public function toStockStatus(): BelongsTo
    {
        return $this->belongsTo(StockStatus::class, 'to_stock_status_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
