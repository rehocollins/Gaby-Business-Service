<?php

use App\Http\Controllers\PreviewCheckoutController;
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

// Panier et livraison : aperçu aussi. Les envois sont protégés contre le CSRF et limités en débit.
Route::middleware(PreviewOnly::class)->controller(PreviewCheckoutController::class)->group(function () {
    Route::get('/panier', 'cart')->name('cart');
    Route::get('/commande', 'checkout')->name('checkout');
    Route::middleware('throttle:120,1')->group(function () {
        Route::post('/panier/devis', 'quote')->name('cart.quote');
        Route::post('/commande/apercu', 'validateOrder')->name('checkout.preview');
    });
});
