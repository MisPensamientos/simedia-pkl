<?php

use App\Http\Controllers\Api\V1\InstagramAccountController;
use Illuminate\Support\Facades\Route;

/*
 * JSON endpoints the pages call for mutations.
 *
 * Reads travel as Inertia props, not through here: a page already receives its data with the HTML,
 * and a second fetch for the same rows would only add a loading state. Session auth is Laravel's
 * own `web` guard, so no token is involved.
 */
Route::middleware(['web', 'auth'])->prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('/instagram-accounts/{instagramAccount}/connection', [InstagramAccountController::class, 'connection'])
        ->name('instagram-accounts.connection');
});
