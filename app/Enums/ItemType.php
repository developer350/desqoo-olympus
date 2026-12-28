<?php

namespace App\Enums;

enum ItemType: string
{
    case RawMaterial = 'raw_material';
    case Component = 'component';
    case Consumable = 'consumable';
    case SemiFinished = 'semi_finished';
    case FinishedGood = 'finished_good';
    case SparePart = 'spare_part';
    case PackingMaterial = 'packing_material';
    case Scrap = 'scrap';

    public function label(): string
    {
        return match ($this) {
            self::RawMaterial => 'Raw Material',
            self::Component => 'Component',
            self::Consumable => 'Consumable',
            self::SemiFinished => 'Semi-Finished',
            self::FinishedGood => 'Finished Good',
            self::SparePart => 'Spare Part',
            self::PackingMaterial => 'Packing Material',
            self::Scrap => 'Scrap',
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
}
