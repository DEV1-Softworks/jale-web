<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Pey mode
    |--------------------------------------------------------------------------
    |
    | "live" talks to Pey with each worker's own key: every charge is real.
    | "fake" never leaves this machine: each worker gets a made-up Pey
    | account that lives in the cache, to try the whole flow without money.
    | It is refused in production. See App\Enums\PeyMode.
    |
    */

    'pey_mode' => env('PEY_MODE', 'live'),

];
