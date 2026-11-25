<?php

declare(strict_types=1);

namespace Capell\ShopApi\Tests\Fixtures;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Laravel\Sanctum\HasApiTokens;

final class HeadlessShopUser extends User
{
    use HasApiTokens;

    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'shop_api_fixture_users';

    protected $guarded = [];
}
