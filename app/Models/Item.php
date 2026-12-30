<?php

namespace App\Models;

use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    protected $table = 'items';

    protected $fillable = [
        'item_code',
        'item_name',
        'short_name',
        'description',
        'item_category_id',
        'item_type_id',
        'item_image',
        'internal_reference',
        'hsn_code',
        'display_order',
        'remarks',
        'status',
        'stock_uom_id',
        'purchase_uom_id',
        'production_uom_id',
        'sales_uom_id',
        'allow_decimal_quantity',
        'decimal_precision',
        'maintain_stock',
        'allow_purchase',
        'allow_stock_issue',
        'allow_stock_transfer',
        'allow_stock_adjustment',
        'allow_negative_stock',
        'track_batch_lot',
        'track_serial_number',
        'default_stock_status_id',
        'minimum_purchase_quantity',
        'minimum_order_quantity',
        'lead_time_days',
        'preferred_supplier_id',
        'purchase_description',
        'can_be_produced',
        'can_be_used_in_production',
        'production_issue_allowed',
        'production_description',
        'minimum_stock_level',
        'maximum_stock_level',
        'reorder_level',
        'reorder_quantity',
        'safety_stock',
        'default_warehouse_id',
        'default_storage_location_id',
        'default_rack_id',
    ];

    protected function casts(): array
    {
        return [
            'item_category_id' => 'integer',
            'item_type_id' => 'integer',
            'display_order' => 'integer',
            'stock_uom_id' => 'integer',
            'purchase_uom_id' => 'integer',
            'production_uom_id' => 'integer',
            'sales_uom_id' => 'integer',
            'allow_decimal_quantity' => 'boolean',
            'decimal_precision' => 'integer',
            'maintain_stock' => 'boolean',
            'allow_purchase' => 'boolean',
            'allow_stock_issue' => 'boolean',
            'allow_stock_transfer' => 'boolean',
            'allow_stock_adjustment' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'track_batch_lot' => 'boolean',
            'track_serial_number' => 'boolean',
            'default_stock_status_id' => 'integer',
            'minimum_purchase_quantity' => 'decimal:4',
            'minimum_order_quantity' => 'decimal:4',
            'lead_time_days' => 'integer',
            'preferred_supplier_id' => 'integer',
            'can_be_produced' => 'boolean',
            'can_be_used_in_production' => 'boolean',
            'production_issue_allowed' => 'boolean',
            'minimum_stock_level' => 'decimal:4',
            'maximum_stock_level' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'reorder_quantity' => 'decimal:4',
            'safety_stock' => 'decimal:4',
            'default_warehouse_id' => 'integer',
            'default_storage_location_id' => 'integer',
            'default_rack_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Item $item): void {
            if ($item->isDirty('item_code')) {
                $item->item_code = strtoupper(trim((string) $item->item_code));
            }

            if ($item->isDirty('item_name') || empty($item->normalized_name)) {
                $item->normalized_name = self::normalizeName((string) $item->item_name);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $cleaned = preg_replace('/[\p{Cf}\p{Cc}]+/u', '', $name) ?? $name;
        $collapsed = preg_replace('/\s+/u', ' ', trim($cleaned));

        return mb_strtolower($collapsed ?? trim($cleaned), 'UTF-8');
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /**
     * @return BelongsTo<ItemType, $this>
     */
    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function stockUom(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_uom_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function purchaseUom(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_uom_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function productionUom(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'production_uom_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function salesUom(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'sales_uom_id');
    }

    /**
     * @return BelongsTo<StockStatus, $this>
     */
    public function defaultStockStatus(): BelongsTo
    {
        return $this->belongsTo(StockStatus::class, 'default_stock_status_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    /**
     * @return BelongsTo<StorageLocation, $this>
     */
    public function defaultStorageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'default_storage_location_id');
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function defaultRack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'default_rack_id');
    }

    /**
     * @return HasMany<ItemAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ItemAttachment::class, 'item_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<ItemActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ItemActivityLog::class, 'item_id')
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
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Inactive items cannot be selected in new transactions.
     *
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    public function scopeSelectableForTransaction(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
