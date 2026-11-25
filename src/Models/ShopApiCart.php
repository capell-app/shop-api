<?php

declare(strict_types=1);

namespace Capell\ShopApi\Models;

use Capell\Core\Concerns\HasCapellTable;
use Capell\ShopApi\Data\ShopApiProfileData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $owner_digest
 * @property string $store_id
 * @property string $shop_cart_id
 * @property string $shop_cart_token
 */
final class ShopApiCart extends Model
{
    use HasCapellTable;

    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $table = 'shop_api_carts';

    protected $hidden = ['owner_digest', 'store_id', 'shop_cart_id', 'shop_cart_token'];

    public static function owned(string $id, ShopApiProfileData $profile): ?self
    {
        return self::query()->where([
            'owner_digest' => $profile->ownerDigest(), 'store_id' => (string) $profile->context->storeId,
        ])->find($id);
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['shop_cart_token' => 'encrypted'];
    }
}
