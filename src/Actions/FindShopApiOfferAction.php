<?php

declare(strict_types=1);

namespace Capell\ShopApi\Actions;

use Capell\Shop\Actions\FilterAvailableStockVariantsAction;
use Capell\Shop\Actions\ResolvePurchasableVariantAction;
use Capell\Shop\Data\PurchasableVariantData;
use Capell\Shop\Models\ProductVariant;
use Capell\ShopApi\Data\ShopApiProfileData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class FindShopApiOfferAction
{
    use AsFake;
    use AsObject;

    public static function variant(ShopApiProfileData $profile, string $sku): ?ProductVariant
    {
        $variant = ProductVariant::query()->where(['store_id' => (string) $profile->context->storeId, 'sku' => $sku])->first();

        return $variant instanceof ProductVariant && $variant->sku === $sku ? $variant : null;
    }

    public function handle(ShopApiProfileData $profile, string $sku): ?PurchasableVariantData
    {
        $variant = self::variant($profile, $sku);

        if (! $variant instanceof ProductVariant) {
            return null;
        }

        $context = $profile->context;
        $available = FilterAvailableStockVariantsAction::run(
            (string) $context->storeId,
            (string) $context->stockLocationId,
            [$variant->id],
            1000,
        );

        return $available === [] ? null : ResolvePurchasableVariantAction::run($variant->id, $context, $profile->priceListId);
    }
}
