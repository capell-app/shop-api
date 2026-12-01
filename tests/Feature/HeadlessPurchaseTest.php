<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Shop\Actions\AllowMarketCurrencyAction;
use Capell\Shop\Actions\CompleteShopPickupAction;
use Capell\Shop\Actions\CreateChannelAction;
use Capell\Shop\Actions\CreateMarketAction;
use Capell\Shop\Actions\CreatePriceAction;
use Capell\Shop\Actions\CreatePriceListAction;
use Capell\Shop\Actions\CreateProductAction;
use Capell\Shop\Actions\CreateProductVariantAction;
use Capell\Shop\Actions\CreateShopPaymentIntentAction;
use Capell\Shop\Actions\CreateStockLocationAction;
use Capell\Shop\Actions\CreateStoreAction;
use Capell\Shop\Actions\LinkChannelMarketAction;
use Capell\Shop\Actions\LinkStoreSiteAction;
use Capell\Shop\Actions\RecordShopReturnAction;
use Capell\Shop\Actions\RecordStockMovementAction;
use Capell\Shop\Actions\RecordVerifiedShopPaymentAction;
use Capell\Shop\Actions\SetProductAvailabilityAction;
use Capell\Shop\Contracts\ShopOrderReferenceGenerator;
use Capell\Shop\Data\ChannelMarketData;
use Capell\Shop\Data\CreateShopPaymentIntentData;
use Capell\Shop\Data\CreateStockLocationData;
use Capell\Shop\Data\MarketCurrencyData;
use Capell\Shop\Data\PriceData;
use Capell\Shop\Data\PriceListData;
use Capell\Shop\Data\ProductAvailabilityData;
use Capell\Shop\Data\ProductData;
use Capell\Shop\Data\ProductVariantData;
use Capell\Shop\Data\RecordShopReturnData;
use Capell\Shop\Data\ShopCapabilityRegistrationData;
use Capell\Shop\Data\ShopCapabilityScopeData;
use Capell\Shop\Data\ShopChannelData;
use Capell\Shop\Data\ShopMarketData;
use Capell\Shop\Data\ShopMoneyData;
use Capell\Shop\Data\ShopStoreData;
use Capell\Shop\Data\StockMovementData;
use Capell\Shop\Data\StoreSiteData;
use Capell\Shop\Data\VerifiedShopPaymentEventData;
use Capell\Shop\Enums\ProductStatus;
use Capell\Shop\Enums\ShopCapabilityType;
use Capell\Shop\Enums\ShopOperation;
use Capell\Shop\Enums\ShopPaymentTransactionKind;
use Capell\Shop\Enums\ShopReturnDisposition;
use Capell\Shop\Models\ShopCart;
use Capell\Shop\Models\ShopOrder;
use Capell\Shop\Models\ShopPaymentAttempt;
use Capell\Shop\Models\ShopPaymentTransaction;
use Capell\Shop\Models\StockItem;
use Capell\Shop\Support\ShopCapabilityRegistry;
use Capell\ShopApi\Models\ShopApiCart;
use Capell\ShopApi\Tests\Fixtures\HeadlessHostedPayment;
use Capell\ShopApi\Tests\Fixtures\HeadlessShopUser;
use Capell\ShopApi\Tests\ShopApiTestCase;
use Illuminate\Support\Facades\Auth;

uses(ShopApiTestCase::class);

it('completes one headless sale and refund with Admin and Storefront absent', function (): void {
    // The host site numbers its own orders, so the order routes must accept its reference format, not only Shop's hex default.
    app()->instance(ShopOrderReferenceGenerator::class, new readonly class implements ShopOrderReferenceGenerator
    {
        #[Override]
        public function generate(ShopOrder $order, int $attempt): string
        {
            return 'API-order_1';
        }
    });
    expect(CapellCore::isPackageInstalled('capell-app/admin'))->toBeFalse()
        ->and(CapellCore::isPackageInstalled('capell-app/shop-storefront'))->toBeFalse()
        ->and(CapellCore::isPackageInstalled('capell-app/api'))->toBeFalse()
        ->and(CapellCore::isPackageInstalled('capell-app/layout-builder'))->toBeFalse()
        ->and(CapellCore::isPackageInstalled('capell-app/shop-api'))->toBeTrue();
    $store = 'headless-store';
    CreateStoreAction::run(new ShopStoreData($store, 'Headless Store', 'GBP'));
    LinkStoreSiteAction::run(new StoreSiteData($store, 'linked-site'));
    $channel = CreateChannelAction::run(new ShopChannelData($store, 'headless', 'Headless'));
    $market = CreateMarketAction::run(new ShopMarketData($store, 'gb', 'GB'));
    LinkChannelMarketAction::run(new ChannelMarketData($store, $channel->id, $market->id));
    AllowMarketCurrencyAction::run(new MarketCurrencyData($store, $market->id, 'GBP'));
    $list = CreatePriceListAction::run(new PriceListData($store, 'retail', 'Retail'));
    $product = CreateProductAction::run(new ProductData($store, 'widget', 'Widget', ProductStatus::Active));
    $variant = CreateProductVariantAction::run(new ProductVariantData($store, $product->id, 'api-small', 'Small'));
    SetProductAvailabilityAction::run(new ProductAvailabilityData($store, $product->id, 'headless', $market->id));
    $price = CreatePriceAction::run(new PriceData($store, $list->id, new ShopMoneyData(1000, 'GBP'), 'headless', $market->id, variantId: $variant->id));
    $stock = CreateStockLocationAction::run(new CreateStockLocationData($store, 'warehouse', 'Warehouse'));
    RecordStockMovementAction::run(new StockMovementData($store, $stock->id, $variant->id, 4000, 'opening'));

    $merchant = HeadlessShopUser::query()->create(['name' => 'fixture']);
    $buyer = $merchant->createToken('first buyer', ['shop:checkout']);
    $other = $merchant->createToken('other buyer', ['shop:checkout']);
    $wildcard = $merchant->createToken('unbound abilities', ['*']);
    config([
        'capell-shop-api.profiles.disposable' => [
            'token_ids' => [$buyer->accessToken->getKey(), $other->accessToken->getKey(), $wildcard->accessToken->getKey()],
            'store_id' => $store, 'site_id' => 'linked-site', 'channel' => 'headless', 'market_id' => $market->id,
            'currency' => 'GBP', 'price_list_id' => $list->id, 'stock_location_id' => $stock->id,
        ],
        'shop.checkout_terms' => [
            $store => ['headless' => [$market->id => ['GBP' => ['shipping' => 'pickup', 'tax_basis_points' => 0, 'shipping_taxable' => false]]]],
        ],
    ]);
    resolve(ShopCapabilityRegistry::class)->register(new ShopCapabilityRegistrationData(
        'fixture.hosted',
        'fixture/payment',
        ShopCapabilityType::PaymentMethod,
        '^1.0',
        HeadlessHostedPayment::class,
        new ShopCapabilityScopeData(storeIds: [$store], operations: [ShopOperation::Checkout]),
    ));

    $base = '/api/v1/shop/disposable';
    $anonymous = $this->get($base . '/offers?sku=api-small')->assertUnauthorized();
    expect($anonymous->headers->get('Cache-Control'))->toContain('no-store');
    $this->withToken($wildcard->plainTextToken)->getJson($base . '/offers?sku=api-small')->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($buyer->plainTextToken)->getJson('/api/v1/shop/unpermitted/offers?sku=api-small')->assertForbidden();
    $offer = $this->getJson($base . '/offers?sku=api-small')->assertOk()->assertExactJson([
        'sku' => 'api-small', 'product' => 'Widget', 'variant' => 'Small', 'amount_minor' => 1000, 'currency' => 'GBP',
    ]);
    expect($offer->headers->get('Cache-Control'))->toContain('no-store');
    $this->getJson($base . '/offers')->assertUnprocessable();
    $this->getJson($base . '/offers?sku=API-SMALL')->assertNotFound();

    $this->postJson($base . '/carts')->assertUnprocessable();
    $created = $this->postJson($base . '/carts', ['store_id' => 'not-authority'], ['Idempotency-Key' => 'create-1'])->assertCreated();
    $opaque = $created->json('cart');
    assert(is_string($opaque));
    $this->postJson($base . '/carts', [], ['Idempotency-Key' => 'create-1'])->assertCreated()->assertExactJson(['cart' => $opaque]);
    $apiCart = ShopApiCart::query()->sole();
    expect(ShopCart::query()->sole()->store_id)->toBe($store)
        ->and($apiCart->getRawOriginal('shop_cart_token'))->not->toBe($apiCart->shop_cart_token);
    $cartUrl = $base . '/carts/' . $opaque;
    $this->getJson($cartUrl)->assertOk()->assertJsonPath('version', 1)->assertDontSee($apiCart->shop_cart_token);

    Auth::forgetGuards();
    $this->withToken($other->plainTextToken)->getJson($cartUrl)->assertNotFound();
    $this->putJson($cartUrl . '/lines', ['sku' => 'api-small', 'quantity' => 2, 'version' => 1])->assertNotFound();
    Auth::forgetGuards();
    $this->withToken($buyer->plainTextToken)->putJson($cartUrl . '/lines', ['sku' => 'api-small', 'quantity' => 2, 'version' => 1])
        ->assertOk()->assertJsonPath('version', 2);
    $this->putJson($cartUrl . '/lines', ['sku' => 'api-small', 'quantity' => 1, 'version' => 1])->assertConflict();
    $this->putJson($cartUrl . '/lines', ['sku' => 'api-small', 'quantity' => -1, 'version' => 2])->assertUnprocessable();
    $this->putJson($cartUrl . '/lines', ['sku' => 'not-a-variant', 'quantity' => 1, 'version' => 2])->assertNotFound();
    $this->postJson($cartUrl . '/checkout', ['version' => 2, 'address' => ['country' => 'GB']])->assertUnprocessable();
    $this->postJson($cartUrl . '/orders', [], ['Idempotency-Key' => 'invalid-order'])->assertUnprocessable();
    $initial = $this->postJson($cartUrl . '/checkout', ['version' => 2])->assertCreated()->assertJsonPath('total_minor', 2000)->assertJsonPath('discount_minor', 0);
    $price->update(['amount_minor' => 1500]);
    $this->getJson($base . '/offers?sku=api-small')->assertOk()->assertJsonPath('amount_minor', 1500);
    $this->postJson($cartUrl . '/orders', ['checkout' => $initial->json('checkout')], ['Idempotency-Key' => 'place-1'])->assertConflict();
    expect(ShopOrder::query()->exists())->toBeFalse();

    config(['shop.automatic_promotions' => [
        $store => ['headless' => [$market->id => ['GBP' => [
            'rule' => 'private-headless-promo', 'kind' => 'fixed-minor', 'value' => 200,
        ]]]],
    ]]);
    $fresh = $this->postJson($cartUrl . '/checkout', ['version' => 2])->assertCreated()
        ->assertJsonPath('subtotal_minor', 3000)->assertJsonPath('discount_minor', 200)->assertJsonPath('total_minor', 2800)
        ->assertDontSee('private-headless-promo');
    $placed = $this->postJson($cartUrl . '/orders', ['checkout' => $fresh->json('checkout')], ['Idempotency-Key' => 'place-1'])
        ->assertCreated()->assertJsonPath('total_minor', 2800)->assertJsonPath('discount_minor', 200)
        ->assertJsonPath('payment_methods.0.key', 'fixture.hosted');
    $reference = $placed->json('reference');
    assert(is_string($reference));
    expect($reference)->toBe('API-order_1');
    $this->postJson($cartUrl . '/orders', ['checkout' => $fresh->json('checkout')], ['Idempotency-Key' => 'place-1'])
        ->assertCreated()->assertJsonPath('reference', $reference);
    config(['shop.automatic_promotions' => []]);
    $order = ShopOrder::query()->sole();
    $orderUrl = $cartUrl . '/orders/' . $reference;
    $this->getJson($orderUrl)->assertOk()->assertJsonPath('discount_minor', 200)->assertJsonPath('total_minor', 2800)
        ->assertDontSee('private-headless-promo')->assertDontSee($order->id)->assertDontSee($apiCart->shop_cart_token);
    Auth::forgetGuards();
    $this->withToken($other->plainTextToken)->getJson($orderUrl)->assertNotFound();
    $this->postJson($orderUrl . '/payment', ['method' => 'fixture.hosted'])->assertNotFound();
    Auth::forgetGuards();
    $this->withToken($buyer->plainTextToken)->postJson($orderUrl . '/payment')->assertUnprocessable();
    $this->postJson($orderUrl . '/payment', ['method' => 'other.unavailable'])->assertConflict();
    expect(ShopPaymentAttempt::query()->exists())->toBeFalse();

    $started = $this->postJson($orderUrl . '/payment', ['method' => 'fixture.hosted'])->assertOk();
    $attempt = ShopPaymentAttempt::query()->sole();
    $expectedProviderHandoff = ['action_url' => 'https://payments.example.test/checkout/' . hash('sha256', $attempt->id)];
    $started->assertExactJson($expectedProviderHandoff);
    $this->postJson($orderUrl . '/payment', ['method' => 'fixture.hosted'])->assertOk()->assertExactJson($expectedProviderHandoff);
    expect(ShopPaymentTransaction::query()->exists())->toBeFalse()
        ->and(StockItem::query()->sole()->reserved_minor)->toBe(2000);

    $intent = CreateShopPaymentIntentAction::run(new CreateShopPaymentIntentData($store, $order->id, 'fixture-hosted', 'fixture-account', $attempt->id));
    RecordVerifiedShopPaymentAction::run(new VerifiedShopPaymentEventData(
        $store,
        $intent->id,
        'fixture-hosted',
        'fixture-account',
        'capture-event',
        'capture',
        ShopPaymentTransactionKind::Capture,
        new ShopMoneyData(2800, 'GBP'),
        paymentAttemptId: $attempt->id,
    ));
    $this->getJson($orderUrl)->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('payment_methods', []);
    $this->postJson($orderUrl . '/payment', ['method' => 'fixture.hosted'])->assertConflict();

    CompleteShopPickupAction::run($store, $order->id, 'pickup');
    RecordShopReturnAction::run(new RecordShopReturnData($store, $order->id, $order->lines()->sole()->id, 1, ShopReturnDisposition::Restock, 'return-1'));
    RecordVerifiedShopPaymentAction::run(new VerifiedShopPaymentEventData(
        $store,
        $intent->id,
        'fixture-hosted',
        'fixture-account',
        'refund-event',
        'refund',
        ShopPaymentTransactionKind::Refund,
        new ShopMoneyData(1500, 'GBP'),
        'capture',
        $attempt->id,
    ));
    expect(ShopPaymentTransaction::query()->count())->toBe(2)
        ->and(StockItem::query()->sole()->reserved_minor)->toBe(0)
        ->and(StockItem::query()->sole()->on_hand_minor)->toBe(3000);

    for ($requests = 0; $requests < 60; $requests++) {
        $this->getJson($base . '/offers?sku=api-small');
    }

    $this->getJson($base . '/offers?sku=api-small')->assertTooManyRequests();
    Auth::forgetGuards();
    $this->withToken($other->plainTextToken)->getJson($base . '/offers?sku=api-small')->assertOk();

    RecordStockMovementAction::run(new StockMovementData($store, $stock->id, $variant->id, -3000, 'stockout'));
    $this->getJson($base . '/offers?sku=api-small')->assertNotFound()->assertExactJson(['error' => 'offer_unavailable']);
});
