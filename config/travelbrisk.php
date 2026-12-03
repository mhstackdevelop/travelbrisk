<?php

return [
    'base_url' => env('TRAVELBRISK_BASE_URL', 'https://prod.api.travelbrisk.com'),
    'client_id' => env('TRAVELBRISK_CLIENT_ID'),
    'client_secret' => env('TRAVELBRISK_CLIENT_SECRET'),
    'bearer_token' => env('TRAVELBRISK_BEARER_TOKEN'),
    'timeout' => (int) env('TRAVELBRISK_TIMEOUT', 30),
];
