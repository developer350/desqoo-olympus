<?php

namespace App\Enums;

enum RackType: string
{
    case HeavyDuty = 'heavy_duty';
    case MediumDuty = 'medium_duty';
    case LightDuty = 'light_duty';
    case Pallet = 'pallet';
    case Cantilever = 'cantilever';
    case Shelving = 'shelving';
    case Bin = 'bin';
    case Mobile = 'mobile';

    public function label(): string
    {
        return match ($this) {
            self::HeavyDuty => 'Heavy Duty Rack',
            self::MediumDuty => 'Medium Duty Rack',
            self::LightDuty => 'Light Duty Rack',
            self::Pallet => 'Pallet Rack',
            self::Cantilever => 'Cantilever Rack',
            self::Shelving => 'Shelving Rack',
            self::Bin => 'Bin Rack',
            self::Mobile => 'Mobile Rack',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            self::cases(),
        );
    }

    public static function labelFor(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $case = self::tryFrom($value);
        if ($case !== null) {
            return $case->label();
        }

        return ucwords(str_replace(['_', '-'], ' ', $value));
    }

    public static function fromLabelOrValue(?string $input): ?self
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $byValue = self::tryFrom(strtolower(str_replace([' ', '-'], '_', $trimmed)));
        if ($byValue !== null) {
            return $byValue;
        }

        $normalized = strtolower($trimmed);
        foreach (self::cases() as $case) {
            if (strtolower($case->label()) === $normalized) {
                return $case;
            }
        }

        return null;
    }
}
