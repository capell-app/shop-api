<?php

declare(strict_types=1);

namespace Capell\ShopApi\Data;

use Capell\Shop\Data\ShopContextData;
use Capell\Shop\Exceptions\ShopContextMisconfiguredException;

final readonly class ShopApiProfileData
{
    private function __construct(
        public string $key,
        private string $credentialId,
        public ShopContextData $context,
        public string $priceListId,
    ) {}

    public static function resolve(string $key, string $credentialId): ?self
    {
        $profiles = config('capell-shop-api.profiles');
        $profile = is_array($profiles) ? ($profiles[$key] ?? null) : null;
        if (! is_array($profile) || ! is_array($profile['token_ids'] ?? null)
            || ! array_any($profile['token_ids'], static fn (mixed $id): bool => (is_int($id) || is_string($id)) && (string) $id === $credentialId)) {
            return null;
        }

        [$store, $site, $channel, $market, $currency, $list, $location] = [
            $profile['store_id'] ?? null, $profile['site_id'] ?? null, $profile['channel'] ?? null,
            $profile['market_id'] ?? null, $profile['currency'] ?? null, $profile['price_list_id'] ?? null,
            $profile['stock_location_id'] ?? null,
        ];
        if (! is_string($store) || (! is_int($site) && ! is_string($site)) || ! is_string($channel)
            || ! is_string($market) || ! is_string($currency) || ! is_string($list) || ! is_string($location)
            || preg_match('/^[A-Z]{3}$/D', $currency) !== 1 || trim($channel) !== $channel || trim($list) === ''
            || trim($list) !== $list || strlen($list) > 64) {
            return null;
        }

        try {
            return new self($key, $credentialId, new ShopContextData(
                $store,
                $channel,
                $market,
                $currency,
                (string) $site,
                stockLocationId: $location,
            ), $list);
        } catch (ShopContextMisconfiguredException) {
            return null;
        }
    }

    public function ownerDigest(): string
    {
        return hash('sha256', json_encode([$this->credentialId, $this->key, $this->context->toArray(), $this->priceListId], JSON_THROW_ON_ERROR));
    }
}
