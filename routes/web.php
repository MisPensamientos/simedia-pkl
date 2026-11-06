<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Simedia\AccountsController;
use App\Http\Controllers\Simedia\AnalyticsController;
use App\Http\Controllers\Simedia\ContentController;
use App\Http\Controllers\Simedia\CreateController;
use App\Http\Controllers\Simedia\DashboardController;
use App\Http\Controllers\Simedia\ScheduleController;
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
    Route::get('/content/create', [CreateController::class, 'index'])->name('create');
    Route::get('/accounts', [AccountsController::class, 'index'])->name('accounts');
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
});
