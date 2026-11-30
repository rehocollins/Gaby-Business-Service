<?php

use App\Http\Controllers\PreviewShopController;
use App\Http\Middleware\PreviewOnly;
use Illuminate\Support\Facades\Route;

// APERÇU avec catalogue fictif, réservé au développement (404 en production).
Route::middleware(PreviewOnly::class)->controller(PreviewShopController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/categorie/{slug}', 'category')->name('category');
    Route::get('/recherche', 'search')->name('search');
    Route::get('/produit/{slug}', 'product')->name('product');
});
