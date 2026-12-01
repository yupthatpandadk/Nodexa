<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Mobile\AuthController;
use Pterodactyl\Http\Controllers\Api\Mobile\AppInfoController;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:authentication')->name('api.mobile.login');
Route::post('/auth/checkpoint', [AuthController::class, 'checkpoint'])->middleware('throttle:authentication')->name('api.mobile.checkpoint');

Route::get('/app', [AppInfoController::class, 'index'])->middleware('throttle:60,1')->name('api.mobile.app');
