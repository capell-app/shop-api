<?php

declare(strict_types=1);

use Capell\Shop\Support\ShopOrderReferenceFormat;
use Capell\ShopApi\Http\LimitShopApiCallers;
use Capell\ShopApi\Http\PrivateShopApiResponse;
use Capell\ShopApi\Http\PurchaseController;
use Capell\ShopApi\Http\UseShopApiProfile;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/shop/{profile}')->name('shop-api.v1.')
    ->where(['profile' => '[a-z][a-z0-9-]{0,63}', 'cart' => '[a-f0-9]{32}', 'reference' => ShopOrderReferenceFormat::PATTERN])
    ->middleware([
        PrivateShopApiResponse::class,
        // Before "api": sign-in takes the place of the first of Laravel's own middleware on the route.
        LimitShopApiCallers::class,
        'api',
        Authenticate::class . ':sanctum',
        UseShopApiProfile::class,
        ThrottleRequests::class . ':shop-api-owner',
    ])
    ->group(static function (): void {
        Route::get('offers', [PurchaseController::class, 'offer'])->name('offers.show');
        Route::post('carts', [PurchaseController::class, 'createCart'])->name('carts.create');
        Route::get('carts/{cart}', [PurchaseController::class, 'cart'])->name('carts.show');
        Route::put('carts/{cart}/lines', [PurchaseController::class, 'setLine'])->name('carts.lines.set');
        Route::post('carts/{cart}/checkout', [PurchaseController::class, 'quote'])->name('checkout.quote');
        Route::post('carts/{cart}/orders', [PurchaseController::class, 'place'])->name('orders.place');
        Route::get('carts/{cart}/orders/{reference}', [PurchaseController::class, 'order'])->name('orders.show');
        Route::post('carts/{cart}/orders/{reference}/payment', [PurchaseController::class, 'pay'])->name('payments.start');
    });
