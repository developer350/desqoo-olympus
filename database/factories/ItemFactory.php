<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    protected $model = Item::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = $this->faker->unique()->numberBetween(100, 999999);

        return [
            'item_code' => sprintf('RM-%04d', $seq),
            'item_name' => 'Item '.$this->faker->words(3, true).' '.$seq,
            'short_name' => 'ITM-'.$seq,
            'description' => $this->faker->sentence(),
            'item_category_id' => ItemCategory::factory(),
            'item_type_id' => ItemType::factory(),
            'stock_uom_id' => Unit::factory(),
            'allow_decimal_quantity' => false,
            'decimal_precision' => 0,
            'maintain_stock' => true,
            'allow_purchase' => true,
            'allow_stock_issue' => true,
            'allow_stock_transfer' => true,
            'allow_stock_adjustment' => true,
            'allow_negative_stock' => false,
            'track_batch_lot' => false,
            'track_serial_number' => false,
            'can_be_produced' => false,
            'can_be_used_in_production' => true,
            'production_issue_allowed' => true,
            'display_order' => 0,
            'status' => 'active',
        ];
    }
}
