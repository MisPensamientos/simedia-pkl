<?php

use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\ContentGenerationController;
use App\Http\Controllers\Api\V1\ImageGenerationBatchController;
use App\Http\Controllers\Api\V1\InstagramAccountController;
use App\Http\Controllers\Api\V1\NewsController;
use Illuminate\Support\Facades\Route;

/*
 * JSON endpoints the pages call for mutations.
 *
 * Reads travel as Inertia props, not through here: a page already receives its data with the HTML,
 * and a second fetch for the same rows would only add a loading state. Session auth is Laravel's
 * own `web` guard, so no token is involved.
 *
 * The throttle is on the whole group: an authenticated account should not be able to fill storage
 * with saves or spend the image quota by looping a request.
 */
Route::middleware(['web', 'auth', 'throttle:60,1'])->prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('/instagram-accounts/{instagramAccount}/connection', [InstagramAccountController::class, 'connection'])
        ->name('instagram-accounts.connection');

    Route::get('/news', [NewsController::class, 'index'])->name('news.index');

    Route::post('/contents', [ContentController::class, 'store'])->name('contents.store');
    // Registered before `/contents/{content}`, otherwise the literals "publish" and "bulk" are
    // bound as ids.
    Route::post('/contents/publish', [ContentController::class, 'publish'])->name('contents.publish');
    Route::delete('/contents/bulk', [ContentController::class, 'destroyMany'])->name('contents.destroy-many');
    Route::get('/contents/{content}', [ContentController::class, 'show'])->name('contents.show');
    Route::delete('/contents/{content}', [ContentController::class, 'destroy'])->name('contents.destroy');

    Route::post('/contents/{content}/generations', [ContentGenerationController::class, 'store'])
        ->name('contents.generations.store');
    Route::get('/contents/{content}/generations/{generation}', [ContentGenerationController::class, 'show'])
        ->name('contents.generations.show');

    Route::post('/contents/{content}/image-generations/batches', [ImageGenerationBatchController::class, 'store'])
        ->name('contents.image-generations.batches.store');
    Route::get('/contents/{content}/image-generations/batches/{batch}', [ImageGenerationBatchController::class, 'show'])
        ->name('contents.image-generations.batches.show');
});
