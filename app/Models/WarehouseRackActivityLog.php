<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseRackActivityLog extends Model
{
    public $timestamps = false;

    protected $table = 'warehouse_rack_activity_logs';

    protected $fillable = [
        'rack_id',
        'action',
        'description',
        'metadata',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'rack_id' => 'integer',
            'metadata' => 'array',
            'performed_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WarehouseRack, $this>
     */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(WarehouseRack::class, 'rack_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
