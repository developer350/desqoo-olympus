<?php

namespace Database\Factories;

use App\Models\ItemType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemType>
 */
class ItemTypeFactory extends Factory
{
    protected $model = ItemType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(100, 999999);
        $name = 'Item Type '.$sequence;

        return [
            'item_type_code' => sprintf('ITP-%03d', $sequence),
            'item_type_name' => $name,
            'normalized_name' => ItemType::normalizeName($name),
            'system_key' => null,
            'description' => $this->faker->optional()->sentence(),
            'status_color' => '#3B82F6',
            'display_order' => 10,
            'status' => 'active',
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
            'can_be_dispatched' => false,
            'remarks' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'status' => 'inactive',
        ]);
    }
}
