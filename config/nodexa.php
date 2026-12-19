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

    'links' => [
        'project' => env('NODEXA_PROJECT_URL', 'https://github.com/yupthatpandadk/Nodexa'),
        'support' => env('NODEXA_SUPPORT_URL', 'https://github.com/yupthatpandadk/Nodexa/issues'),
    ],
];
