<?php

declare(strict_types=1);

use Acme\ShopGuide\AcmeCheckoutToken;
use Capell\ShopApi\Tests\Fixtures\HeadlessShopUser;
use Capell\ShopApi\Tests\ShopApiTestCase;
use Illuminate\Support\Facades\Auth;

uses(ShopApiTestCase::class);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Acme\\ShopGuide\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/../Fixtures/GuideExamples/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

/**
 * @param  list<int|string>  $tokenIds
 * @return array<string, mixed>
 */
function shopApiGuideProfile(array $tokenIds): array
{
    $config = require __DIR__ . '/../Fixtures/GuideExamples/capell-shop-api.php';
    assert(is_array($config) && is_array($config['profiles'] ?? null) && is_array($config['profiles']['acme-web'] ?? null));

    return ['profiles' => ['acme-web' => [...$config['profiles']['acme-web'], 'token_ids' => $tokenIds]]];
}

it('keeps every proven block in the tokens guide identical to its fixture', function (): void {
    // Bug caught: a guide whose code sample drifted from the fixture the tests actually run.
    $markdown = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/tokens-and-checkout.md');
    preg_match_all('/<!-- proven: ([A-Za-z.-]+) -->\n\n```(php|bash)\n(.*?)\n```/s', $markdown, $matches, PREG_SET_ORDER);

    foreach ($matches as [, $name, $language, $block]) {
        $fixture = (string) file_get_contents(__DIR__ . '/../Fixtures/GuideExamples/' . ($language === 'php' ? $name . ($name === 'capell-shop-api.php' ? '' : '.php') : $name));
        $fixture = (string) preg_replace('/^<\?php\n\ndeclare\(strict_types=1\);\n\n/', '', $fixture);
        expect(rtrim($fixture))->toBe($block, $name);
    }

    expect($matches)->toHaveCount(3);
});

it('serves a token issued by the guide against the guide profile and refuses every other credential', function (): void {
    // Bug caught: the guide telling a host to issue a token or profile that the API then refuses.
    $integration = HeadlessShopUser::query()->create(['name' => 'storefront server']);
    $issued = AcmeCheckoutToken::issue($integration, 'acme web');
    $stranger = AcmeCheckoutToken::issue($integration, 'not in the profile');
    $wildcard = $integration->createToken('wildcard', ['*']);
    config(['capell-shop-api' => shopApiGuideProfile([$issued['id'], 999999])]);
    $url = '/api/v1/shop/acme-web/offers?sku=api-small';

    // Laravel's own Sanctum guard answers a missing or unknown token, before the Shop API middleware runs.
    $this->getJson($url)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    Auth::forgetGuards();
    $this->withToken('0|not-a-real-token')->getJson($url)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    Auth::forgetGuards();

    // Accepted: the request reaches the catalogue, which has no such SKU.
    $this->withToken($issued['token'])->getJson($url)->assertNotFound()->assertExactJson(['error' => 'offer_unavailable']);

    foreach ([$stranger['token'], $wildcard->plainTextToken] as $bearer) {
        Auth::forgetGuards();
        $this->withToken($bearer)->getJson($url)->assertForbidden()->assertExactJson(['error' => 'profile_unavailable']);
    }

    Auth::forgetGuards();
    $this->withToken($issued['token'])->getJson('/api/v1/shop/other-profile/offers?sku=api-small')->assertForbidden()
        ->assertExactJson(['error' => 'profile_unavailable']);
});

it('gives each token its own owner allowance of sixty requests a minute', function (): void {
    // Bug caught: the guide promising a per-token limit while one token's traffic starves another.
    $integration = HeadlessShopUser::query()->create(['name' => 'storefront server']);
    $first = AcmeCheckoutToken::issue($integration, 'first');
    $second = AcmeCheckoutToken::issue($integration, 'second');
    config(['capell-shop-api' => shopApiGuideProfile([$first['id'], $second['id']])]);
    $url = '/api/v1/shop/acme-web/offers';

    for ($call = 0; $call < 60; $call++) {
        $this->withToken($first['token'])->getJson($url)->assertUnprocessable()->assertExactJson(['error' => 'invalid_sku']);
    }

    $this->withToken($first['token'])->getJson($url)->assertTooManyRequests()->assertHeader('Retry-After');
    Auth::forgetGuards();
    $this->withToken($second['token'])->getJson($url)->assertUnprocessable();
});

it('has the limit per network address that the guide names', function (): void {
    // The guide names one limit for each network address and one for each token.
    $url = '/api/v1/shop/acme-web/offers?sku=api-small';

    for ($call = 0; $call < 120; $call++) {
        $this->getJson($url)->assertUnauthorized();
    }

    $this->getJson($url)->assertTooManyRequests()->assertHeader('Retry-After')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('lists exactly the error codes the API can return in the guide', function (): void {
    // Bug caught: a new or renamed error code the guide's table does not mention, or a documented code that no longer exists.
    $codes = [];
    foreach (glob(dirname(__DIR__, 2) . '/src/Http/*.php') ?: [] as $file) {
        preg_match_all("/error\('([a-z_]+)', (\d{3})\)/", (string) file_get_contents($file), $found, PREG_SET_ORDER);
        foreach ($found as [, $code, $status]) {
            $codes[$code] = $status;
        }
    }

    $markdown = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/tokens-and-checkout.md');
    preg_match_all('/^\|\s*(\d{3})\s*\|\s*`([a-z_]+)`\s*\|/m', $markdown, $documented, PREG_SET_ORDER);
    $table = [];
    foreach ($documented as [, $status, $code]) {
        $table[$code] = $status;
    }

    ksort($codes);
    ksort($table);
    expect($table)->toBe($codes);
});
