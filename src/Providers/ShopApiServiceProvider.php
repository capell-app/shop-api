<?php

declare(strict_types=1);

namespace Capell\ShopApi\Providers;

use Capell\Core\Enums\PackageTypeEnum;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Override;
use Spatie\LaravelPackageTools\Package;

final class ShopApiServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'Shop API';

    public static string $packageName = 'capell-app/shop-api';

    public static PackageTypeEnum $type = PackageTypeEnum::Plugin;

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package->name('shop-api')
            ->hasConfigFile('capell-shop-api')
            ->hasMigration('2026_11_19_000001_create_shop_api_carts_table');
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        RateLimiter::for('shop-api-ingress', static fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('shop-api-owner', static function (Request $request): Limit {
            $user = $request->user('sanctum');
            $token = is_object($user) && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            $id = $token instanceof PersonalAccessToken ? $token->getKey() : null;
            $key = is_int($id) || is_string($id) ? 'credential:' . $id : 'ip:' . $request->ip();

            return Limit::perMinute(60)->by($key);
        });
        $this->loadRoutesFrom(dirname(__DIR__, 2) . '/routes/api.php');
    }
}
