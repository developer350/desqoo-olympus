<?php

namespace App\Http\Resources;

use App\Enums\SerialLifecycleStatus;
use App\Models\SerialNumberStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SerialNumberStatusHistory
 */
class SerialNumberStatusHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $from = $this->from_lifecycle_status instanceof SerialLifecycleStatus
            ? $this->from_lifecycle_status
            : ($this->from_lifecycle_status !== null ? SerialLifecycleStatus::tryFrom((string) $this->from_lifecycle_status) : null);
        $to = $this->to_lifecycle_status instanceof SerialLifecycleStatus
            ? $this->to_lifecycle_status
            : SerialLifecycleStatus::tryFrom((string) $this->to_lifecycle_status);

        return [
            'id' => $this->id,
            'from_lifecycle_status' => $from?->value,
            'from_lifecycle_status_label' => $from?->label(),
            'to_lifecycle_status' => $to?->value ?? (string) $this->to_lifecycle_status,
            'to_lifecycle_status_label' => $to?->label() ?? (string) $this->to_lifecycle_status,
            'from_warehouse_name' => $this->whenLoaded('fromWarehouse', fn (): ?string => $this->fromWarehouse?->warehouse_name),
            'to_warehouse_name' => $this->whenLoaded('toWarehouse', fn (): ?string => $this->toWarehouse?->warehouse_name),
            'from_storage_location_name' => $this->whenLoaded('fromStorageLocation', fn (): ?string => $this->fromStorageLocation?->location_name),
            'to_storage_location_name' => $this->whenLoaded('toStorageLocation', fn (): ?string => $this->toStorageLocation?->location_name),
            'from_rack_name' => $this->whenLoaded('fromRack', fn (): ?string => $this->fromRack?->rack_name),
            'to_rack_name' => $this->whenLoaded('toRack', fn (): ?string => $this->toRack?->rack_name),
            'from_stock_status_name' => $this->whenLoaded('fromStockStatus', fn (): ?string => $this->fromStockStatus?->status_name),
            'to_stock_status_name' => $this->whenLoaded('toStockStatus', fn (): ?string => $this->toStockStatus?->status_name),
            'reason' => $this->reason,
            'remarks' => $this->remarks,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'changer_name' => $this->whenLoaded('changer', fn (): ?string => $this->changer?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
        ];
    }
}
