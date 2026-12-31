<?php

namespace App\Models;

use App\Enums\SerialLifecycleStatus;
use Database\Factories\SerialNumberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SerialNumber extends Model
{
    /** @use HasFactory<SerialNumberFactory> */
    use HasFactory;

    protected $table = 'serial_numbers';

    protected $fillable = [
        'serial_code',
        'serial_number',
        'item_id',
        'internal_reference',
        'description',
        'remarks',
        'lifecycle_status',
        'warehouse_id',
        'storage_location_id',
        'rack_id',
        'stock_status_id',
        'current_quantity',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'warehouse_id' => 'integer',
            'storage_location_id' => 'integer',
            'rack_id' => 'integer',
            'stock_status_id' => 'integer',
            'current_quantity' => 'decimal:4',
            'lifecycle_status' => SerialLifecycleStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SerialNumber $serial): void {
            if ($serial->isDirty('serial_code') && $serial->serial_code !== null) {
                $serial->serial_code = strtoupper(trim((string) $serial->serial_code));
            }

            if ($serial->isDirty('serial_number') || empty($serial->normalized_serial_number)) {
                $trimmed = trim((string) $serial->serial_number);
                $serial->serial_number = $trimmed;
                $serial->normalized_serial_number = self::normalizeSerial($trimmed);
            }

            $lifecycle = $serial->lifecycle_status instanceof SerialLifecycleStatus
                ? $serial->lifecycle_status
                : SerialLifecycleStatus::tryFrom((string) $serial->lifecycle_status) ?? SerialLifecycleStatus::Created;

            $serial->current_quantity = $lifecycle->systemQuantity();
        });
    }

    public static function normalizeSerial(string $serial): string
    {
        $cleaned = preg_replace('/[\p{Cf}\p{Cc}]+/u', '', $serial) ?? $serial;
        $collapsed = preg_replace('/\s+/u', ' ', trim($cleaned));

        return mb_strtoupper($collapsed ?? trim($cleaned), 'UTF-8');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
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
    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'rack_id');
    }

    /**
     * @return BelongsTo<StockStatus, $this>
     */
    public function stockStatus(): BelongsTo
    {
        return $this->belongsTo(StockStatus::class, 'stock_status_id');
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
     * @return HasMany<SerialNumberStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(SerialNumberStatusHistory::class, 'serial_number_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<SerialNumberAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SerialNumberAttachment::class, 'serial_number_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<SerialNumberActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(SerialNumberActivityLog::class, 'serial_number_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<SerialNumber>  $query
     * @return Builder<SerialNumber>
     */
    public function scopeSelectableForTransaction(Builder $query): Builder
    {
        return $query->where('lifecycle_status', SerialLifecycleStatus::Available->value);
    }

    public function isSelectableForTransaction(): bool
    {
        return $this->lifecycle_status === SerialLifecycleStatus::Available;
    }

    public function hasLinkedHistoryOrTransactions(): bool
    {
        if ($this->statusHistories()->count() > 1) {
            return true;
        }

        return $this->lifecycle_status !== SerialLifecycleStatus::Created;
    }
}
