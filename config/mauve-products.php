<?php

return [
    'api_base_url'        => env('MAUVE_API_BASE_URL', 'https://api.mauve.de'),
    'basic_auth_user'     => env('MAUVE_API_USER'),
    'basic_auth_password' => env('MAUVE_API_PASSWORD'),
    'cache_ttl'           => 86400,
];
