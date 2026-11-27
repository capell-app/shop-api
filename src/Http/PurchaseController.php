<?php

declare(strict_types=1);

namespace Capell\ShopApi\Http;

use Capell\Shop\Actions\BeginShopCheckoutAction;
use Capell\Shop\Actions\IssueShopOrderReferenceAction;
use Capell\Shop\Actions\LoadShopCartAction;
use Capell\Shop\Actions\PlaceShopOrderAction;
use Capell\Shop\Actions\ResolveShopOrderByReferenceAction;
use Capell\Shop\Actions\SetShopCartLineAction;
use Capell\Shop\Data\BeginShopCheckoutData;
use Capell\Shop\Data\PlaceShopOrderData;
use Capell\Shop\Data\SetShopCartLineData;
use Capell\Shop\Data\ShopCheckoutAddressData;
use Capell\Shop\Exceptions\ShopDomainException;
use Capell\Shop\Models\ProductVariant;
use Capell\Shop\Models\ShopOrder;
use Capell\ShopApi\Actions\CreateShopApiCartAction;
use Capell\ShopApi\Actions\FindShopApiOfferAction;
use Capell\ShopApi\Actions\ShopApiHostedPayments;
use Capell\ShopApi\Data\ShopApiProfileData;
use Capell\ShopApi\Models\ShopApiCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;

final readonly class PurchaseController
{
    public function __construct(private ShopApiHostedPayments $payments) {}

    public function offer(Request $request): JsonResponse
    {
        $sku = $request->query('sku');
        if (! self::text($sku)) {
            return ShopApiResponse::error('invalid_sku', 422);
        }

        $offer = FindShopApiOfferAction::run(self::profile($request), $sku);
        if ($offer === null) {
            return ShopApiResponse::error('offer_unavailable', 404);
        }

        return ShopApiResponse::json([
            'sku' => $sku, 'product' => $offer->productName, 'variant' => $offer->variantName,
            'amount_minor' => $offer->price->minorAmount, 'currency' => $offer->price->currency,
        ]);
    }

    public function createCart(Request $request): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if (! self::text($key, 128)) {
            return ShopApiResponse::error('idempotency_key_required', 422);
        }

        try {
            $cart = CreateShopApiCartAction::run(self::profile($request), $key);
        } catch (ShopDomainException) {
            return ShopApiResponse::error('cart_unavailable', 409);
        }

        return ShopApiResponse::json(['cart' => $cart->id], 201);
    }

    public function cart(Request $request): JsonResponse
    {
        $cart = self::ownedCart($request);
        if (! $cart instanceof ShopApiCart) {
            return ShopApiResponse::error('cart_not_found', 404);
        }

        try {
            $current = LoadShopCartAction::run($cart->store_id, $cart->shop_cart_token);
        } catch (ShopDomainException) {
            return ShopApiResponse::error('cart_unavailable', 409);
        }

        return ShopApiResponse::json(['cart' => $cart->id, 'version' => $current->version, 'expires_at' => $current->expires_at]);
    }

    public function setLine(Request $request): JsonResponse
    {
        $cart = self::ownedCart($request);
        if (! $cart instanceof ShopApiCart) {
            return ShopApiResponse::error('cart_not_found', 404);
        }

        $sku = $request->input('sku');
        $version = $request->input('version');
        $quantity = $request->input('quantity');
        if (! self::text($sku) || ! is_int($version) || $version < 1 || ! is_int($quantity) || $quantity < 0) {
            return ShopApiResponse::error('invalid_cart_line', 422);
        }

        $variant = FindShopApiOfferAction::variant(self::profile($request), $sku);
        if (! $variant instanceof ProductVariant) {
            return ShopApiResponse::error('offer_unavailable', 404);
        }

        try {
            $current = SetShopCartLineAction::run(new SetShopCartLineData(
                $cart->store_id,
                $cart->shop_cart_token,
                $version,
                $variant->id,
                $quantity,
            ));
        } catch (ShopDomainException|InvalidArgumentException) {
            return ShopApiResponse::error('cart_changed', 409);
        }

        return ShopApiResponse::json(['cart' => $cart->id, 'version' => $current->version]);
    }

    public function quote(Request $request): JsonResponse
    {
        $cart = self::ownedCart($request);
        if (! $cart instanceof ShopApiCart) {
            return ShopApiResponse::error('cart_not_found', 404);
        }

        $version = $request->input('version');
        $address = $request->input('address');
        if (! is_int($version) || $version < 1 || ($address !== null && ! is_array($address))) {
            return ShopApiResponse::error('invalid_checkout', 422);
        }

        try {
            $checkoutAddress = $address === null ? null : ShopCheckoutAddressData::fromStored([
                'name' => $address['name'] ?? null,
                'line1' => $address['line1'] ?? null,
                'line2' => $address['line2'] ?? null,
                'city' => $address['city'] ?? null,
                'postal_code' => $address['postal_code'] ?? null,
                'country' => $address['country'] ?? null,
            ]);
        } catch (InvalidArgumentException) {
            return ShopApiResponse::error('invalid_checkout', 422);
        }

        try {
            $quote = BeginShopCheckoutAction::run(new BeginShopCheckoutData($cart->store_id, $cart->shop_cart_token, $version, $checkoutAddress));
        } catch (ShopDomainException) {
            return ShopApiResponse::error('checkout_unavailable', 409);
        }

        return ShopApiResponse::json([
            'checkout' => $quote->id, 'subtotal_minor' => $quote->subtotal_minor, 'discount_minor' => $quote->discount_minor ?? 0,
            'shipping_minor' => $quote->shipping_minor, 'tax_minor' => $quote->tax_minor, 'prices_include_tax' => $quote->prices_include_tax,
            'total_minor' => $quote->total_minor, 'currency' => $quote->currency, 'expires_at' => $quote->expires_at,
        ], 201);
    }

    public function place(Request $request): JsonResponse
    {
        $cart = self::ownedCart($request);
        if (! $cart instanceof ShopApiCart) {
            return ShopApiResponse::error('cart_not_found', 404);
        }

        $checkout = $request->input('checkout');
        $key = $request->header('Idempotency-Key');
        if (! self::text($checkout) || ! self::text($key, 128)) {
            return ShopApiResponse::error('invalid_order_request', 422);
        }

        try {
            $order = PlaceShopOrderAction::run(new PlaceShopOrderData(
                $cart->store_id,
                $cart->shop_cart_token,
                $checkout,
                hash('sha256', $cart->id . ':' . $key),
            ));
            $reference = IssueShopOrderReferenceAction::run($cart->store_id, $order->id);
        } catch (ShopDomainException) {
            return ShopApiResponse::error('checkout_changed', 409);
        }

        return $this->orderResponse($order, $reference, 201);
    }

    public function order(Request $request): JsonResponse
    {
        $owned = self::ownedOrder($request);

        return $owned === null ? ShopApiResponse::error('order_not_found', 404) : $this->orderResponse($owned[0], $owned[1]);
    }

    public function pay(Request $request): JsonResponse
    {
        $owned = self::ownedOrder($request);
        if ($owned === null) {
            return ShopApiResponse::error('order_not_found', 404);
        }

        $method = $request->input('method');
        if (! self::text($method, 128)) {
            return ShopApiResponse::error('invalid_payment_method', 422);
        }

        $url = $this->payments->start($owned[0], $method);

        return $url === null ? ShopApiResponse::error('payment_unavailable', 409) : ShopApiResponse::json(['action_url' => $url]);
    }

    /** @return array{ShopOrder, string}|null */
    private static function ownedOrder(Request $request): ?array
    {
        $cart = self::ownedCart($request);
        $reference = $request->route('reference');
        if (! $cart instanceof ShopApiCart || ! is_string($reference)) {
            return null;
        }

        $order = ResolveShopOrderByReferenceAction::run($cart->store_id, $reference);

        return $order instanceof ShopOrder && $order->cart_id === $cart->shop_cart_id ? [$order, $reference] : null;
    }

    private static function ownedCart(Request $request): ?ShopApiCart
    {
        $id = $request->route('cart');

        return is_string($id) ? ShopApiCart::owned($id, self::profile($request)) : null;
    }

    private static function profile(Request $request): ShopApiProfileData
    {
        $profile = $request->attributes->get(ShopApiProfileData::class);

        return $profile instanceof ShopApiProfileData ? $profile : throw new LogicException('The Shop API profile middleware is missing.');
    }

    /** @phpstan-assert-if-true string $value */
    private static function text(mixed $value, int $maximum = 64): bool
    {
        return is_string($value) && $value !== '' && trim($value) === $value && strlen($value) <= $maximum;
    }

    private function orderResponse(ShopOrder $order, string $reference, int $status = 200): JsonResponse
    {
        return ShopApiResponse::json([
            'reference' => $reference, 'status' => $order->status->value,
            'subtotal_minor' => $order->subtotal_minor, 'discount_minor' => $order->discount_minor ?? 0,
            'shipping_minor' => $order->shipping_minor, 'tax_minor' => $order->tax_minor, 'total_minor' => $order->total_minor,
            'prices_include_tax' => $order->prices_include_tax,
            'currency' => $order->currency, 'expires_at' => $order->expires_at, 'payment_methods' => $this->payments->options($order),
        ], $status);
    }
}
