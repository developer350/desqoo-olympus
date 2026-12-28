<?php

namespace Database\Factories;

use App\Models\UnitCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitCategory>
 */
class UnitCategoryFactory extends Factory
{
    protected $model = UnitCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = mb_convert_case($this->faker->unique()->words(2, true), MB_CASE_TITLE, 'UTF-8');

        return [
            'category_code' => 'UCAT-'.$this->faker->unique()->numberBetween(100, 99999),
            'category_name' => $name,
            'normalized_name' => UnitCategory::normalizeName($name),
            'description' => $this->faker->optional()->sentence(),
            'allows_standard_conversion' => true,
            'display_order' => $this->faker->numberBetween(0, 100),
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

    public function nonStandardConversion(): static
    {
        return $this->state(fn (array $attributes): array => [
            'allows_standard_conversion' => false,
        ]);
    }
}
