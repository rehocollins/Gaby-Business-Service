<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PreviewShopController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Staff\AuditController;
use App\Http\Controllers\Staff\BannerController;
use App\Http\Controllers\Staff\CategoryController;
use App\Http\Controllers\Staff\CourierCashController;
use App\Http\Controllers\Staff\DeliveryController;
use App\Http\Controllers\Staff\DemandController;
use App\Http\Controllers\Staff\DiscountController;
use App\Http\Controllers\Staff\ImportController;
use App\Http\Controllers\Staff\LotController;
use App\Http\Controllers\Staff\OrderController;
use App\Http\Controllers\Staff\PageController as StaffPageController;
use App\Http\Controllers\Staff\ProductController;
use App\Http\Controllers\Staff\ProductPhotoController;
use App\Http\Controllers\Staff\ReturnController;
use App\Http\Controllers\Staff\ReviewModerationController;
use App\Http\Controllers\Staff\SettingsController;
use App\Http\Controllers\Staff\ShareController;
use App\Http\Controllers\Staff\StockController;
use App\Http\Middleware\PreviewOnly;
use App\Http\Middleware\RequireAbility;
use App\Http\Middleware\RequireGoogle;
use App\Http\Middleware\RequireStaff;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

// APERÇU avec catalogue fictif, réservé au développement (404 en production).
Route::middleware(PreviewOnly::class)->controller(PreviewShopController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/categorie/{slug}', 'category')->name('category');
    Route::get('/recherche', 'search')->name('search');
    Route::get('/produit/{slug}', 'product')->name('product');
    Route::get('/comparer', 'compare')->name('compare');
    Route::get('/produit/{slug}/video', 'video')->name('product.video');
});

// Choix de la langue : gardé dans un cookie, puis retour à la page d'où l'on vient (jamais vers un autre site).
Route::get('/langue/{locale}', function (string $locale) {
    $previous = url()->previous('/');
    $sameSite = parse_url($previous, PHP_URL_HOST) === request()->getHost();

    return redirect($sameSite ? $previous : '/')->withCookie(cookie(SetLocale::COOKIE, $locale, 60 * 24 * 365));
})->whereIn('locale', array_keys(SetLocale::LOCALES))->name('locale');

// Guide d'achat (vidéo et PDF) : mêmes règles de visibilité que la boutique.
Route::middleware(PreviewOnly::class)->controller(GuideController::class)->group(function () {
    Route::get('/comment-acheter', 'show')->name('guide');
    Route::get('/comment-acheter/video', 'video')->name('guide.video');
});

Route::get('/pages/{slug}', [PageController::class, 'show'])->middleware(PreviewOnly::class)->name('page');

// Panier et commande. Les envois sont protégés contre le CSRF et limités en débit.
// La connexion est facultative : chacun ne relit que ses commandes (compte, ou navigateur du visiteur).
Route::middleware(PreviewOnly::class)->controller(CheckoutController::class)->group(function () {
    Route::get('/panier', 'cart')->name('cart');
    Route::get('/commande', 'checkout')->name('checkout');
    Route::get('/commande/connexion', 'signIn')->name('checkout.signin');
    Route::post('/panier/devis', 'quote')->middleware('throttle:120,1,devis')->name('cart.quote');
    Route::post('/commande', 'store')->middleware('throttle:20,1,commande')->name('checkout.store');
    Route::get('/commande/{number}/confirmation', 'confirmation')->where('number', 'GBS-[0-9]{6,}')->name('order.confirmation');
});

// Compte du client : panier retrouvé, coordonnées, accords, suppression.
Route::middleware([PreviewOnly::class, 'auth', RequireGoogle::class])->prefix('compte')->controller(CustomerAccountController::class)->group(function () {
    Route::get('/panier', 'cart')->middleware('throttle:120,1,panier-compte')->name('account.cart');
    Route::post('/panier', 'saveCart')->middleware('throttle:120,1,panier-compte')->name('account.cart.save');
    Route::put('/coordonnees', 'profile')->middleware('throttle:20,1,compte')->name('account.profile');
    Route::delete('/coordonnees', 'deleteProfile')->middleware('throttle:20,1,compte')->name('account.profile.delete');
    Route::put('/accords', 'consents')->middleware('throttle:20,1,compte')->name('account.consents');
    Route::delete('/', 'destroy')->middleware('throttle:5,1,suppression')->name('account.destroy');
});

// Avis : clients connectés avec Google, pour un produit reçu.
Route::middleware([PreviewOnly::class, 'auth', RequireGoogle::class, 'throttle:20,1,avis'])->post('/avis/{product}', [ReviewController::class, 'store'])->whereNumber('product')->name('review.store');

// Détail d'une commande et reçus : chaque page revérifie que la personne y a droit.
Route::middleware(PreviewOnly::class)->controller(DocumentController::class)->group(function () {
    Route::get('/compte/commandes/{number}', 'order')->where('number', 'GBS-[0-9]{6,}')->name('account.order');
    Route::get('/recu/{payment}', 'receipt')->whereNumber('payment')->name('receipt');
});

// Connexion. Les écrans reprennent l'habillage de l'aperçu : introuvables hors développement pour le moment.
Route::middleware(PreviewOnly::class)->controller(AuthController::class)->group(function () {
    Route::get('/connexion', 'login')->name('login');
    Route::get('/equipe/connexion', 'staffLogin')->name('staff.login');
    Route::get('/equipe/invitation/{token}', 'invitation')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,invitation')->name('staff.invitation');
    Route::post('/session', 'store')->middleware('throttle:20,1,session')->name('session.store');
    Route::post('/deconnexion', 'destroy')->name('logout');
    Route::get('/compte', 'account')->middleware('auth')->name('account');
    Route::get('/equipe', 'staffHome')->middleware(['auth', RequireStaff::class])->name('staff.home');
});

// Favoris : clients connectés avec Google. Chacun n'agit que sur les siens.
Route::middleware(PreviewOnly::class)->controller(FavoriteController::class)->group(function () {
    Route::get('/favoris/connexion/{slug}', 'signIn')->name('favorites.signin');
    Route::middleware(['auth', RequireGoogle::class])->group(function () {
        Route::get('/favoris', 'index')->name('favorites');
        Route::middleware('throttle:60,1,favoris')->whereNumber('product')->group(function () {
            Route::post('/favoris/{product}', 'store')->name('favorites.store');
            Route::delete('/favoris/{product}', 'destroy')->name('favorites.destroy');
        });
    });
});

// Administration du catalogue et du stock. Droit vérifié ici, puis de nouveau par chaque service.
Route::middleware([PreviewOnly::class, 'auth', RequireStaff::class])->prefix('equipe')->whereNumber(['product', 'category', 'variant', 'photo', 'order', 'zone', 'pickup', 'invitation', 'member', 'collection', 'return', 'import', 'discount', 'review', 'banner', 'lot'])->group(function () {
    // Commandes : tout le personnel y entre. Un livreur ne voit que les siennes ; chaque action revérifie le rôle.
    Route::controller(OrderController::class)->group(function () {
        Route::get('/commandes', 'index')->name('staff.orders');
        Route::get('/commandes/telecharger', 'export')->middleware([RequireAbility::class.':export_orders', 'throttle:10,1,export'])->name('staff.orders.export');
        Route::get('/commandes/nouvelles', 'news')->middleware('throttle:120,1,nouvelles')->name('staff.orders.news');
        Route::get('/commandes/{order}', 'show')->name('staff.order');
        Route::get('/commandes/{order}/modifier', 'edit')->name('staff.order.edit');
        Route::post('/commandes/{order}/modifier', 'update')->name('staff.order.update');
        Route::post('/commandes/{order}/prevenu', 'informed')->name('staff.order.informed');
        Route::post('/commandes/{order}/tentative', 'failedDelivery')->name('staff.order.attempt');
        Route::post('/commandes/{order}/statut', 'status')->name('staff.order.status');
        Route::post('/commandes/{order}/annuler', 'cancel')->name('staff.order.cancel');
        Route::post('/commandes/{order}/livreur', 'courier')->name('staff.order.courier');
        Route::post('/commandes/{order}/paiement', 'payment')->name('staff.order.payment');
    });
    // Retours et reports : le droit est vérifié par chaque service.
    Route::controller(ReturnController::class)->group(function () {
        Route::get('/retours', 'index')->name('staff.returns');
        Route::post('/commandes/{order}/retours', 'open')->name('staff.return.open');
        Route::post('/retours/{return}/decision', 'decide')->name('staff.return.decide');
        Route::post('/retours/{return}/reception', 'receive')->name('staff.return.receive');
        Route::post('/commandes/{order}/report', 'transfer')->name('staff.order.transfer');
    });
    Route::middleware(RequireAbility::class.':manage_catalog')->controller(DiscountController::class)->group(function () {
        Route::get('/codes', 'index')->name('staff.discounts');
        Route::post('/codes', 'store')->middleware('throttle:20,1,codes')->name('staff.discounts.store');
        Route::put('/codes/{discount}', 'toggle')->name('staff.discount.toggle');
    });
    Route::middleware(RequireAbility::class.':manage_catalog')->controller(ReviewModerationController::class)->group(function () {
        Route::get('/avis', 'index')->name('staff.reviews');
        Route::post('/avis/{review}', 'moderate')->name('staff.review.moderate');
    });
    Route::middleware(RequireAbility::class.':manage_pages')->controller(BannerController::class)->group(function () {
        Route::get('/bannieres', 'index')->name('staff.banners');
        Route::post('/bannieres', 'store')->middleware('throttle:20,1,bannieres')->name('staff.banners.store');
        Route::put('/bannieres/{banner}', 'update')->name('staff.banner.update');
        Route::delete('/bannieres/{banner}', 'destroy')->name('staff.banner.destroy');
    });
    Route::controller(LotController::class)->group(function () {
        Route::get('/produits/{product}/lots', 'show')->middleware(RequireAbility::class.':view_stock')->name('staff.lots');
        Route::middleware(RequireAbility::class.':adjust_stock')->group(function () {
            Route::get('/lots/{lot}', 'recall')->name('staff.lot.recall');
            Route::post('/produits/{product}/lots', 'enable')->name('staff.lots.enable');
            Route::put('/produits/{product}/lots', 'settings')->name('staff.lots.settings');
            Route::post('/variantes/{variant}/lots', 'receive')->name('staff.lots.receive');
            Route::put('/lots/{lot}', 'update')->name('staff.lot.update');
        });
    });
    Route::get('/journal', [AuditController::class, 'index'])->middleware(RequireAbility::class.':view_audit')->name('staff.audit');
    Route::middleware(RequireAbility::class.':manage_catalog')->controller(ImportController::class)->group(function () {
        Route::get('/produits/importer', 'show')->name('staff.import');
        Route::get('/produits/importer/modele', 'template')->name('staff.import.template');
        Route::post('/produits/importer', 'send')->middleware('throttle:10,1,import')->name('staff.import.send');
        Route::get('/produits/importer/{import}', 'preview')->name('staff.import.preview');
        Route::post('/produits/importer/{import}', 'confirm')->name('staff.import.confirm');
        Route::get('/produits/importer/{import}/erreurs', 'errorsFile')->name('staff.import.errors');
    });
    Route::middleware(RequireAbility::class.':validate_cash')->controller(CourierCashController::class)->group(function () {
        Route::get('/argent-livreurs', 'index')->name('staff.cash');
        Route::post('/argent-livreurs/{collection}', 'validateOne')->name('staff.cash.validate');
    });
    Route::middleware(RequireAbility::class.':manage_settings')->controller(SettingsController::class)->group(function () {
        Route::get('/reglages', 'show')->name('staff.settings');
        Route::put('/reglages/whatsapp', 'whatsapp')->middleware('throttle:10,1,reglages')->name('staff.settings.whatsapp');
        Route::post('/reglages/equipe', 'invite')->middleware('throttle:10,1,reglages')->name('staff.settings.invite');
        Route::delete('/reglages/equipe/invitations/{invitation}', 'cancelInvitation')->middleware('throttle:10,1,reglages')->name('staff.settings.invitation.cancel');
        Route::put('/reglages/equipe/{member}', 'member')->middleware('throttle:10,1,reglages')->name('staff.settings.member');
        Route::put('/reglages/equipe/{member}/compte', 'account')->middleware('throttle:10,1,reglages')->name('staff.settings.account');
        Route::put('/reglages/annonce', 'announcement')->middleware('throttle:10,1,reglages')->name('staff.settings.announcement');
        Route::put('/reglages/paiement', 'payment')->middleware('throttle:10,1,reglages')->name('staff.settings.payment');
        Route::put('/reglages/email', 'email')->middleware('throttle:10,1,reglages')->name('staff.settings.email');
        Route::post('/reglages/email/essai', 'testEmail')->middleware('throttle:3,1,essai-email')->name('staff.settings.email.test');
    });
    Route::middleware(RequireAbility::class.':manage_delivery')->controller(DeliveryController::class)->group(function () {
        Route::get('/livraison', 'index')->name('staff.delivery');
        Route::post('/livraison/zones', 'zone')->name('staff.delivery.zone.store');
        Route::put('/livraison/zones/{zone}', 'zone')->name('staff.delivery.zone.update');
        Route::post('/livraison/retraits', 'pickup')->name('staff.delivery.pickup.store');
        Route::put('/livraison/retraits/{pickup}', 'pickup')->name('staff.delivery.pickup.update');
    });
    Route::middleware(RequireAbility::class.':manage_pages')->controller(StaffPageController::class)->group(function () {
        Route::get('/pages', 'index')->name('staff.pages');
        Route::get('/pages/{slug}', 'edit')->name('staff.page');
        Route::get('/pages/{slug}/apercu', 'preview')->name('staff.page.preview');
        Route::put('/pages/{slug}', 'save')->middleware('throttle:30,1,pages')->name('staff.page.save');
        Route::delete('/pages/{slug}', 'unpublish')->name('staff.page.unpublish');
    });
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
            Route::post('/produits/{product}/copie', 'duplicate')->name('staff.product.duplicate');
            Route::delete('/produits/{product}', 'destroy')->name('staff.product.destroy');
        });
        Route::controller(ShareController::class)->group(function () {
            Route::get('/produits/{product}/partager', 'show')->name('staff.product.share');
            Route::get('/produits/{product}/photos/{photo}/jpeg', 'photo')->name('staff.product.share.photo');
        });
        Route::controller(ProductPhotoController::class)->group(function () {
            Route::post('/produits/{product}/photos', 'store')->name('staff.product.photos');
            Route::post('/produits/{product}/video', 'video')->middleware('throttle:10,1,video')->name('staff.product.video');
            Route::delete('/produits/{product}/video', 'destroyVideo')->name('staff.product.video.destroy');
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
