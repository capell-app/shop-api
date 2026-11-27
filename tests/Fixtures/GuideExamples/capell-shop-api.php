<?php

declare(strict_types=1);

return [
    'profiles' => [
        'acme-web' => [
            'token_ids' => [7], // the id that AcmeCheckoutToken::issue() returned
            'store_id' => 'acme',
            'site_id' => 1,
            'channel' => 'headless',
            'market_id' => 'gb',
            'currency' => 'GBP',
            'price_list_id' => 'retail',
            'stock_location_id' => 'warehouse',
        ],
    ],
];
