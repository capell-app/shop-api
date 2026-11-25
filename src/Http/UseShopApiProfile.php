<?php

declare(strict_types=1);

namespace Capell\ShopApi\Http;

use Capell\ShopApi\Data\ShopApiProfileData;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class UseShopApiProfile
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null) {
            return ShopApiResponse::error('authentication_required', 401);
        }

        $user = $request->user('sanctum');
        $token = is_object($user) && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        if (! $token instanceof PersonalAccessToken) {
            return ShopApiResponse::error('authentication_required', 401);
        }

        $id = $token->getKey();
        $profileKey = $request->route('profile');
        $abilities = $token->getAttribute('abilities');
        if ((! is_int($id) && ! is_string($id)) || ! is_string($profileKey)
            || ! is_array($abilities) || ! in_array('shop:checkout', $abilities, true)) {
            return ShopApiResponse::error('profile_unavailable', 403);
        }

        $profile = ShopApiProfileData::resolve($profileKey, (string) $id);
        if (! $profile instanceof ShopApiProfileData) {
            return ShopApiResponse::error('profile_unavailable', 403);
        }

        $request->attributes->set(ShopApiProfileData::class, $profile);

        return $next($request);
    }
}
