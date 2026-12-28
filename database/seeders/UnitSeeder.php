<?php

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\UnitCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $categories = [
                [
                    'category_code' => 'UCAT-001',
                    'category_name' => 'Quantity',
                    'description' => 'Discrete count and piece-based units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 10,
                ],
                [
                    'category_code' => 'UCAT-002',
                    'category_name' => 'Weight',
                    'description' => 'Mass and weight measurement units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 20,
                ],
                [
                    'category_code' => 'UCAT-003',
                    'category_name' => 'Length',
                    'description' => 'Linear dimension measurement units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 30,
                ],
                [
                    'category_code' => 'UCAT-004',
                    'category_name' => 'Area',
                    'description' => 'Surface area measurement units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 40,
                ],
                [
                    'category_code' => 'UCAT-005',
                    'category_name' => 'Volume',
                    'description' => 'Liquid and volumetric capacity units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 50,
                ],
                [
                    'category_code' => 'UCAT-006',
                    'category_name' => 'Time',
                    'description' => 'Duration and machine/labour time units.',
                    'allows_standard_conversion' => true,
                    'display_order' => 60,
                ],
                [
                    'category_code' => 'UCAT-007',
                    'category_name' => 'Packaging',
                    'description' => 'Packaging units with item-specific or variable contents.',
                    'allows_standard_conversion' => false,
                    'display_order' => 70,
                ],
            ];

            $categoryIds = [];
            foreach ($categories as $cat) {
                $existing = UnitCategory::query()
                    ->where('category_code', $cat['category_code'])
                    ->first();

                if ($existing !== null) {
                    $categoryIds[$cat['category_code']] = $existing->id;

                    continue;
                }

                $created = UnitCategory::query()->create([
                    'category_code' => $cat['category_code'],
                    'category_name' => $cat['category_name'],
                    'normalized_name' => UnitCategory::normalizeName($cat['category_name']),
                    'description' => $cat['description'],
                    'allows_standard_conversion' => $cat['allows_standard_conversion'],
                    'display_order' => $cat['display_order'],
                    'status' => 'active',
                ]);

                $categoryIds[$cat['category_code']] = $created->id;
            }

            $units = [
                // Quantity (UCAT-001)
                ['unit_code' => 'UOM-001', 'unit_name' => 'Piece', 'unit_symbol' => 'pcs', 'cat' => 'UCAT-001', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 0, 'dec' => false, 'order' => 10],
                ['unit_code' => 'UOM-002', 'unit_name' => 'Set', 'unit_symbol' => 'set', 'cat' => 'UCAT-001', 'is_base' => false, 'base' => 'UOM-001', 'factor' => '1.0000000000', 'variable' => true, 'prec' => 0, 'dec' => false, 'order' => 20],
                ['unit_code' => 'UOM-003', 'unit_name' => 'Pair', 'unit_symbol' => 'pr', 'cat' => 'UCAT-001', 'is_base' => false, 'base' => 'UOM-001', 'factor' => '2.0000000000', 'variable' => false, 'prec' => 0, 'dec' => false, 'order' => 30],
                ['unit_code' => 'UOM-004', 'unit_name' => 'Dozen', 'unit_symbol' => 'dz', 'cat' => 'UCAT-001', 'is_base' => false, 'base' => 'UOM-001', 'factor' => '12.0000000000', 'variable' => false, 'prec' => 0, 'dec' => false, 'order' => 40],
                ['unit_code' => 'UOM-005', 'unit_name' => 'Unit', 'unit_symbol' => 'unt', 'cat' => 'UCAT-001', 'is_base' => false, 'base' => 'UOM-001', 'factor' => '1.0000000000', 'variable' => false, 'prec' => 0, 'dec' => false, 'order' => 50],

                // Weight (UCAT-002)
                ['unit_code' => 'UOM-006', 'unit_name' => 'Kilogram', 'unit_symbol' => 'kg', 'cat' => 'UCAT-002', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 3, 'dec' => true, 'order' => 60],
                ['unit_code' => 'UOM-007', 'unit_name' => 'Gram', 'unit_symbol' => 'g', 'cat' => 'UCAT-002', 'is_base' => false, 'base' => 'UOM-006', 'factor' => '0.0010000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 70],
                ['unit_code' => 'UOM-008', 'unit_name' => 'Milligram', 'unit_symbol' => 'mg', 'cat' => 'UCAT-002', 'is_base' => false, 'base' => 'UOM-006', 'factor' => '0.0000010000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 80],
                ['unit_code' => 'UOM-009', 'unit_name' => 'Tonne', 'unit_symbol' => 't', 'cat' => 'UCAT-002', 'is_base' => false, 'base' => 'UOM-006', 'factor' => '1000.0000000000', 'variable' => false, 'prec' => 3, 'dec' => true, 'order' => 90],

                // Length (UCAT-003)
                ['unit_code' => 'UOM-010', 'unit_name' => 'Metre', 'unit_symbol' => 'm', 'cat' => 'UCAT-003', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 3, 'dec' => true, 'order' => 100],
                ['unit_code' => 'UOM-011', 'unit_name' => 'Millimetre', 'unit_symbol' => 'mm', 'cat' => 'UCAT-003', 'is_base' => false, 'base' => 'UOM-010', 'factor' => '0.0010000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 110],
                ['unit_code' => 'UOM-012', 'unit_name' => 'Centimetre', 'unit_symbol' => 'cm', 'cat' => 'UCAT-003', 'is_base' => false, 'base' => 'UOM-010', 'factor' => '0.0100000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 120],
                ['unit_code' => 'UOM-013', 'unit_name' => 'Kilometre', 'unit_symbol' => 'km', 'cat' => 'UCAT-003', 'is_base' => false, 'base' => 'UOM-010', 'factor' => '1000.0000000000', 'variable' => false, 'prec' => 3, 'dec' => true, 'order' => 130],

                // Area (UCAT-004)
                ['unit_code' => 'UOM-014', 'unit_name' => 'Square Metre', 'unit_symbol' => 'm²', 'cat' => 'UCAT-004', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 4, 'dec' => true, 'order' => 140],
                ['unit_code' => 'UOM-015', 'unit_name' => 'Square Foot', 'unit_symbol' => 'ft²', 'cat' => 'UCAT-004', 'is_base' => false, 'base' => 'UOM-014', 'factor' => '0.0929030400', 'variable' => false, 'prec' => 4, 'dec' => true, 'order' => 150],
                ['unit_code' => 'UOM-016', 'unit_name' => 'Square Centimetre', 'unit_symbol' => 'cm²', 'cat' => 'UCAT-004', 'is_base' => false, 'base' => 'UOM-014', 'factor' => '0.0001000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 160],

                // Volume (UCAT-005)
                ['unit_code' => 'UOM-017', 'unit_name' => 'Litre', 'unit_symbol' => 'L', 'cat' => 'UCAT-005', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 3, 'dec' => true, 'order' => 170],
                ['unit_code' => 'UOM-018', 'unit_name' => 'Millilitre', 'unit_symbol' => 'mL', 'cat' => 'UCAT-005', 'is_base' => false, 'base' => 'UOM-017', 'factor' => '0.0010000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 180],

                // Time (UCAT-006)
                ['unit_code' => 'UOM-019', 'unit_name' => 'Hour', 'unit_symbol' => 'hr', 'cat' => 'UCAT-006', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 190],
                ['unit_code' => 'UOM-020', 'unit_name' => 'Minute', 'unit_symbol' => 'min', 'cat' => 'UCAT-006', 'is_base' => false, 'base' => 'UOM-019', 'factor' => '0.0166666667', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 200],
                ['unit_code' => 'UOM-021', 'unit_name' => 'Second', 'unit_symbol' => 's', 'cat' => 'UCAT-006', 'is_base' => false, 'base' => 'UOM-019', 'factor' => '0.0002777778', 'variable' => false, 'prec' => 2, 'dec' => true, 'order' => 210],

                // Packaging (UCAT-007)
                ['unit_code' => 'UOM-022', 'unit_name' => 'Box', 'unit_symbol' => 'box', 'cat' => 'UCAT-007', 'is_base' => true, 'base' => null, 'factor' => '1.0000000000', 'variable' => false, 'prec' => 0, 'dec' => false, 'order' => 220],
                ['unit_code' => 'UOM-023', 'unit_name' => 'Carton', 'unit_symbol' => 'ctn', 'cat' => 'UCAT-007', 'is_base' => false, 'base' => 'UOM-022', 'factor' => '1.0000000000', 'variable' => true, 'prec' => 0, 'dec' => false, 'order' => 230],
                ['unit_code' => 'UOM-024', 'unit_name' => 'Pack', 'unit_symbol' => 'pk', 'cat' => 'UCAT-007', 'is_base' => false, 'base' => 'UOM-022', 'factor' => '1.0000000000', 'variable' => true, 'prec' => 0, 'dec' => false, 'order' => 240],
                ['unit_code' => 'UOM-025', 'unit_name' => 'Roll', 'unit_symbol' => 'rl', 'cat' => 'UCAT-007', 'is_base' => false, 'base' => 'UOM-022', 'factor' => '1.0000000000', 'variable' => true, 'prec' => 0, 'dec' => false, 'order' => 250],
                ['unit_code' => 'UOM-026', 'unit_name' => 'Bundle', 'unit_symbol' => 'bdl', 'cat' => 'UCAT-007', 'is_base' => false, 'base' => 'UOM-022', 'factor' => '1.0000000000', 'variable' => true, 'prec' => 0, 'dec' => false, 'order' => 260],
            ];

            $unitIds = [];
            foreach ($units as $item) {
                $existing = Unit::query()
                    ->where('unit_code', $item['unit_code'])
                    ->first();

                if ($existing !== null) {
                    $unitIds[$item['unit_code']] = $existing->id;

                    continue;
                }

                $created = Unit::query()->create([
                    'unit_code' => $item['unit_code'],
                    'unit_name' => $item['unit_name'],
                    'normalized_name' => Unit::normalizeName($item['unit_name']),
                    'unit_symbol' => $item['unit_symbol'],
                    'normalized_symbol' => Unit::normalizeSymbol($item['unit_symbol']),
                    'is_base_unit' => $item['is_base'],
                    'base_unit_id' => $item['base'] !== null ? ($unitIds[$item['base']] ?? null) : null,
                    'conversion_factor' => $item['factor'],
                    'is_variable_factor' => $item['variable'],
                    'decimal_precision' => $item['prec'],
                    'allow_decimal_quantity' => $item['dec'],
                    'display_order' => $item['order'],
                    'status' => 'active',
                ]);

                $unitIds[$item['unit_code']] = $created->id;
            }

            $this                ->reconcileSequence('unit_category', 'UCAT-', UnitCategory::query()->pluck('category_code')->all());
            $this->reconcileSequence('unit', 'UOM-', Unit::query()->pluck('unit_code')->all());
        });
    }

    /**
     * @param  list<string>  $codes
     */
    private function reconcileSequence(string $key, string $prefix, array $codes): void
    {
        $max = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';

        foreach ($codes as $code) {
            if (is_string($code) && preg_match($pattern, $code, $matches) === 1 && strlen($matches[1]) <= 8) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        DB::table('code_sequences')->insertOrIgnore([
            'key' => $key,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DB::table('code_sequences')
            ->where('key', $key)
            ->lockForUpdate()
            ->first();

        $current = $sequence !== null ? (int) $sequence->last_number : 0;
        if ($max > $current) {
            DB::table('code_sequences')
                ->where('key', $key)
                ->update([
                    'last_number' => $max,
                    'updated_at' => now(),
                ]);
        }
    }
}
