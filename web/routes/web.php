<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\PreviewCheckoutController;
use App\Http\Controllers\PreviewShopController;
use App\Http\Middleware\PreviewOnly;
use App\Http\Middleware\RequireGoogle;
use App\Http\Middleware\RequireStaff;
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

// Connexion. Les écrans reprennent l'habillage de l'aperçu : introuvables hors développement pour le moment.
Route::middleware(PreviewOnly::class)->controller(AuthController::class)->group(function () {
    Route::get('/connexion', 'login')->name('login');
    Route::get('/equipe/connexion', 'staffLogin')->name('staff.login');
    Route::post('/session', 'store')->middleware('throttle:20,1')->name('session.store');
    Route::post('/deconnexion', 'destroy')->name('logout');
    Route::get('/compte', 'account')->middleware('auth')->name('account');
    Route::get('/equipe', 'staffHome')->middleware(['auth', RequireStaff::class])->name('staff.home');
});

// Favoris : clients connectés avec Google. Chacun n'agit que sur les siens.
Route::middleware(PreviewOnly::class)->controller(FavoriteController::class)->group(function () {
    Route::get('/favoris/connexion/{slug}', 'signIn')->name('favorites.signin');
    Route::middleware(['auth', RequireGoogle::class])->group(function () {
        Route::get('/favoris', 'index')->name('favorites');
        Route::middleware('throttle:60,1')->whereNumber('product')->group(function () {
            Route::post('/favoris/{product}', 'store')->name('favorites.store');
            Route::delete('/favoris/{product}', 'destroy')->name('favorites.destroy');
        });
    });
});
