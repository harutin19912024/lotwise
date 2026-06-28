<?php

return [
    /*
     | Hostnames the app routes by (subdomain routing). Through the Apache
     | vhosts these resolve to the same container; Laravel dispatches by Host.
     */
    'domains' => [
        'storefront' => env('STOREFRONT_DOMAIN', 'lotwise.local'),
        'api' => env('API_DOMAIN', 'api.lotwise.local'),
        'admin' => env('ADMIN_DOMAIN', 'admin.lotwise.local'),
    ],

    /*
     | Rolling active index (D-004): show only auctions that haven't ended.
     | Off in eval (the eval API token returns mostly historical lots); a live
     | authorized feed should set ACTIVE_ONLY=true.
     */
    'active_only' => env('ACTIVE_ONLY', false),
];
