<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\LanguageMiddleware;
use ServerList\NodeController;

// /api/admin/extensions/motd, administrators only.
Route::get('/nodes/{node:id}', [NodeController::class, 'show'])->middleware(LanguageMiddleware::class)->whereNumber('node');
