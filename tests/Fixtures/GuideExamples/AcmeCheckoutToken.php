<?php

declare(strict_types=1);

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
