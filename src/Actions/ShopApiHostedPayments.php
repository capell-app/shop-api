<?php

declare(strict_types=1);

namespace Capell\ShopApi\Actions;

use Capell\Shop\Contracts\ShopHostedPaymentCapability;
use Capell\Shop\Data\ShopHostedPaymentOptionData;
use Capell\Shop\Data\ShopHostedPaymentOrderData;
use Capell\Shop\Enums\ShopCapabilityType;
use Capell\Shop\Enums\ShopOperation;
use Capell\Shop\Exceptions\ShopDomainException;
use Capell\Shop\Models\ShopOrder;
use Capell\Shop\Support\ShopCapabilityRegistry;
use InvalidArgumentException;

final readonly class ShopApiHostedPayments
{
    public function __construct(private ShopCapabilityRegistry $registry) {}

    /** @return list<array{key:string,label:string}> */
    public function options(ShopOrder $order): array
    {
        $snapshot = ShopHostedPaymentOrderData::fromPendingOrder($order);
        if (! $snapshot instanceof ShopHostedPaymentOrderData) {
            return [];
        }

        $result = [];
        foreach ($this->eligible($snapshot) as $key => [, $option]) {
            $result[] = ['key' => $key, 'label' => $option->label];
        }

        return $result;
    }

    public function start(ShopOrder $order, string $key): ?string
    {
        $snapshot = ShopHostedPaymentOrderData::fromPendingOrder($order);
        if (! $snapshot instanceof ShopHostedPaymentOrderData) {
            return null;
        }

        $match = $this->eligible($snapshot, $key)[$key] ?? null;
        if ($match === null) {
            return null;
        }

        [$adapter, $option] = $match;
        try {
            return $adapter->start($snapshot)->redirectFor($option);
        } catch (ShopDomainException|InvalidArgumentException) {
            return null;
        }
    }

    /** @return array<string, array{ShopHostedPaymentCapability, ShopHostedPaymentOptionData}> */
    private function eligible(ShopHostedPaymentOrderData $order, ?string $key = null): array
    {
        $result = [];
        foreach ($this->registry->for(ShopCapabilityType::PaymentMethod, $order->context, ShopOperation::Checkout) as $registration) {
            if (($key !== null && $key !== $registration->key)
                || ! is_a($registration->implementation, ShopHostedPaymentCapability::class, true)) {
                continue;
            }

            $adapter = resolve($registration->implementation);
            if (! $adapter instanceof ShopHostedPaymentCapability) {
                continue;
            }

            try {
                $option = $adapter->describe($order);
            } catch (ShopDomainException|InvalidArgumentException) {
                continue;
            }

            if ($option instanceof ShopHostedPaymentOptionData && $order->allows($option)) {
                $result[$registration->key] = [$adapter, $option];
            }
        }

        return $result;
    }
}
