<?php

namespace App\Http\Resources;

use App\Models\SerialNumberAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SerialNumberAttachment
 */
class SerialNumberAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'serial_number_id' => $this->serial_number_id,
            'file_name' => $this->file_name,
            'mime_type' => $this->mime_type,
            'file_size' => (int) $this->file_size,
            'uploader_name' => $this->whenLoaded('uploader', fn (): ?string => $this->uploader?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'download_url' => route('masters.serial-numbers.attachments.download', [
                'serialNumber' => $this->serial_number_id,
                'attachment' => $this->id,
            ]),
        ];
    }
}
