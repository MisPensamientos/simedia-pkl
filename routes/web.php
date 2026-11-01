<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/simedia/home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

Route::middleware('auth')->prefix('simedia')->name('simedia.')->group(function (): void {
    Route::get('/home', fn () => Inertia::render('dashboard'))->name('home');
    Route::get('/content', fn () => Inertia::render('content'))->name('content');
    Route::get('/content/create', fn () => Inertia::render('create'))->name('create');
    Route::get('/content/{id}', fn (string $id) => Inertia::render('content-detail', ['id' => (int) $id]))
        ->whereNumber('id')
        ->name('content.show');
    Route::get('/accounts', fn () => Inertia::render('accounts'))->name('accounts');
    Route::get('/publication', fn () => Inertia::render('publication'))->name('publication');
    Route::get('/analytics', fn () => Inertia::render('analytics'))->name('analytics');
});
