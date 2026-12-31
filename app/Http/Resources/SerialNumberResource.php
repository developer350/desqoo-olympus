<?php

namespace App\Http\Resources;

use App\Enums\SerialLifecycleStatus;
use App\Models\SerialNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SerialNumber
 */
class SerialNumberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lifecycle = $this->lifecycle_status instanceof SerialLifecycleStatus
            ? $this->lifecycle_status
            : SerialLifecycleStatus::tryFrom((string) $this->lifecycle_status) ?? SerialLifecycleStatus::Created;

        return [
            'id' => $this->id,
            'serial_code' => $this->serial_code,
            'serial_number' => $this->serial_number,
            'item_id' => $this->item_id,
            'internal_reference' => $this->internal_reference,
            'description' => $this->description,
            'remarks' => $this->remarks,
            'lifecycle_status' => $lifecycle->value,
            'lifecycle_status_label' => $lifecycle->label(),
            'is_transaction_controlled' => $lifecycle->isTransactionControlled(),
            'is_terminal' => $lifecycle->isTerminal(),
            'allowed_manual_transitions' => array_map(
                static fn (SerialLifecycleStatus $target): array => [
                    'value' => $target->value,
                    'label' => $target->label(),
                ],
                $lifecycle->allowedManualTransitions(),
            ),
            'selectable_for_transaction' => $this->isSelectableForTransaction(),
            'has_linked_history' => $this->relationLoaded('statusHistories')
                ? ($this->statusHistories->count() > 1 || $lifecycle !== SerialLifecycleStatus::Created)
                : $this->hasLinkedHistoryOrTransactions(),

            // Item information (read-only from Item Master)
            'item_code' => $this->whenLoaded('item', fn (): ?string => $this->item?->item_code),
            'item_name' => $this->whenLoaded('item', fn (): ?string => $this->item?->item_name),
            'item_status' => $this->whenLoaded('item', fn (): ?string => $this->item?->status),
            'item_track_serial_number' => $this->whenLoaded('item', fn (): bool => (bool) $this->item?->track_serial_number),
            'item_category_name' => $this->whenLoaded('item', fn (): ?string => $this->item?->category?->category_name),
            'item_category_code' => $this->whenLoaded('item', fn (): ?string => $this->item?->category?->category_code),
            'item_type_name' => $this->whenLoaded('item', fn (): ?string => $this->item?->itemType?->item_type_name),
            'item_type_code' => $this->whenLoaded('item', fn (): ?string => $this->item?->itemType?->item_type_code),
            'stock_uom_name' => $this->whenLoaded('item', fn (): ?string => $this->item?->stockUom?->unit_name),
            'stock_uom_symbol' => $this->whenLoaded('item', fn (): ?string => $this->item?->stockUom?->unit_symbol),
            'stock_uom_code' => $this->whenLoaded('item', fn (): ?string => $this->item?->stockUom?->unit_code),

            // Inventory location & system-managed quantity
            'warehouse_id' => $this->warehouse_id,
            'warehouse_name' => $this->whenLoaded('warehouse', fn (): ?string => $this->warehouse?->warehouse_name),
            'warehouse_code' => $this->whenLoaded('warehouse', fn (): ?string => $this->warehouse?->warehouse_code),
            'storage_location_id' => $this->storage_location_id,
            'storage_location_name' => $this->whenLoaded('storageLocation', fn (): ?string => $this->storageLocation?->location_name),
            'storage_location_code' => $this->whenLoaded('storageLocation', fn (): ?string => $this->storageLocation?->location_code),
            'rack_id' => $this->rack_id,
            'rack_name' => $this->whenLoaded('rack', fn (): ?string => $this->rack?->rack_name),
            'rack_code' => $this->whenLoaded('rack', fn (): ?string => $this->rack?->rack_code),
            'stock_status_id' => $this->stock_status_id,
            'stock_status_name' => $this->whenLoaded('stockStatus', fn (): ?string => $this->stockStatus?->status_name),
            'stock_status_code' => $this->whenLoaded('stockStatus', fn (): ?string => $this->stockStatus?->status_code),
            'stock_status_color' => $this->whenLoaded('stockStatus', fn (): ?string => $this->stockStatus?->status_color),
            'current_quantity' => number_format((float) $this->current_quantity, 4, '.', ''),

            // Audit
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator_name' => $this->whenLoaded('creator', fn (): ?string => $this->creator?->name),
            'updater_name' => $this->whenLoaded('updater', fn (): ?string => $this->updater?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_formatted' => $this->created_at?->format('M j, Y g:i A'),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_at_formatted' => $this->updated_at?->format('M j, Y g:i A'),
        ];
    }
}
