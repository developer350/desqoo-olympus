<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemAttachment extends Model
{
    protected $table = 'item_attachments';

    protected $fillable = [
        'item_id',
        'document_type',
        'title',
        'file_name',
        'file_path',
        'mime_type',
        'file_size',
        'remarks',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'file_size' => 'integer',
            'uploaded_by' => 'integer',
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
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
