<?php

namespace App\Enums;

enum WarehouseType: string
{
    case RawMaterial = 'raw_material';
    case Component = 'component';
    case WorkInProgress = 'work_in_progress';
    case FinishedGoods = 'finished_goods';
    case PackingMaterial = 'packing_material';
    case SpareParts = 'spare_parts';
    case Scrap = 'scrap';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::RawMaterial => 'Raw Material',
            self::Component => 'Component',
            self::WorkInProgress => 'Work-in-Progress',
            self::FinishedGoods => 'Finished Goods',
            self::PackingMaterial => 'Packing Material',
            self::SpareParts => 'Spare Parts',
            self::Scrap => 'Scrap',
            self::General => 'General',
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

    public static function tryFromLabelOrValue(?string $input): ?self
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $direct = self::tryFrom(strtolower($trimmed));
        if ($direct !== null) {
            return $direct;
        }

        $normalized = strtolower((string) preg_replace('/[\s_-]+/', '', $trimmed));
        foreach (self::cases() as $case) {
            $caseNorm = strtolower((string) preg_replace('/[\s_-]+/', '', $case->label()));
            if ($caseNorm === $normalized) {
                return $case;
            }
        }

        return null;
    }
}
