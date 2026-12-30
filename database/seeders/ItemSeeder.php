<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\Unit;
use App\Models\User;
use App\Services\ItemService;
use Illuminate\Database\Seeder;

class ItemSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(ItemService::class);
        $actor = User::query()->orderBy('id')->first();
        if ($actor === null) {
            return;
        }

        $defaultUom = Unit::query()->where('status', 'active')->orderBy('id')->first();
        if ($defaultUom === null) {
            return;
        }

        $types = ItemType::query()->get()->keyBy('system_key');
        $categories = ItemCategory::query()->get()->keyBy('normalized_name');
        $fallbackCategory = ItemCategory::query()->where('status', 'active')->orderBy('id')->first();

        if ($fallbackCategory === null) {
            return;
        }

        $samples = [
            ['name' => 'MDF Board 18mm', 'cat' => 'raw materials', 'type' => 'raw_material'],
            ['name' => 'Aluminium Profile 40x40', 'cat' => 'raw materials', 'type' => 'raw_material'],
            ['name' => 'MS Square Pipe 25x25', 'cat' => 'raw materials', 'type' => 'raw_material'],
            ['name' => 'Hex Bolt M8', 'cat' => 'hardware & fittings', 'type' => 'component'],
            ['name' => 'Drawer Channel 18 Inch', 'cat' => 'hardware & fittings', 'type' => 'component'],
            ['name' => 'Chair Foam', 'cat' => 'raw materials', 'type' => 'raw_material'],
            ['name' => 'Powder Coating Material', 'cat' => 'consumables', 'type' => 'consumable'],
            ['name' => 'Office Desk Frame', 'cat' => 'semi-finished goods', 'type' => 'semi_finished'],
            ['name' => 'Office Work Desk', 'cat' => 'finished goods', 'type' => 'finished_good'],
            ['name' => 'Ergonomic Office Chair', 'cat' => 'finished goods', 'type' => 'finished_good'],
            ['name' => 'Corrugated Carton', 'cat' => 'packing materials', 'type' => 'packing_material'],
            ['name' => 'Machine Bearing 6204', 'cat' => 'spare parts', 'type' => 'spare_part'],
        ];

        foreach ($samples as $index => $sample) {
            $normalized = Item::normalizeName($sample['name']);
            if (Item::query()->where('normalized_name', $normalized)->exists()) {
                continue;
            }

            $itemType = $types->get($sample['type']);
            if ($itemType === null) {
                continue;
            }

            $category = $categories->get($sample['cat']) ?? $fallbackCategory;

            $service->create([
                'item_name' => $sample['name'],
                'item_category_id' => $category->id,
                'item_type_id' => $itemType->id,
                'stock_uom_id' => $defaultUom->id,
                'maintain_stock' => $itemType->maintain_stock,
                'allow_purchase' => $itemType->allow_purchase,
                'allow_stock_issue' => $itemType->allow_stock_issue,
                'allow_stock_transfer' => $itemType->allow_stock_transfer,
                'allow_stock_adjustment' => $itemType->allow_stock_adjustment,
                'allow_negative_stock' => $itemType->allow_negative_stock,
                'track_batch_lot' => $itemType->track_batch_lot,
                'track_serial_number' => $itemType->track_serial_number,
                'can_be_produced' => $itemType->can_be_produced,
                'can_be_used_in_production' => $itemType->can_be_used_in_production,
                'production_issue_allowed' => $itemType->can_be_used_in_production && $itemType->allow_stock_issue,
                'display_order' => ($index + 1) * 10,
                'status' => 'active',
            ], $actor, null, 'seeder');
        }
    }
}
