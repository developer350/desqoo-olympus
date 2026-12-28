<?php

namespace Database\Factories;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemCategory>
 */
class ItemCategoryFactory extends Factory
{
    protected $model = ItemCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);
        $name = mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');

        return [
            'category_code' => 'CAT-'.$this->faker->unique()->numberBetween(100, 99999),
            'category_name' => $name,
            'normalized_name' => ItemCategory::normalizeName($name),
            'parent_id' => null,
            'description' => $this->faker->optional()->sentence(),
            'category_image' => null,
            'default_item_type' => $this->faker->randomElement(ItemType::values()),
            'default_unit_id' => null,
            'track_inventory' => true,
            'allow_batch_tracking' => false,
            'allow_serial_tracking' => false,
            'allow_variants' => false,
            'category_level' => 1,
            'display_order' => $this->faker->numberBetween(0, 100),
            'remarks' => null,
            'status' => 'active',
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'inactive',
        ]);
    }

    public function childOf(ItemCategory $parent): static
    {
        return $this->state(fn (array $attributes): array => [
            'parent_id' => $parent->id,
            'category_level' => $parent->category_level + 1,
        ]);
    }
}
