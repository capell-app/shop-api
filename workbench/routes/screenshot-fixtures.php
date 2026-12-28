<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Core\Support\TableName;
use Capell\ScreenshotFixtures\FixtureState;
use Capell\Shop\Actions\AllowMarketCurrencyAction;
use Capell\Shop\Actions\CreateChannelAction;
use Capell\Shop\Actions\CreateMarketAction;
use Capell\Shop\Actions\CreatePriceAction;
use Capell\Shop\Actions\CreatePriceListAction;
use Capell\Shop\Actions\CreateProductAction;
use Capell\Shop\Actions\CreateProductVariantAction;
use Capell\Shop\Actions\CreateStockLocationAction;
use Capell\Shop\Actions\CreateStoreAction;
use Capell\Shop\Actions\LinkChannelMarketAction;
use Capell\Shop\Actions\LinkStoreSiteAction;
use Capell\Shop\Actions\RecordStockMovementAction;
use Capell\Shop\Actions\SetProductAvailabilityAction;
use Capell\Shop\Contracts\ShopCheckoutTermsResolver;
use Capell\Shop\Data\ChannelMarketData;
use Capell\Shop\Data\CreateStockLocationData;
use Capell\Shop\Data\MarketCurrencyData;
use Capell\Shop\Data\PriceData;
use Capell\Shop\Data\PriceListData;
use Capell\Shop\Data\ProductAvailabilityData;
use Capell\Shop\Data\ProductData;
use Capell\Shop\Data\ProductVariantData;
use Capell\Shop\Data\ShopChannelData;
use Capell\Shop\Data\ShopCheckoutAddressData;
use Capell\Shop\Data\ShopCheckoutTermsData;
use Capell\Shop\Data\ShopContextData;
use Capell\Shop\Data\ShopMarketData;
use Capell\Shop\Data\ShopMoneyData;
use Capell\Shop\Data\ShopStoreData;
use Capell\Shop\Data\StockMovementData;
use Capell\Shop\Data\StoreSiteData;
use Capell\Shop\Enums\ProductStatus;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\SanctumServiceProvider;

// Two applications in one process, as in a test run, load this file twice.
defined('SHOP_API_SCREENSHOT_STORE') || define('SHOP_API_SCREENSHOT_STORE', 'harbour-studio-app');
defined('SHOP_API_SCREENSHOT_PROFILE') || define('SHOP_API_SCREENSHOT_PROFILE', 'harbour-studio-app');

// FixtureState is the capture checkout's own class; an installed copy of the package has none, so it stays closed.
$disposable = static fn (): bool => class_exists(FixtureState::class) && FixtureState::isSelectedRecordStateApplication();

if (! $disposable()) {
    return;
}

// The host application that calls the API holds the token. In the capture workbench that host is a workbench user;
// the shared fixture user has no API tokens, so this capture keeps its own token-holding model over the same table.
if (! class_exists('ShopApiScreenshotHost', false)) {
    final class ShopApiScreenshotHost extends Authenticatable
    {
        use HasApiTokens;

        protected $table = 'users';

        protected $guarded = [];
    }
}

// Capell enforces a morph map, and a token records the class that holds it.
Relation::morphMap(['shop-api-screenshot-host' => ShopApiScreenshotHost::class]);

// The shared workbench loads no Sanctum. Shop API authenticates with it, so only this disposable capture registers it.
if (! app()->providerIsLoaded(SanctumServiceProvider::class)) {
    app()->register(SanctumServiceProvider::class);
}

$tokenFile = static fn (): string => storage_path('framework/shop-api-capture-token');

// The profile binding is host configuration. Every workbench process, including the HTTP workers the runner starts,
// rebuilds it from the seeded records and the recorded token, so the capture depends on no config file.
app()->booted(static function () use ($tokenFile): void {
    try {
        if (! Schema::hasTable('personal_access_tokens') || ! Schema::hasTable(TableName::resolve('shop_store_sites'))) {
            return;
        }

        $store = SHOP_API_SCREENSHOT_STORE;
        $siteId = DB::table(TableName::resolve('shop_store_sites'))->where('store_id', $store)->value('site_id');
        $market = DB::table(TableName::resolve('shop_markets'))->where(['store_id' => $store, 'key' => 'uk'])->value('id');
        $list = DB::table(TableName::resolve('shop_price_lists'))->where(['store_id' => $store, 'key' => 'retail'])->value('id');
        $location = DB::table(TableName::resolve('shop_stock_locations'))->where(['store_id' => $store, 'key' => 'main'])->value('id');
        $token = is_file($tokenFile()) ? PersonalAccessToken::findToken(mb_trim((string) file_get_contents($tokenFile()))) : null;
        if (! is_string($siteId) || ! is_string($market) || ! is_string($list) || ! is_string($location) || ! $token instanceof PersonalAccessToken) {
            return;
        }

        config(['capell-shop-api.profiles.' . SHOP_API_SCREENSHOT_PROFILE => [
            'token_ids' => [$token->getKey()], 'store_id' => $store, 'site_id' => $siteId, 'channel' => 'app',
            'market_id' => $market, 'currency' => 'GBP', 'price_list_id' => $list, 'stock_location_id' => $location,
        ]]);
        // The host owns tax and shipping terms. The capture shop collects from the studio and charges neither.
        app()->instance(ShopCheckoutTermsResolver::class, new class implements ShopCheckoutTermsResolver
        {
            #[Override]
            public function resolve(ShopContextData $context, ShopMoneyData $subtotal, ?ShopCheckoutAddressData $address): ShopCheckoutTermsData
            {
                return new ShopCheckoutTermsData(ShopMoneyData::zero($subtotal->currency), ShopMoneyData::zero($subtotal->currency), 'pickup', 'capture');
            }
        });
    } catch (Throwable) {
        // A workbench that has not installed Shop yet has nothing to bind.
    }
});

Artisan::command('capell:shop-api-screenshot-state', function () use ($tokenFile): void {
    $key = static function (Model $model): string {
        $id = $model->getKey();

        return is_string($id) || is_int($id) ? (string) $id : throw new RuntimeException('A seeded Shop record has no key.');
    };

    // Sanctum's token table is not part of the shared workbench schema.
    if (! Schema::hasTable('personal_access_tokens')) {
        $this->call('migrate', ['--path' => base_path('vendor/laravel/sanctum/database/migrations'), '--realpath' => true, '--force' => true]);
    }

    $store = SHOP_API_SCREENSHOT_STORE;
    // A headless host app is its own site. It must not take the workbench's default site, which a site can share with
    // only one Store and which the Storefront captures sell from.
    $site = Site::query()->where('name', 'Harbour Studio app')->first()
        ?? Site::factory()->createOne(['name' => 'Harbour Studio app', 'status' => true, 'default' => false]);
    $siteId = (string) $site->id;
    // Each step checks its own records, so a run that stopped part-way is completed rather than skipped.
    if (DB::table(TableName::resolve('shop_stores'))->where('id', $store)->doesntExist()) {
        CreateStoreAction::run(new ShopStoreData($store, 'Harbour Studio App', 'GBP'));
    }

    $linked = DB::table(TableName::resolve('shop_store_sites'))->where('store_id', $store)->value('site_id');
    throw_if(is_string($linked) && $linked !== $siteId, RuntimeException::class, 'The Shop API capture Store belongs to another site; prepare a fresh workbench.');
    if ($linked === null) {
        LinkStoreSiteAction::run(new StoreSiteData($store, $siteId));
    }

    if (DB::table(TableName::resolve('shop_markets'))->where(['store_id' => $store, 'key' => 'uk'])->doesntExist()) {
        $channel = CreateChannelAction::run(new ShopChannelData($store, 'app', 'Mobile app', $siteId));
        $market = CreateMarketAction::run(new ShopMarketData($store, 'uk', 'United Kingdom'));
        LinkChannelMarketAction::run(new ChannelMarketData($store, $key($channel), $key($market)));
        AllowMarketCurrencyAction::run(new MarketCurrencyData($store, $key($market), 'GBP'));
        $list = CreatePriceListAction::run(new PriceListData($store, 'retail', 'Retail'));
        $location = CreateStockLocationAction::run(new CreateStockLocationData($store, 'main', 'Studio stockroom'));
        $product = CreateProductAction::run(new ProductData($store, 'beeswax-candle', 'Beeswax pillar candle', ProductStatus::Active));
        SetProductAvailabilityAction::run(new ProductAvailabilityData($store, $key($product), 'app', $key($market)));
        foreach ([['beeswax-candle-small', 'Small, 20 hours', 1200], ['beeswax-candle-large', 'Large, 60 hours', 2800]] as $position => [$sku, $name, $minor]) {
            $variant = CreateProductVariantAction::run(new ProductVariantData($store, $key($product), $sku, $name, $position));
            CreatePriceAction::run(new PriceData($store, $key($list), new ShopMoneyData($minor, 'GBP'), 'app', $key($market), variantId: $key($variant)));
            RecordStockMovementAction::run(new StockMovementData($store, $location->id, $variant->id, 12000, 'opening-' . $sku));
        }
    }

    // A fresh token for every prepared state: the host app's credential, limited to checkout.
    $host = ShopApiScreenshotHost::query()->firstOrFail();
    $host->tokens()->where('name', 'Harbour Studio app')->delete();
    File::put($tokenFile(), $host->createToken('Harbour Studio app', ['shop:checkout'])->plainTextToken);

    $this->info('Shop API screenshot state prepared.');
});

// What a host developer sees: their own product card and basket, built from real Shop API responses, beside each
// request the page made. The calls go through the application's HTTP kernel with the host's token, as a client's do.
Route::middleware('web')->get('/screenshot-fixtures/shop-api/host-integration', static function () use ($tokenFile): Response {
    $token = is_file($tokenFile()) ? mb_trim((string) file_get_contents($tokenFile())) : '';
    abort_if($token === '', 404);

    $base = '/api/v1/shop/' . SHOP_API_SCREENSHOT_PROFILE;
    $calls = [];
    $call = static function (string $method, string $uri, array $body = [], array $headers = []) use ($token, &$calls): array {
        $request = Request::create($uri, $method, server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            ...collect($headers)->mapWithKeys(static fn (string $value, string $name): array => ['HTTP_' . mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        ], content: $body === [] ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $response = app(Kernel::class)->handle($request);
        $json = json_decode((string) $response->getContent(), true);
        $calls[] = ['request' => $method . ' ' . $uri, 'body' => $body, 'status' => $response->getStatusCode(), 'response' => $json];

        return is_array($json) ? $json : [];
    };

    $offer = $call('GET', $base . '/offers?sku=beeswax-candle-large');
    $cart = $call('POST', $base . '/carts', headers: ['Idempotency-Key' => 'capture-' . Str::uuid()]);
    $cartId = is_string($cart['cart'] ?? null) ? $cart['cart'] : '';
    $current = $call('GET', $base . '/carts/' . $cartId);
    $line = $call('PUT', $base . '/carts/' . $cartId . '/lines', ['sku' => 'beeswax-candle-large', 'version' => $current['version'] ?? 1, 'quantity' => 2]);
    $quote = $call('POST', $base . '/carts/' . $cartId . '/checkout', ['version' => $line['version'] ?? 1]);
    abort_unless(array_all($calls, static fn (array $made): bool => $made['status'] < 300), 500, 'A Shop API call in the capture failed.');

    $money = static fn (mixed $minor): string => is_int($minor) ? '£' . number_format($minor / 100, 2) : '';

    return response(Blade::render(<<<'BLADE'
        <!doctype html>
        <html lang="en-GB">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Harbour Studio app: checkout through the Shop API</title>
            <style>
                body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#1d2a2a;background:#f4f1ea}
                main{display:grid;grid-template-columns:minmax(0,22rem) minmax(0,1fr);gap:2rem;max-width:72rem;margin:0 auto;padding:2.5rem 1.5rem}
                h1{font-size:1.25rem;margin:0 0 1rem}h2{font-size:1rem;margin:0 0 .5rem}
                .app{background:#fff;border-radius:1.25rem;padding:1.5rem;box-shadow:0 1px 3px rgb(0 0 0/.12)}
                .price{font-size:1.5rem;font-weight:700}.muted{color:#5b6b6b;font-size:.875rem}
                dl{display:grid;grid-template-columns:1fr auto;gap:.25rem 1rem;margin:1rem 0 0}dd{margin:0;text-align:right}
                .total{font-weight:700;border-top:1px solid #d9d3c7;padding-top:.5rem}
                ol{list-style:none;margin:0;padding:0;display:grid;gap:1rem}
                li{background:#132322;color:#e6efe9;border-radius:.75rem;padding:1rem;overflow:hidden}
                code,pre{font:13px/1.45 ui-monospace,SFMono-Regular,Menlo,monospace}pre{margin:.5rem 0 0;white-space:pre-wrap;word-break:break-all}
                .status{color:#8fd6a8}
            </style>
        </head>
        <body>
        <main>
            <section class="app" aria-label="The host app">
                <h1>Harbour Studio app</h1>
                <p class="muted">The app's own screens, built from the responses on the right.</p>
                <h2>{{ $offer['product'] }}</h2>
                <p>{{ $offer['variant'] }}</p>
                <p class="price">{{ $money($offer['amount_minor'] ?? null) }}</p>
                <h2>Your basket</h2>
                <dl>
                    <dt>{{ $offer['variant'] }} × 2</dt><dd>{{ $money($quote['subtotal_minor'] ?? null) }}</dd>
                    <dt>Collection from the studio</dt><dd>{{ $money($quote['shipping_minor'] ?? null) }}</dd>
                    <dt class="total">Total</dt><dd class="total" data-shop-api-capture-total>{{ $money($quote['total_minor'] ?? null) }}</dd>
                </dl>
            </section>
            <section aria-label="Shop API calls">
                <h1>Shop API calls</h1>
                <ol>
                    @foreach ($calls as $made)
                        <li>
                            <code>{{ $made['request'] }}</code> <code class="status">{{ $made['status'] }}</code>
                            @if ($made['body'] !== [])<pre>{{ json_encode($made['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>@endif
                            <pre>{{ json_encode($made['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                        </li>
                    @endforeach
                </ol>
            </section>
        </main>
        </body>
        </html>
        BLADE, ['offer' => $offer, 'quote' => $quote, 'calls' => $calls, 'money' => $money]), 200, ['Cache-Control' => 'private, no-store']);
});
