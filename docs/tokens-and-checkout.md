# Shop API tokens, profiles and errors

[Headless Shop checkout](setup.md) lists the routes. This guide covers what a host has to do before the first request succeeds: issue a credential, bind it to a profile, and handle what the API says back. Every PHP and config block here is a fixture that a test runs.

## The credential is a Sanctum token with one ability

Shop API accepts a Laravel Sanctum personal access token and nothing else. The token must carry the `shop:checkout` ability, and it must carry it by name: a token created with the wildcard ability `*` is refused with `profile_unavailable`, so a credential minted for another purpose cannot sell from your shop.

Create tokens for an integration (a server, not a buyer) on any model that uses Sanctum's `HasApiTokens` trait. The example types its argument with Sanctum's `Laravel\Sanctum\Contracts\HasApiTokens` interface, so declare `implements` for it on that model, or loosen the type. The plain text token is shown once, when the token is created. Store it in the integration's secret storage.

<!-- proven: AcmeCheckoutToken -->

```php
namespace Acme\ShopGuide;

use Laravel\Sanctum\Contracts\HasApiTokens;

final class AcmeCheckoutToken
{
    /**
     * Issue a token that can only use the Shop API, and return what the integration must keep.
     *
     * @return array{id: int|string, token: string}
     */
    public static function issue(HasApiTokens $integration, string $name): array
    {
        $token = $integration->createToken($name, ['shop:checkout']);
        $id = $token->accessToken->getKey();
        assert(is_int($id) || is_string($id));

        return ['id' => $id, 'token' => $token->plainTextToken];
    }
}
```

Keep the returned `id`. The profile below lists token IDs, not the tokens themselves, so revoking a token (deleting its row) ends its access at once.

## A profile binds tokens to one commercial context

A profile is the only place the store, channel, market, currency, price list and stock location come from. The request never supplies them, which is why a client cannot sell from a store it was not given. Define profiles in your host's `config/capell-shop-api.php`. The package default is an empty list, so nothing is reachable until you add one.

<!-- proven: capell-shop-api.php -->

```php
return [
    'profiles' => [
        'acme-web' => [
            'token_ids' => [7], // the id that AcmeCheckoutToken::issue() returned
            'store_id' => 'acme',
            'site_id' => 1,
            'channel' => 'headless',
            'market_id' => 'gb',
            'currency' => 'GBP',
            'price_list_id' => 'retail',
            'stock_location_id' => 'warehouse',
        ],
    ],
];
```

The profile key is the `{profile}` segment of the URL: lower-case letters, digits and hyphens, starting with a letter, up to 64 characters. `currency` is a three-letter upper-case code. A token whose ID is not in `token_ids`, or a profile whose values do not form a valid Shop context, is refused with `profile_unavailable`, the same answer as an unknown profile, so a caller cannot probe which profiles exist.

The Shop records the profile names (store, site, channel, market, price list and stock location) must already exist and be linked: the Store linked to the Site, the Channel linked to the Market, the currency allowed for the Market. [Shop configuration](../../shop/docs/configuration.md) lists them.

## Make the first request

With the token value and the profile key, ask for an offer:

<!-- proven: acme-checkout.sh -->

```bash
curl --request GET 'https://shop.example.test/api/v1/shop/acme-web/offers?sku=api-small' \
    --header 'Authorization: Bearer 7|the-token-from-issue' \
    --header 'Accept: application/json'
```

Send `Idempotency-Key` on cart creation and order placement, as [Headless Shop checkout](setup.md) describes. Every response, including errors, carries `Cache-Control: private, no-store` and `X-Robots-Tag: noindex, nofollow`; do not put a CDN rule in front of the API that overrides them.

## Rate limits

Two limiters wrap every request, and a request that exceeds either gets `429` with a `Retry-After` header.

| Limiter            | Limit                 | Counted by                               |
| ------------------ | --------------------- | ---------------------------------------- |
| `shop-api-ingress` | 120 requests a minute | client IP address, before authentication |
| `shop-api-owner`   | 60 requests a minute  | the token, after authentication          |

Each token has its own owner allowance, so one noisy integration does not use up another's. Many integrations behind one proxy address share the ingress allowance, so give the proxy's forwarded address to Laravel's trusted proxy configuration or the limit counts the proxy, not the caller. To change a limit, register your own `RateLimiter::for('shop-api-owner', ...)` in your application's service provider, which boots after the package's.

## Errors

Every error is JSON of the form `{"error": "<code>"}`. The code is stable; the HTTP status says what to do about it.

| Status | Code                              | Meaning and what to do                                                                                                                                                   |
| ------ | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 401    | `{"message": "Unauthenticated."}` | No bearer token, or the token is unknown, revoked or expired. This is Laravel's own answer, not a Shop API code. Check the token value.                                  |
| 401    | `authentication_required`         | The request authenticated as something other than a Sanctum personal access token. Use a token issued as above.                                                          |
| 403    | `profile_unavailable`             | The token lacks `shop:checkout`, is not listed for this profile, or the profile is unknown or invalid. Check the profile and its `token_ids`.                            |
| 404    | `offer_unavailable`               | The SKU has no purchasable offer in this profile.                                                                                                                        |
| 404    | `cart_not_found`                  | The cart handle is unknown, expired, or belongs to another token.                                                                                                        |
| 404    | `order_not_found`                 | The order reference is unknown for this cart.                                                                                                                            |
| 409    | `cart_changed`                    | Shop refused the line change, usually because the cart version you sent is out of date. Fetch the cart and retry.                                                        |
| 409    | `cart_unavailable`                | Shop could not create or load the underlying cart, for example because it expired or was ordered. Start a new cart.                                                      |
| 409    | `checkout_unavailable`            | Shop refused to begin a checkout for this cart, for example a stale cart version or missing checkout terms. Missing terms are host configuration, not the buyer's fault. |
| 409    | `checkout_changed`                | The price, promotion or stock changed since the quote. Request a fresh checkout and let the buyer review it.                                                             |
| 409    | `payment_unavailable`             | The chosen payment method cannot start now. List the order again for the methods on offer.                                                                               |
| 422    | `idempotency_key_required`        | A cart or order request had no `Idempotency-Key`.                                                                                                                        |
| 422    | `invalid_sku`                     | The `sku` query value is missing or malformed.                                                                                                                           |
| 422    | `invalid_cart_line`               | The SKU, quantity or version of a line change is invalid.                                                                                                                |
| 422    | `invalid_checkout`                | The checkout request or address is invalid.                                                                                                                              |
| 422    | `invalid_order_request`           | The order request has no valid checkout handle.                                                                                                                          |
| 422    | `invalid_payment_method`          | The payment request named no method.                                                                                                                                     |

Laravel's own validation can also answer `422` with its usual `message` and `errors` body for a malformed JSON payload. Treat any status you do not recognise as a failure to retry later, not as a success.
