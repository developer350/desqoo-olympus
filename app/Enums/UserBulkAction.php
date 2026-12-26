<?php

namespace App\Enums;

enum UserBulkAction: string
{
    case Activate = 'activate';
    case Deactivate = 'deactivate';
    case SendResetLink = 'send_reset_link';
    case Delete = 'delete';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function policyAbility(): string
    {
        return match ($this) {
            self::Activate, self::Deactivate => 'toggleStatus',
            self::SendResetLink => 'sendResetLink',
            self::Delete => 'delete',
        };
    }
}
