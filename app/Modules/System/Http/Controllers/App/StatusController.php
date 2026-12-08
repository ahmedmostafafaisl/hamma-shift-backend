<?php

declare(strict_types=1);

namespace App\Modules\System\Http\Controllers\App;

use Illuminate\Http\JsonResponse;

/**
 * Public, unauthenticated. Returns no environment details, versions of software
 * or configuration: only that the API answers and which API version it speaks.
 * The shared response envelope arrives in Step 3.2; the shape below already matches it.
 */
final class StatusController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'status' => 'ok',
                'api_version' => 'v1',
            ],
        ]);
    }
}
