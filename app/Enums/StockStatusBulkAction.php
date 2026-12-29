<?php

namespace App\Enums;

enum StockStatusBulkAction: string
{
    case Activate = 'activate';
    case Deactivate = 'deactivate';
    case Delete = 'delete';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
