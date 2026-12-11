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
    | Issue Tracker
    |--------------------------------------------------------------------------
    |
    | Endpoint HTTP untuk mengirim temuan UAT ke issue tracker eksternal
    | (Jira, GitHub Issues, atau layanan lain). Respons diharapkan memuat
    | key/url tiket.
    |
    */

    'issue_tracker_url' => env('UAT_ISSUE_TRACKER_URL', ''),

    'issue_tracker_token' => env('UAT_ISSUE_TRACKER_TOKEN', ''),

    'issue_tracker_status_url' => env('UAT_ISSUE_TRACKER_STATUS_URL', ''),

    'issue_tracker_comment_url' => env('UAT_ISSUE_TRACKER_COMMENT_URL', ''),

    /*
    |--------------------------------------------------------------------------
    | SLA Temuan
    |--------------------------------------------------------------------------
    |
    | Target penyelesaian otomatis (hari) per severity bila due date kosong.
    | Eskalasi dikirim ke administrator setelah temuan melewati target
    | lebih dari jumlah hari berikut.
    |
    */

    'sla_days' => [
        'rendah' => (int) env('UAT_SLA_RENDAH', 14),
        'sedang' => (int) env('UAT_SLA_SEDANG', 7),
        'tinggi' => (int) env('UAT_SLA_TINGGI', 3),
        'kritis' => (int) env('UAT_SLA_KRITIS', 1),
    ],

    'escalate_after_days' => (int) env('UAT_ESCALATE_AFTER_DAYS', 2),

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
