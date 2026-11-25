<?php

declare(strict_types=1);

namespace Capell\ShopApi\Tests\Fixtures;

use Capell\Shop\Actions\ClaimShopPaymentMethodAction;
use Capell\Shop\Contracts\ShopHostedPaymentCapability;
use Capell\Shop\Data\ClaimShopPaymentMethodData;
use Capell\Shop\Data\ShopHostedPaymentHandoffData;
use Capell\Shop\Data\ShopHostedPaymentOptionData;
use Capell\Shop\Data\ShopHostedPaymentOrderData;
use Override;

final class HeadlessHostedPayment implements ShopHostedPaymentCapability
{
    #[Override]
    public static function contractVersion(): string
    {
        return '^1.0';
    }

    #[Override]
    public function describe(ShopHostedPaymentOrderData $order): ShopHostedPaymentOptionData
    {
        return new ShopHostedPaymentOptionData('Test hosted payment', 'payments.example.test', 'fixture-hosted', 'fixture-account', 'sandbox');
    }

    #[Override]
    public function start(ShopHostedPaymentOrderData $order): ShopHostedPaymentHandoffData
    {
        $attempt = ClaimShopPaymentMethodAction::run(new ClaimShopPaymentMethodData(
            (string) $order->context->storeId,
            $order->orderId,
            'fixture-hosted',
            'fixture-account',
            'sandbox',
            requirePayable: true,
        ));

        return new ShopHostedPaymentHandoffData('https://payments.example.test/checkout/' . hash('sha256', $attempt->id));
    }
}
