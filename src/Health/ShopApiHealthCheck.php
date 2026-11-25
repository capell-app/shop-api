<?php

declare(strict_types=1);

namespace Capell\ShopApi\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Core\Support\TableName;
use Capell\Shop\Actions\CheckShopAdapterHealthAction;
use Capell\Shop\Data\ShopAdapterHealthRequirementsData;
use Illuminate\Support\Collection;
use Override;

final class ShopApiHealthCheck implements ChecksExtensionHealth
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /** @return Collection<int, DoctorCheckResultData> */
    public static function runDiagnostics(): Collection
    {
        return collect([CheckShopAdapterHealthAction::run(new ShopAdapterHealthRequirementsData(
            checkId: 'shop-api.package-health',
            adapterName: 'Shop API',
            routeNames: ['shop-api.v1.carts.create', 'shop-api.v1.orders.place'],
            tables: [TableName::resolve('shop_api_carts')],
            capabilityKeys: [],
        ))]);
    }

    public static function passed(): bool
    {
        return self::runDiagnostics()
            ->every(static fn (DoctorCheckResultData $result): bool => $result->passed);
    }
}
