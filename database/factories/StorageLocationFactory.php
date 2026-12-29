<?php

namespace Database\Factories;

use App\Enums\StorageLocationType;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorageLocation>
 */
class StorageLocationFactory extends Factory
{
    protected $model = StorageLocation::class;

    public function definition(): array
    {
        $code = 'LOC-'.$this->faker->unique()->numerify('###');

        return [
            'warehouse_id' => Warehouse::factory(),
            'parent_location_id' => null,
            'location_code' => $code,
            'location_name' => 'Location '.$this->faker->unique()->words(2, true),
            'location_type' => StorageLocationType::MainStorageArea->value,
            'description' => $this->faker->sentence(),
            'zone_code' => 'Z'.$this->faker->numberBetween(1, 9),
            'aisle' => 'A'.$this->faker->numberBetween(1, 10),
            'row' => 'R'.$this->faker->numberBetween(1, 10),
            'area_name' => 'Floor '.$this->faker->numberBetween(1, 3),
            'location_barcode' => 'BC-'.$this->faker->unique()->numerify('######'),
            'qr_code' => 'DESQOO:LOC:'.$code,
            'allow_stock_receipt' => true,
            'allow_stock_issue' => true,
            'allow_stock_transfer' => true,
            'allow_production_issue' => false,
            'allow_finished_goods' => false,
            'allow_mixed_items' => true,
            'capacity_tracking' => false,
            'maximum_capacity' => null,
            'capacity_unit_id' => null,
            'display_order' => 0,
            'remarks' => null,
            'status' => 'active',
        ];
    }
}
