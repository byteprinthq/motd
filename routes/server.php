<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ServerList\ListController;

// /api/client/servers/{server}/extensions/motd. The panel lets every person of a server through: each action checks its own right.
Route::controller(ListController::class)->group(function (): void {
    Route::get('/', 'page');
    Route::get('/now', 'now');
    Route::get('/ready', 'ready');
    Route::put('/on', 'turn');
    Route::put('/texts', 'texts');
    Route::post('/picture', 'picture');
    Route::put('/work', 'work');
    Route::put('/wake', 'wake');
});
