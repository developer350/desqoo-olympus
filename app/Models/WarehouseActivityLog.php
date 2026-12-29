<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'warehouse_id',
        'action',
        'description',
        'old_values',
        'new_values',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'performed_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
