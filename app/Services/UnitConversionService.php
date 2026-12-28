<?php

namespace App\Services;

use App\Models\Unit;
use DomainException;
use InvalidArgumentException;

class UnitConversionService
{
    public const INTERNAL_SCALE = 16;

    /**
     * Convert a quantity between units that share the same base-unit lineage.
     *
     * @return array{
     *     quantity: string,
     *     converted_quantity: string,
     *     from_unit_id: int,
     *     to_unit_id: int,
     *     from_symbol: string,
     *     to_symbol: string,
     *     effective_factor: string,
     *     precision: int
     * }
     */
    public function convert(
        string|int|float $quantity,
        Unit $fromUnit,
        Unit $toUnit,
        ?int $precision = null,
    ): array {
        $normalizedQty = $this->normalizeNumericString($quantity);

        $this->assertConvertible($fromUnit, $toUnit);

        $targetPrecision = $precision ?? (int) $toUnit->decimal_precision;
        if ($targetPrecision < 0 || $targetPrecision > 10) {
            throw new InvalidArgumentException('Target precision must be between 0 and 10.');
        }

        $fromFactor = $this->normalizeFactor($fromUnit);
        $toFactor = $this->normalizeFactor($toUnit);

        if ($fromUnit->id === $toUnit->id) {
            $effectiveFactor = bcadd('1', '0', self::INTERNAL_SCALE);
            $rawConverted = $normalizedQty;
        } else {
            // 1 fromUnit = fromFactor * baseUnit; 1 toUnit = toFactor * baseUnit
            // converted = quantity * (fromFactor / toFactor)
            $effectiveFactor = bcdiv($fromFactor, $toFactor, self::INTERNAL_SCALE);
            $baseQuantity = bcmul($normalizedQty, $fromFactor, self::INTERNAL_SCALE);
            $rawConverted = bcdiv($baseQuantity, $toFactor, self::INTERNAL_SCALE);
        }

        $rounded = $this->roundHalfUp($rawConverted, $targetPrecision);

        return [
            'quantity' => $normalizedQty,
            'converted_quantity' => $rounded,
            'from_unit_id' => $fromUnit->id,
            'to_unit_id' => $toUnit->id,
            'from_symbol' => $fromUnit->unit_symbol,
            'to_symbol' => $toUnit->unit_symbol,
            'effective_factor' => $this->trimTrailingZeros($effectiveFactor),
            'precision' => $targetPrecision,
        ];
    }

    public function convertQuantity(
        string|int|float $quantity,
        Unit $fromUnit,
        Unit $toUnit,
        ?int $precision = null,
    ): string {
        return $this->convert($quantity, $fromUnit, $toUnit, $precision)['converted_quantity'];
    }

    private function assertConvertible(Unit $fromUnit, Unit $toUnit): void
    {
        if (! $fromUnit->isActive() || ! $toUnit->isActive()) {
            throw new DomainException('Inactive units cannot be used for conversion.');
        }

        $fromBaseId = $fromUnit->is_base_unit ? $fromUnit->id : $fromUnit->base_unit_id;
        $toBaseId = $toUnit->is_base_unit ? $toUnit->id : $toUnit->base_unit_id;
        if ($fromBaseId === null || $toBaseId === null || $fromBaseId !== $toBaseId) {
            throw new DomainException(
                "Conversion requires units that share a base unit ({$fromUnit->unit_symbol} vs {$toUnit->unit_symbol})."
            );
        }

        if ($fromUnit->is_variable_factor) {
            throw new DomainException(
                "Unit \"{$fromUnit->unit_name}\" ({$fromUnit->unit_symbol}) has a variable conversion factor and requires item-specific conversion."
            );
        }

        if ($toUnit->is_variable_factor) {
            throw new DomainException(
                "Unit \"{$toUnit->unit_name}\" ({$toUnit->unit_symbol}) has a variable conversion factor and requires item-specific conversion."
            );
        }
    }

    private function normalizeFactor(Unit $unit): string
    {
        if ($unit->is_base_unit) {
            return bcadd('1', '0', self::INTERNAL_SCALE);
        }

        $factor = $this->normalizeNumericString((string) $unit->conversion_factor);
        if (bccomp($factor, '0', self::INTERNAL_SCALE) <= 0) {
            throw new DomainException("Unit \"{$unit->unit_name}\" has an invalid conversion factor.");
        }

        return $factor;
    }

    private function normalizeNumericString(string|int|float $value): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_float($value)) {
            $raw = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        } else {
            $raw = trim($value);
        }

        if ($raw === '' || strlen($raw) > 32 || preg_match('/^[+-]?\d{1,18}(?:\.\d{1,10})?$/', $raw) !== 1) {
            throw new InvalidArgumentException("Invalid numeric quantity '{$raw}'.");
        }

        return bcadd($raw, '0', self::INTERNAL_SCALE);
    }

    private function roundHalfUp(string $value, int $precision): string
    {
        $isNegative = str_starts_with($value, '-');
        $abs = $isNegative ? substr($value, 1) : $value;

        $increment = $precision === 0
            ? '0.5'
            : '0.'.str_repeat('0', $precision).'5';

        $roundedAbs = bcadd($abs, $increment, $precision);

        if ($isNegative && bccomp($roundedAbs, '0', $precision) > 0) {
            return '-'.$roundedAbs;
        }

        return $roundedAbs;
    }

    private function trimTrailingZeros(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }

        $trimmed = rtrim(rtrim($value, '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }
}
