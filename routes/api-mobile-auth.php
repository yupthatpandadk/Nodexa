<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Mobile\AuthController;

Route::post('/login', [AuthController::class, 'login'])->name('api.mobile.login');
Route::post('/checkpoint', [AuthController::class, 'checkpoint'])->name('api.mobile.checkpoint');
