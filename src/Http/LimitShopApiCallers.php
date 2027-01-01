<?php

declare(strict_types=1);

namespace Capell\ShopApi\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts every caller by network address, also one whose token is missing or refused. Laravel moves its own throttle
 * behind sign-in whatever the order written on the route; it leaves this class, which it does not know, where it stands.
 */
final readonly class LimitShopApiCallers
{
    public const string LIMITER = 'shop-api-ingress';

    public function __construct(private ThrottleRequests $throttle) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, self::LIMITER);
    }
}
