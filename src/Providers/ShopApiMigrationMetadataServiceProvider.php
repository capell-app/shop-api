<?php

declare(strict_types=1);

namespace Capell\ShopApi\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class ShopApiMigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/shop-api', dirname(__DIR__, 2) . '/database/migrations', [
                '2026_11_19_000001_create_shop_api_carts_table' => 'shop_api_carts',
            ]);
        });
    }
}
