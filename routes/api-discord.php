<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Discord\InteractionController;

// Discord Interactions Endpoint URL: https://<panel>/api/discord/interactions
// Authenticated by Discord's Ed25519 request signature, not by a session or key.
Route::post('/interactions', InteractionController::class)->middleware('throttle:600,1')->name('api.discord.interactions');
