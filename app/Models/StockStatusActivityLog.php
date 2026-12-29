<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockStatusActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stock_status_activity_logs';

    protected $fillable = [
        'stock_status_id',
        'action',
        'description',
        'metadata',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'stock_status_id' => 'integer',
            'metadata' => 'array',
            'performed_by' => 'integer',
            'created_at' => 'datetime',
        ];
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
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
