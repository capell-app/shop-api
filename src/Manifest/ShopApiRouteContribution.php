<?php

declare(strict_types=1);

namespace Capell\ShopApi\Manifest;

use Capell\Core\Contracts\Extensions\RegistersExtensionRoute;
use Override;

final class ShopApiRouteContribution implements RegistersExtensionRoute
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
