<?php

namespace App\Models;

use Database\Factories\ItemTypeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemType extends Model
{
    /** @use HasFactory<ItemTypeFactory> */
    use HasFactory;

    protected $table = 'item_types';

    protected $fillable = [
        'item_type_code',
        'item_type_name',
        'description',
        'status_color',
        'display_order',
        'status',
        'maintain_stock',
        'allow_purchase',
        'allow_production',
        'allow_stock_issue',
        'allow_stock_transfer',
        'allow_stock_adjustment',
        'allow_negative_stock',
        'track_batch_lot',
        'track_serial_number',
        'can_be_used_as_bom_component',
        'can_be_produced',
        'can_be_used_in_production',
        'can_be_dispatched',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'maintain_stock' => 'boolean',
            'allow_purchase' => 'boolean',
            'allow_production' => 'boolean',
            'allow_stock_issue' => 'boolean',
            'allow_stock_transfer' => 'boolean',
            'allow_stock_adjustment' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'track_batch_lot' => 'boolean',
            'track_serial_number' => 'boolean',
            'can_be_used_as_bom_component' => 'boolean',
            'can_be_produced' => 'boolean',
            'can_be_used_in_production' => 'boolean',
            'can_be_dispatched' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ItemType $itemType): void {
            if ($itemType->isDirty('item_type_code')) {
                $itemType->item_type_code = strtoupper(trim((string) $itemType->item_type_code));
            }

            if ($itemType->isDirty('item_type_name') || empty($itemType->normalized_name)) {
                $itemType->normalized_name = self::normalizeName((string) $itemType->item_type_name);
            }

            if (empty($itemType->status_color)) {
                $itemType->status_color = '#3B82F6';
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
     * @return HasMany<ItemTypeActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ItemTypeActivityLog::class, 'item_type_id')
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
     * @param  Builder<ItemType>  $query
     * @return Builder<ItemType>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Inactive item types cannot be selected for new items or transactions.
     *
     * @param  Builder<ItemType>  $query
     * @return Builder<ItemType>
     */
    public function scopeSelectableForItem(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isScrapMaterial(): bool
    {
        return $this->system_key === 'scrap'
            || self::normalizeName((string) $this->item_type_name) === 'scrap material';
    }

    public function isFinishedGoods(): bool
    {
        return $this->system_key === 'finished_good'
            || self::normalizeName((string) $this->item_type_name) === 'finished goods';
    }

    public function allowsOperation(string $operation): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($operation) {
            'maintain_stock' => (bool) $this->maintain_stock,
            'purchase' => (bool) $this->allow_purchase,
            'production' => (bool) $this->allow_production,
            'stock_issue', 'issue' => (bool) $this->maintain_stock && (bool) $this->allow_stock_issue,
            'stock_transfer', 'transfer' => (bool) $this->maintain_stock && (bool) $this->allow_stock_transfer,
            'stock_adjustment', 'adjustment' => (bool) $this->maintain_stock && (bool) $this->allow_stock_adjustment,
            'negative_stock' => (bool) $this->maintain_stock && (bool) $this->allow_negative_stock,
            'batch_lot' => (bool) $this->maintain_stock && (bool) $this->track_batch_lot,
            'serial_number' => (bool) $this->maintain_stock && (bool) $this->track_serial_number,
            'bom_component' => (bool) $this->can_be_used_as_bom_component,
            'can_be_produced' => (bool) $this->allow_production && (bool) $this->can_be_produced,
            'used_in_production' => (bool) $this->can_be_used_in_production,
            'dispatch' => (bool) $this->can_be_dispatched,
            default => false,
        };
    }
}
