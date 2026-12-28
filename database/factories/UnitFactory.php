<?php

namespace Database\Factories;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = mb_convert_case($this->faker->unique()->words(2, true), MB_CASE_TITLE, 'UTF-8');
        $symbol = strtolower($this->faker->unique()->lexify('u??'));

        return [
            'unit_code' => 'UOM-'.$this->faker->unique()->numberBetween(100, 99999),
            'unit_name' => $name,
            'normalized_name' => Unit::normalizeName($name),
            'unit_symbol' => $symbol,
            'normalized_symbol' => Unit::normalizeSymbol($symbol),
            'is_base_unit' => true,
            'base_unit_id' => null,
            'conversion_factor' => '1.0000000000',
            'is_variable_factor' => false,
            'decimal_precision' => 0,
            'allow_decimal_quantity' => false,
            'display_order' => $this->faker->numberBetween(0, 100),
            'description' => $this->faker->optional()->sentence(),
            'remarks' => null,
            'status' => 'active',
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function derivedFrom(Unit $baseUnit, string $factor = '10.0000000000'): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_base_unit' => false,
            'base_unit_id' => $baseUnit->id,
            'conversion_factor' => $factor,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'inactive',
        ]);
    }

    public function withDecimals(int $precision = 2): static
    {
        return $this->state(fn (array $attributes): array => [
            'allow_decimal_quantity' => true,
            'decimal_precision' => $precision,
        ]);
    }

    public function variableFactor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_variable_factor' => true,
        ]);
    }
}
