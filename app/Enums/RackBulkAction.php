<?php

namespace App\Enums;

enum RackBulkAction: string
{
    case Activate = 'activate';
    case Deactivate = 'deactivate';
    case Delete = 'delete';
}
