<?php

use App\Http\Controllers\Api\V1\ContentBatchController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\ContentGenerationController;
use App\Http\Controllers\Api\V1\ImageGenerationBatchController;
use App\Http\Controllers\Api\V1\ImageStyleController;
use App\Http\Controllers\Api\V1\InstagramAccountController;
use App\Http\Controllers\Api\V1\InstagramPostController;
use App\Http\Controllers\Api\V1\JobLogController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\MediaScrapeController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\PublicationController;
use App\Http\Controllers\Api\V1\ReferenceScrapeController;
use App\Http\Controllers\Api\V1\ReferenceSearchController;
use App\Http\Controllers\Api\V1\SentimentController;
use App\Http\Controllers\Api\V1\SlideImageGenerationController;
use App\Http\Controllers\Api\V1\TemplateController;
use App\Http\Controllers\Api\V1\TextRewriteController;
use App\Http\Controllers\Simedia\AnalyticsController;
use App\Http\Controllers\Simedia\CreateController;
use App\Services\Cache\SimediaCache;
use Illuminate\Http\Request;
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
    Route::post('/instagram-accounts', [InstagramAccountController::class, 'store'])
        ->name('instagram-accounts.store');
    Route::post('/instagram-accounts/complete', [InstagramAccountController::class, 'complete'])
        ->name('instagram-accounts.complete');
    Route::post('/instagram-accounts/{instagramAccount}/connection', [InstagramAccountController::class, 'connection'])
        ->name('instagram-accounts.connection');
    Route::post('/instagram-accounts/{instagramAccount}/verify', [InstagramAccountController::class, 'verify'])
        ->name('instagram-accounts.verify');
    Route::post('/instagram-accounts/{instagramAccount}/reconnect', [InstagramAccountController::class, 'reconnect'])
        ->name('instagram-accounts.reconnect');
    // The setup wizard's save: the province and the template an account publishes with.
    Route::patch('/instagram-accounts/{instagramAccount}/setup', [InstagramAccountController::class, 'updateSetup'])
        ->name('instagram-accounts.setup');
    Route::delete('/instagram-accounts/{instagramAccount}', [InstagramAccountController::class, 'destroy'])
        ->name('instagram-accounts.destroy');

    // Reference posts for the Create picker; only fetched when an operator asks, never on a page
    // load, because every run spends Apify credit.
    Route::post('/instagram-posts/refresh', [InstagramPostController::class, 'refresh'])
        ->middleware('throttle:6,1')
        ->name('instagram-posts.refresh');
    Route::get('/instagram-posts/refresh/status', [InstagramPostController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('instagram-posts.refresh.status');

    Route::get('/create-data', [CreateController::class, 'data'])->name('create.data');

    Route::get('/sync-version', function (Request $request, SimediaCache $cache) {
        return response()->json(['data' => ['version' => $cache->syncVersion($request->user()->id)]]);
    })->name('sync-version');

    // Insights are fetched only when the Analytics button asks; there is no scheduler.
    Route::post('/analytics/refresh', [AnalyticsController::class, 'refresh'])
        ->middleware('throttle:6,1')
        ->name('analytics.refresh');

    Route::get('/news', [NewsController::class, 'index'])->name('news.index');
    // No schedule: the article picker asks for a refresh, so the work happens when an operator
    // wants it. Rate limited because it reaches out to the publishers on every call.
    Route::post('/news/refresh', [NewsController::class, 'refresh'])
        ->middleware('throttle:6,1')
        ->name('news.refresh');
    Route::post('/news/search', [NewsController::class, 'search'])
        ->middleware('throttle:6,1')
        ->name('news.search');
    Route::post('/news/{newsItem}/contents', [NewsController::class, 'createContent'])
        ->name('news.contents.store');

    // A picture the wizard needs at a public HTTPS URL, which is what the save payload accepts.
    Route::post('/media', [MediaController::class, 'store'])->name('media.store');
    Route::post('/text/rewrite', [TextRewriteController::class, 'rewrite'])
        ->middleware('throttle:20,1')
        ->name('text.rewrite');
    Route::post('/images/generate', [SlideImageGenerationController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('images.generate');
    // Same-origin copies of pictures from other hosts, so the export canvas can read them.
    Route::post('/media/proxy', [MediaController::class, 'proxy'])->name('media.proxy');

    // Inspect a pasted URL only when an operator asks; importing is a second, explicit step.
    Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::post('/templates/restore-defaults', [TemplateController::class, 'restoreDefaults'])->name('templates.restore-defaults');
    Route::post('/templates/frames', [TemplateController::class, 'uploadFrame'])->name('templates.frames');
    Route::post('/templates/refine', [TemplateController::class, 'refine'])
        ->middleware('throttle:20,1')
        ->name('templates.refine');
    Route::post('/templates/analyze', [TemplateController::class, 'analyze'])
        ->middleware('throttle:20,1')
        ->name('templates.analyze');
    Route::patch('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
    Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    Route::post('/media/scrape', [MediaScrapeController::class, 'scrape'])
        ->middleware('throttle:20,1')
        ->name('media.scrape');
    Route::post('/media/import', [MediaScrapeController::class, 'import'])
        ->middleware('throttle:20,1')
        ->name('media.import');

    Route::get('/batches/{batch}', [ContentBatchController::class, 'show'])->name('batches.show');
    Route::post('/batches', [ContentBatchController::class, 'store'])->name('batches.store');
    Route::post('/batches/{batch}/retry', [ContentBatchController::class, 'retry'])->name('batches.retry');

    Route::post('/contents', [ContentController::class, 'store'])->name('contents.store');
    // Registered before `/contents/{content}`, otherwise the literals "publish" and "bulk" are
    // bound as ids.
    Route::post('/contents/publish', [ContentController::class, 'publish'])->name('contents.publish');
    Route::post('/contents/{content}/schedule', [ContentController::class, 'schedule'])->name('contents.schedule');
    Route::delete('/contents/bulk', [ContentController::class, 'destroyMany'])->name('contents.destroy-many');
    Route::get('/contents/{content}', [ContentController::class, 'show'])->name('contents.show');
    Route::patch('/contents/{content}', [ContentController::class, 'update'])->name('contents.update');
    Route::patch('/contents/{content}/rendered-media', [ContentController::class, 'updateRenderedMedia'])->name('contents.rendered-media');
    // Picking the text version is an explicit operator action; the AI job never selects its own.
    Route::patch('/contents/{content}/selected-version', [ContentController::class, 'selectVersion'])
        ->name('contents.selected-version');
    Route::delete('/contents/{content}', [ContentController::class, 'destroy'])->name('contents.destroy');

    Route::post('/contents/{content}/generations', [ContentGenerationController::class, 'store'])
        ->name('contents.generations.store');
    Route::get('/contents/{content}/generations/{generation}', [ContentGenerationController::class, 'show'])
        ->name('contents.generations.show');

    Route::get('/image-styles', [ImageStyleController::class, 'index'])->name('image-styles.index');

    Route::post('/contents/{content}/image-generations/batches', [ImageGenerationBatchController::class, 'store'])
        ->name('contents.image-generations.batches.store');
    Route::get('/contents/{content}/image-generations/batches/{batch}', [ImageGenerationBatchController::class, 'show'])
        ->name('contents.image-generations.batches.show');

    Route::get('/publications', [PublicationController::class, 'index'])->name('publications.index');
    Route::get('/publications/{publication}', [PublicationController::class, 'show'])->name('publications.show');
    Route::patch('/publications/{publication}/schedule', [PublicationController::class, 'reschedule'])->name('publications.reschedule');
    Route::post('/publications/{publication}/cancel', [PublicationController::class, 'cancel'])->name('publications.cancel');
    Route::post('/publications/{publication}/reconcile', [PublicationController::class, 'reconcile'])->name('publications.reconcile');

    // Sentiment spends provider credit inside the request; the search keeps its own tight budget.
    Route::delete('/job-logs', [JobLogController::class, 'destroy'])->name('job-logs.destroy');
    Route::post('/references/scrape', [ReferenceScrapeController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('references.scrape');
    Route::post('/search/references', [ReferenceSearchController::class, 'search'])
        ->middleware('throttle:20,1')
        ->name('search.references');
    Route::post('/sentiment-posts', [SentimentController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('sentiment-posts.store');
    Route::post('/sentiment-posts/manual', [SentimentController::class, 'storeManual'])
        ->middleware('throttle:15,1')
        ->name('sentiment-posts.manual');
    Route::delete('/sentiment-posts', [SentimentController::class, 'destroyAll'])
        ->name('sentiment-posts.destroy-all');
    Route::post('/sentiment-searches', [SentimentController::class, 'search'])
        ->middleware('throttle:6,1')
        ->name('sentiment-searches.store');
    Route::post('/sentiment-posts/{sentimentPost}/contents', [SentimentController::class, 'createContent'])
        ->name('sentiment-posts.contents.store');
});
