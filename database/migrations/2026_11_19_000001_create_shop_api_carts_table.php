<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Capell\Shop\Exceptions\ShopRetentionRequiredException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! TableName::existsAndIsOwned('shop_api_carts', basename(__FILE__, '.php'))) {
            Schema::create(TableName::resolve('shop_api_carts'), static function (Blueprint $table): void {
                $table->char('id', 32)->primary();
                $table->char('owner_digest', 64);
                $table->string('store_id', 64);
                $table->string('shop_cart_id', 64);
                $table->text('shop_cart_token');
                $table->unique('shop_cart_id', TableName::namedIndex('shop_api_carts', 'shop_api_cart_owner'));
                $table->foreign(['store_id', 'shop_cart_id'], TableName::namedIndex('shop_api_carts', 'shop_api_cart_fk'))
                    ->references(['store_id', 'id'])->on(TableName::resolve('shop_carts'))->restrictOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $name = TableName::resolve('shop_api_carts');
        if (Schema::hasTable($name) && DB::table($name)->exists()) {
            throw new ShopRetentionRequiredException('Headless Shop cart access requires retention before rollback.');
        }

        Schema::dropIfExists($name);
    }
};
