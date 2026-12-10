<?php

declare(strict_types=1);

namespace App\Modules\Diary\Enums;

enum EntryKind: string
{
    case MenuItem = 'menu_item';
    case Product = 'product';
    case Manual = 'manual';
}
