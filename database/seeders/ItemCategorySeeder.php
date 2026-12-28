<?php

namespace Database\Seeders;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use App\Services\ItemCategoryService;
use Illuminate\Database\Seeder;

class ItemCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'category_code' => 'CAT-001',
                'category_name' => 'Raw Materials',
                'description' => 'Primary raw materials used in manufacturing and cutting operations.',
                'default_item_type' => ItemType::RawMaterial->value,
                'track_inventory' => true,
                'display_order' => 10,
            ],
            [
                'category_code' => 'CAT-002',
                'category_name' => 'Hardware & Fasteners',
                'description' => 'Bolts, nuts, screws, hinges, brackets, and structural hardware.',
                'default_item_type' => ItemType::Component->value,
                'track_inventory' => true,
                'display_order' => 20,
            ],
            [
                'category_code' => 'CAT-003',
                'category_name' => 'Electrical Components',
                'description' => 'Switches, relays, cables, sensors, and electrical sub-assemblies.',
                'default_item_type' => ItemType::Component->value,
                'track_inventory' => true,
                'display_order' => 30,
            ],
            [
                'category_code' => 'CAT-004',
                'category_name' => 'Consumables',
                'description' => 'Shop-floor consumables such as lubricants, adhesives, and abrasives.',
                'default_item_type' => ItemType::Consumable->value,
                'track_inventory' => true,
                'display_order' => 40,
            ],
            [
                'category_code' => 'CAT-005',
                'category_name' => 'Packing Materials',
                'description' => 'Cartons, pallets, stretch film, labels, and protective packaging.',
                'default_item_type' => ItemType::PackingMaterial->value,
                'track_inventory' => true,
                'display_order' => 50,
            ],
            [
                'category_code' => 'CAT-006',
                'category_name' => 'Semi-Finished Goods',
                'description' => 'Work-in-progress and intermediate sub-assemblies.',
                'default_item_type' => ItemType::SemiFinished->value,
                'track_inventory' => true,
                'display_order' => 60,
            ],
            [
                'category_code' => 'CAT-007',
                'category_name' => 'Finished Goods',
                'description' => 'Completed products ready for quality release and dispatch.',
                'default_item_type' => ItemType::FinishedGood->value,
                'track_inventory' => true,
                'display_order' => 70,
            ],
            [
                'category_code' => 'CAT-008',
                'category_name' => 'Spare Parts',
                'description' => 'Machine maintenance and replacement spare parts.',
                'default_item_type' => ItemType::SparePart->value,
                'track_inventory' => true,
                'display_order' => 80,
            ],
            [
                'category_code' => 'CAT-009',
                'category_name' => 'Tools & Accessories',
                'description' => 'Cutting blades, drill bits, fixtures, and workshop tools.',
                'default_item_type' => ItemType::Consumable->value,
                'track_inventory' => true,
                'display_order' => 90,
            ],
            [
                'category_code' => 'CAT-010',
                'category_name' => 'Scrap Materials',
                'description' => 'Recyclable off-cuts and production scrap materials.',
                'default_item_type' => ItemType::Scrap->value,
                'track_inventory' => false,
                'display_order' => 100,
            ],
            [
                'category_code' => 'CAT-011',
                'category_name' => 'Safety & PPE',
                'description' => 'Personal protective equipment, helmets, gloves, and safety gear.',
                'default_item_type' => ItemType::Consumable->value,
                'track_inventory' => true,
                'display_order' => 110,
            ],
        ];

        foreach ($categories as $item) {
            if (ItemCategory::withTrashed()->where('category_code', $item['category_code'])->exists()) {
                continue;
            }

            ItemCategory::query()->create([
                'category_code' => $item['category_code'],
                'category_name' => $item['category_name'],
                'normalized_name' => ItemCategory::normalizeName($item['category_name']),
                'parent_id' => null,
                'description' => $item['description'],
                'default_item_type' => $item['default_item_type'],
                'track_inventory' => $item['track_inventory'],
                'allow_batch_tracking' => false,
                'allow_serial_tracking' => false,
                'allow_variants' => false,
                'category_level' => 1,
                'display_order' => $item['display_order'],
                'status' => 'active',
            ]);
        }

        app(ItemCategoryService::class)->reconcileCodeSequence();
    }
}
