<?php

/*
|--------------------------------------------------------------------------
| Nodexa release channel
|--------------------------------------------------------------------------
|
| Nodexa publishes its own releases. The panel and Nodexa Engine read the
| release manifest below to know whether they are up to date. Nothing is
| fetched from upstream Pterodactyl services.
|
*/

return [
    'release' => [
        'repository' => env('NODEXA_RELEASE_REPOSITORY', 'yupthatpandadk/Nodexa'),
        'branch' => env('NODEXA_RELEASE_BRANCH', 'main'),
        'manifest' => env('NODEXA_RELEASE_MANIFEST', 'https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/release.json'),
        'cache_minutes' => (int) env('NODEXA_RELEASE_CACHE_MINUTES', 60),
    ],

    /*
     * Invoices in the Client Area and as PDF. Use \n for line breaks, e.g.
     * NODEXA_INVOICE_PAY_TO="Nodexa ApS\nGade 1, 1000 København\nCVR 12345678"
     */
    'invoice' => [
        'company' => env('NODEXA_INVOICE_COMPANY', env('APP_NAME', 'Nodexa')),
        'pay_to' => str_replace('\\n', "\n", (string) env('NODEXA_INVOICE_PAY_TO', '')),
        'footer' => str_replace('\\n', "\n", (string) env('NODEXA_INVOICE_FOOTER', '')),
    ],

    'links' => [
        'project' => env('NODEXA_PROJECT_URL', 'https://github.com/yupthatpandadk/Nodexa'),
        'support' => env('NODEXA_SUPPORT_URL', 'https://github.com/yupthatpandadk/Nodexa/issues'),
    ],
];
