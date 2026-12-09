<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Exceptions;

use App\Modules\Outlets\Models\Outlet;

final class GalleryFullException extends OutletException
{
    public function __construct()
    {
        parent::__construct(['max' => Outlet::GALLERY_MAX]);
    }

    public function errorCode(): string
    {
        return 'GALLERY_FULL';
    }

    public function status(): int
    {
        return 422;
    }
}
