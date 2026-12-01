<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Mobile;

Route::get('/me', [Mobile\AuthController::class, 'me'])->name('api.mobile.me');
Route::post('/auth/logout', [Mobile\AuthController::class, 'logout'])->name('api.mobile.logout');
Route::get('/notifications/feed', [Mobile\NotificationFeedController::class, 'index'])->name('api.mobile.feed');

Route::prefix('/client')->group(function () {
    Route::get('/overview', [Mobile\ClientAreaController::class, 'overview']);
    Route::get('/wallet', [Mobile\ClientAreaController::class, 'wallet']);
    Route::get('/invoices', [Mobile\ClientAreaController::class, 'invoices']);
    Route::get('/services', [Mobile\ClientAreaController::class, 'services']);
    Route::get('/notifications', [Mobile\ClientAreaController::class, 'notifications']);
    Route::post('/notifications/read', [Mobile\ClientAreaController::class, 'readNotifications']);

    Route::get('/tickets', [Mobile\TicketController::class, 'index']);
    Route::get('/tickets/options', [Mobile\TicketController::class, 'options']);
    Route::post('/tickets', [Mobile\TicketController::class, 'store']);
    Route::get('/tickets/{ticket}', [Mobile\TicketController::class, 'show'])->whereNumber('ticket');
    Route::post('/tickets/{ticket}/reply', [Mobile\TicketController::class, 'reply'])->whereNumber('ticket');
    Route::post('/tickets/{ticket}/close', [Mobile\TicketController::class, 'close'])->whereNumber('ticket');
});

Route::prefix('/admin')->group(function () {
    Route::get('/overview', [Mobile\AdminController::class, 'overview']);
    Route::get('/servers', [Mobile\AdminController::class, 'servers']);
    Route::post('/servers/{server}/suspension', [Mobile\AdminController::class, 'suspension'])->whereNumber('server');
    Route::get('/users', [Mobile\AdminController::class, 'users']);
    Route::get('/nodes', [Mobile\AdminController::class, 'nodes']);
    Route::get('/tickets', [Mobile\AdminController::class, 'tickets']);
    Route::get('/tickets/{ticket}', [Mobile\AdminController::class, 'ticket'])->whereNumber('ticket');
    Route::post('/tickets/{ticket}/reply', [Mobile\AdminController::class, 'reply'])->whereNumber('ticket');
});
