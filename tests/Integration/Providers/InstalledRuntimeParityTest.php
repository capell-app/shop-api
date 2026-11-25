<?php

declare(strict_types=1);

use Capell\Tests\Support\InstalledRuntimeParity;

it('registers headless checkout routes and migrations through the installed package lifecycle', function (): void {
    InstalledRuntimeParity::assertPackage('shop-api');
});
