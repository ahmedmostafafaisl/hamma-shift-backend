<?php

declare(strict_types=1);

use App\Modules\System\Http\Controllers\App\StatusController;
use Illuminate\Support\Facades\Route;

// GET /api/v1/app/status  →  route name "app.system.status"
Route::get('status', StatusController::class)->name('system.status');
