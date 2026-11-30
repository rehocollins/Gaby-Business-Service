<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\PreviewCheckoutController;
use App\Http\Controllers\PreviewShopController;
use App\Http\Controllers\Staff\CategoryController;
use App\Http\Controllers\Staff\DemandController;
use App\Http\Controllers\Staff\ProductController;
use App\Http\Controllers\Staff\ProductPhotoController;
use App\Http\Controllers\Staff\ShareController;
use App\Http\Controllers\Staff\StockController;
use App\Http\Middleware\PreviewOnly;
use App\Http\Middleware\RequireAbility;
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

// Administration du catalogue et du stock. Droit vérifié ici, puis de nouveau par chaque service.
Route::middleware([PreviewOnly::class, 'auth', RequireStaff::class])->prefix('equipe')->whereNumber(['product', 'category', 'variant', 'photo'])->group(function () {
    Route::middleware(RequireAbility::class.':manage_catalog')->group(function () {
        Route::get('/demande', DemandController::class)->name('staff.demand');
        Route::controller(CategoryController::class)->group(function () {
            Route::get('/categories', 'index')->name('staff.categories');
            Route::post('/categories', 'store')->name('staff.categories.store');
            Route::get('/categories/{category}', 'edit')->name('staff.category');
            Route::put('/categories/{category}', 'update')->name('staff.category.update');
            Route::delete('/categories/{category}', 'destroy')->name('staff.category.destroy');
            Route::post('/categories/{category}/image', 'image')->name('staff.category.image');
            Route::delete('/categories/{category}/image', 'removeImage')->name('staff.category.image.destroy');
        });
        Route::controller(ProductController::class)->group(function () {
            Route::get('/produits', 'index')->name('staff.products');
            Route::get('/produits/nouveau', 'create')->name('staff.products.create');
            Route::post('/produits', 'store')->name('staff.products.store');
            Route::get('/produits/{product}', 'edit')->name('staff.product');
            Route::put('/produits/{product}', 'update')->name('staff.product.update');
            Route::put('/produits/{product}/variantes', 'variants')->name('staff.product.variants');
            Route::put('/produits/{product}/caracteristiques', 'attributes')->name('staff.product.attributes');
            Route::put('/produits/{product}/publication', 'publish')->name('staff.product.publish');
        });
        Route::controller(ShareController::class)->group(function () {
            Route::get('/produits/{product}/partager', 'show')->name('staff.product.share');
            Route::get('/produits/{product}/photos/{photo}/jpeg', 'photo')->name('staff.product.share.photo');
        });
        Route::controller(ProductPhotoController::class)->group(function () {
            Route::post('/produits/{product}/photos', 'store')->name('staff.product.photos');
            Route::put('/produits/{product}/photos/{photo}/principale', 'main')->name('staff.product.photo.main');
            Route::delete('/produits/{product}/photos/{photo}', 'destroy')->name('staff.product.photo.destroy');
        });
    });
    Route::controller(StockController::class)->group(function () {
        Route::middleware(RequireAbility::class.':view_stock')->group(function () {
            Route::get('/stock', 'index')->name('staff.stock');
            Route::get('/stock/{variant}', 'show')->name('staff.variant');
        });
        Route::post('/stock/{variant}', 'adjust')->middleware(RequireAbility::class.':adjust_stock')->name('staff.stock.adjust');
    });
});
