<?php

declare(strict_types=1);

namespace Capell\ShopApi\Manifest;

use Capell\Core\Contracts\Extensions\ExtensionContribution;
use Capell\Core\Contracts\Extensions\RunsExtensionMigration;
use Override;

final class ShopApiMigrationsContribution implements ExtensionContribution, RunsExtensionMigration
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
