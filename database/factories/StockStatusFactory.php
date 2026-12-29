<?php

namespace Database\Factories;

use App\Models\StockStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockStatus>
 */
class StockStatusFactory extends Factory
{
    protected $model = StockStatus::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(100, 999999);
        $name = 'Stock Status '.$sequence;

        return [
            'status_code' => sprintf('STS-%03d', $sequence),
            'status_name' => $name,
            'normalized_name' => StockStatus::normalizeName($name),
            'description' => $this->faker->optional()->sentence(),
            'status_color' => '#10B981',
            'display_order' => 10,
            'status' => 'active',
            'available_for_production' => true,
            'available_for_stock_issue' => true,
            'available_for_transfer' => true,
            'available_for_dispatch' => true,
            'allow_stock_reservation' => true,
            'requires_quality_inspection' => false,
            'requires_approval_to_release' => false,
            'allow_stock_adjustment' => true,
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
