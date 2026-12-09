<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Enums;

/** Decision O3: draft → published ⇄ suspended, and back to draft. Only published outlets are public. */
enum OutletStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Suspended = 'suspended';
}
