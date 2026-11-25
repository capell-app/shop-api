<?php

declare(strict_types=1);

namespace Capell\ShopApi\Tests;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Manifest\ManifestLoader;
use Capell\Core\Support\Manifest\ManifestValidator;
use Capell\Shop\Tests\ShopTestCase;
use Capell\ShopApi\Providers\ShopApiServiceProvider;
use Capell\ShopApi\Tests\Fixtures\HeadlessShopUser;
use Capell\Tests\Support\OwnedTestbenchSkeleton;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\SanctumServiceProvider;
use Override;

abstract class ShopApiTestCase extends ShopTestCase
{
    #[Override]
    protected function defineDatabaseMigrations(): void
    {
        foreach ([
            dirname(__DIR__, 2) . '/shop/database/migrations',
            __DIR__ . '/../database/migrations',
            dirname(__DIR__, 3) . '/vendor/laravel/sanctum/database/migrations',
        ] as $directory) {
            $this->assertSame(0, Artisan::call('migrate', ['--path' => $directory, '--realpath' => true]));
        }

        Schema::create('shop_api_fixture_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    /** @param Application $app */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        // Mirror an installation whose Composer graph contains no optional companions.
        $loader = new ManifestLoader(new ManifestValidator);
        $manifests = [];
        foreach ([
            'capell-app/core' => dirname(__DIR__, 3) . '/vendor/capell-app/core',
            'capell-app/shop' => dirname(__DIR__, 2) . '/shop',
            'capell-app/shop-api' => dirname(__DIR__),
        ] as $name => $root) {
            $manifests[$name] = $loader->load($root . '/capell.json', packageName: $name)->toArray();
        }

        $cache = $app->bootstrapPath('cache/capell-package-manifests.php');
        $filesystem = new Filesystem;
        $filesystem->ensureDirectoryExists(dirname($cache));
        $filesystem->replace($cache, '<?php return ' . var_export($manifests, true) . ';' . PHP_EOL);

        return [...parent::getPackageProviders($app), SanctumServiceProvider::class, ShopApiServiceProvider::class];
    }

    /** @param Application $app */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);
        OwnedTestbenchSkeleton::recordComposerPackages([
            'capell-app/shop-api' => dirname(__DIR__),
        ]);
        OwnedTestbenchSkeleton::verifyExtensionsAgainstOwnedVendor($app);
        CapellCore::forcePackageInstalled(ShopApiServiceProvider::$packageName);
        config(['auth.providers.users.model' => HeadlessShopUser::class]);
    }
}
