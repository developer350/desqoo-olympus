<?php

namespace Database\Seeders;

use App\Enums\ItemType as ItemTypeEnum;
use App\Models\ItemType;
use App\Services\ItemTypeService;
use Illuminate\Database\Seeder;

class ItemTypeSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(ItemTypeService::class);

        $defaults = [
            [
                'item_type_code' => 'ITP-001',
                'system_key' => ItemTypeEnum::RawMaterial->value,
                'item_type_name' => 'Raw Material',
                'description' => 'Primary unprocessed materials procured for manufacturing operations.',
                'status_color' => '#3B82F6',
                'display_order' => 10,
                'maintain_stock' => true,
                'allow_purchase' => true,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => true,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => true,
                'can_be_produced' => false,
                'can_be_used_in_production' => true,
                'can_be_dispatched' => false,
            ],
            [
                'item_type_code' => 'ITP-002',
                'system_key' => ItemTypeEnum::Component->value,
                'item_type_name' => 'Component',
                'description' => 'Purchased or standard parts assembled into sub-assemblies or finished goods.',
                'status_color' => '#6366F1',
                'display_order' => 20,
                'maintain_stock' => true,
                'allow_purchase' => true,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => true,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => true,
                'can_be_produced' => false,
                'can_be_used_in_production' => true,
                'can_be_dispatched' => false,
            ],
            [
                'item_type_code' => 'ITP-003',
                'system_key' => ItemTypeEnum::Consumable->value,
                'item_type_name' => 'Consumable',
                'description' => 'Shop-floor consumables and operational supplies consumed during production.',
                'status_color' => '#F59E0B',
                'display_order' => 30,
                'maintain_stock' => true,
                'allow_purchase' => true,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => false,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => false,
                'can_be_produced' => false,
                'can_be_used_in_production' => true,
                'can_be_dispatched' => false,
            ],
            [
                'item_type_code' => 'ITP-004',
                'system_key' => ItemTypeEnum::SemiFinished->value,
                'item_type_name' => 'Semi-Finished Goods',
                'description' => 'Intermediate manufactured assemblies requiring further processing.',
                'status_color' => '#8B5CF6',
                'display_order' => 40,
                'maintain_stock' => true,
                'allow_purchase' => false,
                'allow_production' => true,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => true,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => true,
                'can_be_produced' => true,
                'can_be_used_in_production' => true,
                'can_be_dispatched' => false,
            ],
            [
                'item_type_code' => 'ITP-005',
                'system_key' => ItemTypeEnum::FinishedGood->value,
                'item_type_name' => 'Finished Goods',
                'description' => 'Completed manufactured products ready for customer dispatch.',
                'status_color' => '#10B981',
                'display_order' => 50,
                'maintain_stock' => true,
                'allow_purchase' => false,
                'allow_production' => true,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => true,
                'track_serial_number' => true,
                'can_be_used_as_bom_component' => false,
                'can_be_produced' => true,
                'can_be_used_in_production' => false,
                'can_be_dispatched' => true,
            ],
            [
                'item_type_code' => 'ITP-006',
                'system_key' => ItemTypeEnum::SparePart->value,
                'item_type_name' => 'Spare Parts',
                'description' => 'Maintenance and replacement parts for machinery and equipment.',
                'status_color' => '#0EA5E9',
                'display_order' => 60,
                'maintain_stock' => true,
                'allow_purchase' => true,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => false,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => false,
                'can_be_produced' => false,
                'can_be_used_in_production' => false,
                'can_be_dispatched' => true,
            ],
            [
                'item_type_code' => 'ITP-007',
                'system_key' => ItemTypeEnum::PackingMaterial->value,
                'item_type_name' => 'Packing Material',
                'description' => 'Cartons, labels, and protective packaging materials.',
                'status_color' => '#14B8A6',
                'display_order' => 70,
                'maintain_stock' => true,
                'allow_purchase' => true,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => false,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => true,
                'can_be_produced' => false,
                'can_be_used_in_production' => true,
                'can_be_dispatched' => false,
            ],
            [
                'item_type_code' => 'ITP-008',
                'system_key' => ItemTypeEnum::Scrap->value,
                'item_type_name' => 'Scrap Material',
                'description' => 'Process waste, offcuts, and rejected material designated for disposal or recycling.',
                'status_color' => '#64748B',
                'display_order' => 80,
                'maintain_stock' => true,
                'allow_purchase' => false,
                'allow_production' => false,
                'allow_stock_issue' => true,
                'allow_stock_transfer' => true,
                'allow_stock_adjustment' => true,
                'allow_negative_stock' => false,
                'track_batch_lot' => false,
                'track_serial_number' => false,
                'can_be_used_as_bom_component' => false,
                'can_be_produced' => false,
                'can_be_used_in_production' => false,
                'can_be_dispatched' => false,
            ],
        ];

        foreach ($defaults as $item) {
            $normalizedName = ItemType::normalizeName($item['item_type_name']);
            $systemKey = $item['system_key'];

            $exists = ItemType::query()
                ->where('system_key', $systemKey)
                ->orWhere('normalized_name', $normalizedName)
                ->exists();

            if ($exists) {
                continue;
            }

            $code = $item['item_type_code'];
            if (ItemType::query()->where('item_type_code', $code)->exists()) {
                $code = $service->generateNextCode(scanExisting: true);
            }

            $payload = $item;
            unset($payload['system_key']);
            $payload['item_type_code'] = $code;
            $payload['status'] = 'active';

            $service->create(
                $payload,
                actor: null,
                reconcileSequence: false,
                activityAction: 'seeded',
                systemKey: $systemKey,
            );
        }

        $service->reconcileCodeSequence();
    }
}
