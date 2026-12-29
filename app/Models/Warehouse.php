<?php

namespace App\Models;

use App\Enums\WarehouseType;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    protected $fillable = [
        'warehouse_code',
        'warehouse_name',
        'warehouse_type',
        'description',
        'address_line_1',
        'address_line_2',
        'country',
        'state',
        'district',
        'city',
        'pin_code',
        'contact_person',
        'contact_number',
        'email',
        'allow_stock_receipt',
        'allow_stock_issue',
        'allow_stock_transfer',
        'allow_production_issue',
        'allow_finished_goods_storage',
        'allow_negative_stock',
        'is_default',
        'track_storage_locations',
        'track_rack_shelf_bin',
        'display_order',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_type' => WarehouseType::class,
            'allow_stock_receipt' => 'boolean',
            'allow_stock_issue' => 'boolean',
            'allow_stock_transfer' => 'boolean',
            'allow_production_issue' => 'boolean',
            'allow_finished_goods_storage' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'is_default' => 'boolean',
            'track_storage_locations' => 'boolean',
            'track_rack_shelf_bin' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Warehouse $warehouse): void {
            if ($warehouse->isDirty('warehouse_name') || empty($warehouse->normalized_name)) {
                $warehouse->normalized_name = self::normalizeName((string) $warehouse->warehouse_name);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name));

        return mb_strtolower($collapsed ?? trim($name), 'UTF-8');
    }

    /**
     * @return HasMany<WarehouseStorageLocation, $this>
     */
    public function storageLocations(): HasMany
    {
        return $this->hasMany(WarehouseStorageLocation::class, 'warehouse_id')
            ->orderBy('display_order')
            ->orderBy('location_name');
    }

    /**
     * @return HasMany<WarehouseRack, $this>
     */
    public function racks(): HasMany
    {
        return $this->hasMany(WarehouseRack::class, 'warehouse_id')
            ->orderBy('display_order')
            ->orderBy('rack_name');
    }

    /**
     * @return HasMany<WarehouseActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(WarehouseActivityLog::class, 'warehouse_id')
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
     * @param  Builder<Warehouse>  $query
     * @return Builder<Warehouse>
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
