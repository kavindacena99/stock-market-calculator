<?php

use App\Http\Controllers\PortfolioController as Portfolio;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('portfolio', ['page' => 'login']))->name('login');
Route::post('/login', [Portfolio::class, 'login'])->middleware('throttle:6,1');
Route::middleware('auth')->controller(Portfolio::class)->group(function () {
    Route::post('/logout', 'logout');
    Route::post('/securities', 'security')->name('security');
    Route::post('/securities/{id}/{action}', 'manage')->whereIn('action', ['archive', 'restore', 'delete']);
    Route::post('/prices', 'quote')->name('quote');
    Route::post('/settings', 'preferences')->name('preferences');
    Route::post('/trades/{trade?}', 'save')->name('save');
    Route::post('/void/{trade}', 'void');
    Route::get('/trades/{trade}/{edit?}', 'detail')->whereNumber('trade')->whereIn('edit', ['edit']);
    Route::get('/{page?}', 'index')->whereIn('page', ['dashboard', 'securities', 'trades', 'new', 'holdings', 'closed', 'prices', 'settings'])->name('home');
});
