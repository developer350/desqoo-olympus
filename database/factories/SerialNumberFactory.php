<?php

namespace Database\Factories;

use App\Enums\SerialLifecycleStatus;
use App\Models\Item;
use App\Models\SerialNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SerialNumber>
 */
class SerialNumberFactory extends Factory
{
    protected $model = SerialNumber::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = $this->faker->unique()->numberBetween(10000, 99999);

        return [
            'serial_code' => 'SN-'.$seq,
            'serial_number' => 'SER-'.$seq,
            'item_id' => Item::factory()->state(['track_serial_number' => true]),
            'internal_reference' => 'REF-'.$seq,
            'description' => $this->faker->sentence(),
            'remarks' => null,
            'lifecycle_status' => SerialLifecycleStatus::Created->value,
            'warehouse_id' => null,
            'storage_location_id' => null,
            'rack_id' => null,
            'stock_status_id' => null,
            'current_quantity' => '0.0000',
        ];
    }
}
