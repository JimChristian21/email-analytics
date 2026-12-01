<?php

namespace App\Enums;

enum ContactBulkAction: string
{
    case Delete = 'delete';
    case AddToGroup = 'add_to_group';
    case RemoveFromGroup = 'remove_from_group';
}
