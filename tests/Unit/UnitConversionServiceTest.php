<?php

use App\Models\Unit;
use App\Services\UnitConversionService;

function makeUnit(
    int $id,
    string $name,
    string $symbol,
    bool $isBase,
    string $factor,
    int $precision = 2,
    bool $isVariableFactor = false,
    string $status = 'active',
    ?int $baseUnitId = null,
): Unit {
    $unit = new Unit([
        'unit_code' => "UOM-{$id}",
        'unit_name' => $name,
        'unit_symbol' => $symbol,
        'is_base_unit' => $isBase,
        'base_unit_id' => $isBase ? null : $baseUnitId,
        'conversion_factor' => $factor,
        'is_variable_factor' => $isVariableFactor,
        'decimal_precision' => $precision,
        'allow_decimal_quantity' => $precision > 0,
        'status' => $status,
    ]);
    $unit->id = $id;

    return $unit;
}

test('converts km to m with exact precision', function (): void {
    $service = new UnitConversionService;
    $metre = makeUnit(10, 'Metre', 'm', true, '1.0000000000', 3);
    $km = makeUnit(13, 'Kilometre', 'km', false, '1000.0000000000', 3, false, 'active', 10);

    $result = $service->convert('2.5', $km, $metre);

    expect($result['converted_quantity'])->toBe('2500.000')
        ->and($result['effective_factor'])->toBe('1000')
        ->and($result['precision'])->toBe(3);
});

test('converts mg to g with exact precision', function (): void {
    $service = new UnitConversionService;
    $mg = makeUnit(8, 'Milligram', 'mg', false, '0.0000010000', 2, false, 'active', 6);
    $g = makeUnit(7, 'Gram', 'g', false, '0.0010000000', 2, false, 'active', 6);

    expect($service->convertQuantity('2500', $mg, $g))->toBe('2.50')
        ->and($service->convertQuantity('1255', $mg, $g))->toBe('1.26'); // half-up rounding
});

test('converts ft² to m² with exact precision', function (): void {
    $service = new UnitConversionService;
    $sqm = makeUnit(14, 'Square Metre', 'm²', true, '1.0000000000', 4);
    $sqft = makeUnit(15, 'Square Foot', 'ft²', false, '0.0929030400', 4, false, 'active', 14);

    expect($service->convertQuantity('100', $sqft, $sqm))->toBe('9.2903');
});

test('converts s to hr with exact precision', function (): void {
    $service = new UnitConversionService;
    $hr = makeUnit(19, 'Hour', 'hr', true, '1.0000000000', 2);
    $sec = makeUnit(21, 'Second', 's', false, '0.0002777778', 2, false, 'active', 19);

    expect($service->convertQuantity('3600', $sec, $hr))->toBe('1.00')
        ->and($service->convertQuantity('1800', $sec, $hr))->toBe('0.50');
});

test('rejects conversion between units with different base units', function (): void {
    $service = new UnitConversionService;
    $kg = makeUnit(6, 'Kilogram', 'kg', true, '1.0000000000', 3);
    $m = makeUnit(10, 'Metre', 'm', true, '1.0000000000', 3);

    expect(fn () => $service->convert(10, $kg, $m))
        ->toThrow(DomainException::class, 'Conversion requires units that share a base unit');
});

test('rejects conversion with variable-factor packaging units', function (): void {
    $service = new UnitConversionService;
    $box = makeUnit(22, 'Box', 'box', true, '1.0000000000', 0);
    $carton = makeUnit(23, 'Carton', 'ctn', false, '1.0000000000', 0, true, 'active', 22);

    expect(fn () => $service->convert(5, $box, $carton))
        ->toThrow(DomainException::class, 'variable conversion factor');
});

test('rejects variable-factor units', function (string $name, string $symbol): void {
    $service = new UnitConversionService;
    $piece = makeUnit(1, 'Piece', 'pcs', true, '1.0000000000', 0);
    $variable = makeUnit(2, $name, $symbol, false, '1.0000000000', 0, true, 'active', 1);

    expect(fn () => $service->convert(1, $variable, $piece))
        ->toThrow(DomainException::class, 'variable conversion factor');
})->with([
    ['Set', 'set'],
    ['Carton', 'ctn'],
    ['Pack', 'pk'],
    ['Roll', 'rl'],
    ['Bundle', 'bdl'],
]);

test('rejects inactive units', function (): void {
    $service = new UnitConversionService;
    $kg = makeUnit(6, 'Kilogram', 'kg', true, '1.0000000000', 3);
    $g = makeUnit(7, 'Gram', 'g', false, '0.0010000000', 2, false, 'inactive', 6);

    expect(fn () => $service->convert(1, $kg, $g))
        ->toThrow(DomainException::class, 'Inactive units cannot be used');
});

test('rejects oversized or scientific notation quantities', function (string $badQty): void {
    $service = new UnitConversionService;
    $kg = makeUnit(6, 'Kilogram', 'kg', true, '1.0000000000', 3);
    $g = makeUnit(7, 'Gram', 'g', false, '0.0010000000', 2, false, 'active', 6);

    expect(fn () => $service->convert($badQty, $kg, $g))
        ->toThrow(InvalidArgumentException::class, 'Invalid numeric quantity');
})->with([
    'exceeds 32 chars' => [str_repeat('1', 33)],
    'exceeds 18 integer digits' => [str_repeat('9', 19)],
    'exceeds 10 fractional digits' => ['1.12345678901'],
    'scientific notation' => ['1e5'],
]);
