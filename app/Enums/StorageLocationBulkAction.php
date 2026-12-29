<?php

namespace App\Enums;

enum StorageLocationBulkAction: string
{
    case Activate = 'activate';
    case Deactivate = 'deactivate';
    case Delete = 'delete';

    public function label(): string
    {
        return match ($this) {
            self::Activate => 'Activate',
            self::Deactivate => 'Deactivate',
            self::Delete => 'Delete',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
