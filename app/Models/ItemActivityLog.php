<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'item_activity_logs';

    protected $fillable = [
        'item_id',
        'action',
        'description',
        'metadata',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'metadata' => 'array',
            'performed_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
