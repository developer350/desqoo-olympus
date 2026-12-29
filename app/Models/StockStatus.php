<?php

namespace App\Models;

use Database\Factories\StockStatusFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockStatus extends Model
{
    /** @use HasFactory<StockStatusFactory> */
    use HasFactory;

    protected $table = 'stock_statuses';

    protected $fillable = [
        'status_code',
        'status_name',
        'description',
        'status_color',
        'display_order',
        'status',
        'available_for_production',
        'available_for_stock_issue',
        'available_for_transfer',
        'available_for_dispatch',
        'allow_stock_reservation',
        'requires_quality_inspection',
        'requires_approval_to_release',
        'allow_stock_adjustment',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'available_for_production' => 'boolean',
            'available_for_stock_issue' => 'boolean',
            'available_for_transfer' => 'boolean',
            'available_for_dispatch' => 'boolean',
            'allow_stock_reservation' => 'boolean',
            'requires_quality_inspection' => 'boolean',
            'requires_approval_to_release' => 'boolean',
            'allow_stock_adjustment' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StockStatus $stockStatus): void {
            if ($stockStatus->isDirty('status_code')) {
                $stockStatus->status_code = strtoupper(trim((string) $stockStatus->status_code));
            }

            if ($stockStatus->isDirty('status_name') || empty($stockStatus->normalized_name)) {
                $stockStatus->normalized_name = self::normalizeName((string) $stockStatus->status_name);
            }

            if (empty($stockStatus->status_color)) {
                $stockStatus->status_color = '#10B981';
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($name));

        return mb_strtolower($collapsed ?? trim($name));
    }

    /**
     * @return HasMany<StockStatusActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(StockStatusActivityLog::class, 'stock_status_id')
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
     * @param  Builder<StockStatus>  $query
     * @return Builder<StockStatus>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Inactive statuses cannot be selected for new transactions.
     *
     * @param  Builder<StockStatus>  $query
     * @return Builder<StockStatus>
     */
    public function scopeSelectableForTransaction(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function allowsOperation(string $operation): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($operation) {
            'production' => (bool) $this->available_for_production,
            'stock_issue' => (bool) $this->available_for_stock_issue,
            'transfer' => (bool) $this->available_for_transfer,
            'dispatch' => (bool) $this->available_for_dispatch,
            'reservation' => (bool) $this->allow_stock_reservation,
            'adjustment' => (bool) $this->allow_stock_adjustment,
            default => false,
        };
    }
}
