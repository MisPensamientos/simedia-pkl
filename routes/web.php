<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Simedia\AccountsController;
use App\Http\Controllers\Simedia\AnalyticsController;
use App\Http\Controllers\Simedia\BatchController;
use App\Http\Controllers\Simedia\ContentController;
use App\Http\Controllers\Simedia\DashboardController;
use App\Http\Controllers\Simedia\LogController;
use App\Http\Controllers\Simedia\ScheduleController;
use App\Http\Controllers\Simedia\SearchController;
use App\Http\Controllers\Simedia\SentimentController;
use App\Http\Controllers\Simedia\TemplateController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/simedia/home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

Route::middleware('auth')->prefix('simedia')->name('simedia.')->group(function (): void {
    Route::get('/home', [DashboardController::class, 'index'])->name('home');
    Route::get('/content', [ContentController::class, 'index'])->name('content');
    Route::get('/accounts', [AccountsController::class, 'index'])->name('accounts');
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/batch', [BatchController::class, 'index'])->name('batch');
    Route::get('/search', [SearchController::class, 'index'])->name('search');
    Route::get('/sentiment', [SentimentController::class, 'index'])->name('sentiment');
    Route::get('/logs', [LogController::class, 'index'])->name('logs');
    Route::get('/templates', [TemplateController::class, 'index'])->name('templates');
});
