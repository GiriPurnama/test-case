<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Token API
    |--------------------------------------------------------------------------
    |
    | Token statis untuk akses REST API (/api/test-cases). Kosongkan untuk
    | menonaktifkan akses API sama sekali.
    |
    */

    'api_token' => env('UAT_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | URL tujuan notifikasi webhook ketika status test case berubah.
    |
    */

    'webhook_url' => env('UAT_WEBHOOK_URL', ''),

    /*
    |--------------------------------------------------------------------------
    | Cache Dashboard
    |--------------------------------------------------------------------------
    |
    | Durasi cache statistik dashboard (menit).
    |
    */

    'dashboard_cache_minutes' => (int) env('UAT_DASHBOARD_CACHE_MINUTES', 5),

];
