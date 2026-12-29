<?php

namespace Database\Factories;

use App\Enums\WarehouseType;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1, 99999);
        $name = 'Warehouse '.$sequence.' '.$this->faker->city();

        return [
            'warehouse_code' => sprintf('WH-%03d', $sequence),
            'warehouse_name' => $name,
            'normalized_name' => Warehouse::normalizeName($name),
            'warehouse_type' => WarehouseType::General->value,
            'description' => $this->faker->sentence(),
            'address_line_1' => $this->faker->streetAddress(),
            'address_line_2' => null,
            'country' => 'India',
            'state' => 'Maharashtra',
            'district' => 'Pune',
            'city' => 'Pune',
            'pin_code' => '411001',
            'contact_person' => $this->faker->name(),
            'contact_number' => '+91 98765 43210',
            'email' => $this->faker->safeEmail(),
            'allow_stock_receipt' => true,
            'allow_stock_issue' => true,
            'allow_stock_transfer' => true,
            'allow_production_issue' => false,
            'allow_finished_goods_storage' => false,
            'allow_negative_stock' => false,
            'is_default' => false,
            'track_storage_locations' => false,
            'track_rack_shelf_bin' => false,
            'display_order' => 0,
            'remarks' => null,
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => 'inactive', 'is_default' => false]);
    }

    public function defaultWarehouse(): static
    {
        return $this->state(['is_default' => true, 'status' => 'active']);
    }
}
