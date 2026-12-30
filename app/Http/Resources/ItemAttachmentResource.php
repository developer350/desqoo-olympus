<?php

namespace App\Http\Resources;

use App\Models\ItemAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItemAttachment
 */
class ItemAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'document_type' => $this->document_type,
            'title' => $this->title,
            'file_name' => $this->file_name,
            'mime_type' => $this->mime_type,
            'file_size' => (int) $this->file_size,
            'remarks' => $this->remarks,
            'uploaded_by' => $this->uploaded_by,
            'uploader_name' => $this->whenLoaded('uploader', fn (): ?string => $this->uploader?->name),
            'download_url' => route('masters.items.attachments.download', ['item' => $this->item_id, 'attachment' => $this->id]),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
