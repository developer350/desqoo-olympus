<?php

namespace Database\Factories;

use App\Enums\RackType;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseRack>
 */
class WarehouseRackFactory extends Factory
{
    protected $model = WarehouseRack::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = $this->faker->unique()->numberBetween(100, 999999);
        $warehouse = Warehouse::factory();

        return [
            'warehouse_id' => $warehouse,
            'master_storage_location_id' => StorageLocation::factory()->state([
                'warehouse_id' => $warehouse,
            ]),
            'rack_code' => sprintf('RCK-%04d', $seq),
            'rack_name' => 'Rack '.$this->faker->unique()->words(2, true),
            'rack_type' => $this->faker->randomElement(RackType::values()),
            'zone_code' => 'Z'.strtoupper($this->faker->randomLetter()),
            'aisle' => 'A'.$this->faker->numberBetween(1, 20),
            'row' => 'R'.$this->faker->numberBetween(1, 20),
            'rack_number' => sprintf('RN-%04d', $seq),
            'shelf_count' => $this->faker->numberBetween(2, 8),
            'bin_count' => $this->faker->numberBetween(4, 32),
            'capacity_tracking' => false,
            'maximum_capacity' => null,
            'capacity_unit_id' => null,
            'max_weight_per_shelf' => null,
            'description' => $this->faker->optional()->sentence(),
            'display_order' => 0,
            'remarks' => null,
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'inactive',
        ]);
    }
}
