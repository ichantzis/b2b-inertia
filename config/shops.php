<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Fallback shop
    |--------------------------------------------------------------------------
    |
    | Every web request is served as the shop whose domain (shop_domains) matches
    | the request host. When no domain matches, this shop id is used instead;
    | null answers unknown hosts with a 404.
    |
    | Set it to 1 locally (`php artisan serve` answers on 127.0.0.1) and in
    | production while artcollector.gr is the only shop, so every host the site
    | already answers on keeps working.
    |
    */

    'fallback_id' => env('SHOP_FALLBACK_ID') ? (int) env('SHOP_FALLBACK_ID') : null,

];
