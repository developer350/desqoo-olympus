<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemTypeActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'item_type_activity_logs';

    protected $fillable = [
        'item_type_id',
        'action',
        'description',
        'metadata',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'item_type_id' => 'integer',
            'metadata' => 'array',
            'performed_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ItemType, $this>
     */
    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
