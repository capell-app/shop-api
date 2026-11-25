<?php

declare(strict_types=1);

namespace Capell\ShopApi\Actions;

use Capell\Shop\Actions\CreateShopCartAction;
use Capell\Shop\Contracts\ShopIdempotency;
use Capell\Shop\Data\ShopIdempotencyReplayData;
use Capell\Shop\Data\ShopIdempotencyRequestData;
use Capell\Shop\Exceptions\ShopDomainException;
use Capell\ShopApi\Data\ShopApiProfileData;
use Capell\ShopApi\Models\ShopApiCart;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class CreateShopApiCartAction
{
    use AsFake;
    use AsObject;

    public function handle(ShopApiProfileData $profile, string $idempotencyKey): ShopApiCart
    {
        return DB::transaction(static function () use ($profile, $idempotencyKey): ShopApiCart {
            $registry = resolve(ShopIdempotency::class);
            $owner = $profile->ownerDigest();
            $claim = $registry->claim(new ShopIdempotencyRequestData(
                $profile->context,
                'shop-api.cart.create',
                hash('sha256', $owner . ':' . $idempotencyKey),
                $owner,
            ));
            if ($claim instanceof ShopIdempotencyReplayData) {
                return ShopApiCart::owned($claim->resultReference, $profile)
                    ?? throw new ShopDomainException('The headless cart replay is unavailable.');
            }

            $guest = CreateShopCartAction::run($profile->context, $profile->priceListId);
            $cart = ShopApiCart::query()->create([
                'id' => bin2hex(random_bytes(16)), 'owner_digest' => $owner, 'store_id' => $guest->cart->store_id,
                'shop_cart_id' => $guest->cart->id, 'shop_cart_token' => $guest->token,
            ]);
            $registry->complete($claim, new ShopIdempotencyReplayData($cart->id));

            return $cart;
        }, attempts: 5);
    }
}
