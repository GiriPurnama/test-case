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
    | Akun Aktor API
    |--------------------------------------------------------------------------
    |
    | Email pengguna aktif yang menjadi aktor untuk semua permintaan API.
    | Nilainya ditentukan server; header X-User-Email dari klien ditolak.
    |
    */

    'api_user_email' => env('UAT_API_USER_EMAIL', ''),

    /*
    |--------------------------------------------------------------------------
    | Token API via Query String
    |--------------------------------------------------------------------------
    |
    | Default: token hanya diterima lewat header X-Api-Token. Query string
    | dinonaktifkan karena token bocor ke access log, browser history, dan
    | header Referer.
    |
    */

    'api_allow_query_token' => (bool) env('UAT_API_ALLOW_QUERY_TOKEN', false),

    /*
    |--------------------------------------------------------------------------
    | Rate Limit API
    |--------------------------------------------------------------------------
    |
    | Jumlah permintaan per menit per klien (endpoint /api/*).
    |
    */

    'api_rate_limit' => (int) env('UAT_API_RATE_LIMIT', 60),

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
    | Rahasia Penandatangan Webhook
    |--------------------------------------------------------------------------
    |
    | Dipakai untuk menandatangani payload webhook (HMAC-SHA256) pada header
    | X-Uat-Signature. Kosongkan bila penerima tidak memverifikasi tanda
    | tangan, namun event id tetap dikirim untuk deduplikasi.
    |
    */

    'webhook_secret' => env('UAT_WEBHOOK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Izinkan data proyek dikirim ke layanan AI eksternal
    |--------------------------------------------------------------------------
    |
    | Default false. Harus diaktifkan sadar oleh administrator.
    |
    */

    'ai_send_project_data' => (bool) env('AI_SEND_PROJECT_DATA', false),

    /*
    |--------------------------------------------------------------------------
    | Webhook Temuan
    |--------------------------------------------------------------------------
    | URL tujuan notifikasi saat temuan dibuat atau berubah. Kosongkan untuk
    | memakai webhook_url yang sama dengan test case.
    */

    'finding_webhook_url' => env('UAT_FINDING_WEBHOOK_URL', ''),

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

    /*
    |--------------------------------------------------------------------------
    | SLA Prioritas Issue
    |--------------------------------------------------------------------------
    |
    | Batas timeline (hari) otomatis berdasarkan prioritas issue saat dibuat.
    | Dipakai bila kolom target penyelesaian dikosongkan.
    |
    */

    'priority_sla_days' => [
        'low' => (int) env('UAT_SLA_PRIORITY_LOW', 14),
        'medium' => (int) env('UAT_SLA_PRIORITY_MEDIUM', 7),
        'high' => (int) env('UAT_SLA_PRIORITY_HIGH', 3),
        'blocker' => (int) env('UAT_SLA_PRIORITY_BLOCKER', 1),
    ],

    'escalate_after_days' => (int) env('UAT_ESCALATE_AFTER_DAYS', 2),

    /*
    |--------------------------------------------------------------------------
    | Integrasi Chat
    |--------------------------------------------------------------------------
    */

    'slack_webhook_url' => env('UAT_SLACK_WEBHOOK_URL', ''),

    'teams_webhook_url' => env('UAT_TEAMS_WEBHOOK_URL', ''),

    /*
    |--------------------------------------------------------------------------
    | SLA Jam Kerja
    |--------------------------------------------------------------------------
    |
    | Bila business_hours aktif, SLA dihitung dalam hari kerja dan melewati
    | akhir pekan serta daftar hari libur (Y-m-d dipisah koma).
    |
    */

    'business_hours' => [
        'enabled' => (bool) env('UAT_BUSINESS_DAYS', true),
        'days' => [1, 2, 3, 4, 5],
        'holidays' => array_values(array_filter(array_map('trim', explode(',', (string) env('UAT_HOLIDAYS', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Eskalasi Berjenjang
    |--------------------------------------------------------------------------
    |
    | Level eskalasi per severity: after_days dihitung sejak target terlewati.
    | notify: assignee, admin, owner.
    |
    */

    'escalation_matrix' => [
        'kritis' => [
            ['after_days' => 0, 'notify' => ['assignee', 'admin']],
            ['after_days' => 1, 'notify' => ['admin', 'owner']],
        ],
        'tinggi' => [
            ['after_days' => 0, 'notify' => ['assignee']],
            ['after_days' => 2, 'notify' => ['admin']],
        ],
        'sedang' => [
            ['after_days' => 0, 'notify' => ['assignee']],
            ['after_days' => 5, 'notify' => ['admin']],
        ],
        'rendah' => [
            ['after_days' => 0, 'notify' => ['assignee']],
            ['after_days' => 7, 'notify' => ['admin']],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Eskalasi Berdasarkan Prioritas
    |--------------------------------------------------------------------------
    |
    | Bila prioritas temuan tersedia, matriks ini dipakai lebih dulu daripada
    | escalation_matrix (severity). Prioritas mencerminkan urgensi bisnis.
    |
    */

    'escalation_priority_matrix' => [
        'blocker' => [
            ['after_days' => 0, 'notify' => ['assignee', 'admin', 'owner']],
            ['after_days' => 1, 'notify' => ['admin', 'owner']],
        ],
        'high' => [
            ['after_days' => 0, 'notify' => ['assignee', 'admin']],
            ['after_days' => 2, 'notify' => ['admin', 'owner']],
        ],
        'medium' => [
            ['after_days' => 0, 'notify' => ['assignee']],
            ['after_days' => 5, 'notify' => ['admin']],
        ],
        'low' => [
            ['after_days' => 0, 'notify' => ['assignee']],
            ['after_days' => 7, 'notify' => ['admin']],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Change Management Ronde UAT
    |--------------------------------------------------------------------------
    |
    | Bila aktif, test case yang tergabung dalam ronde UAT yang sudah ditutup
    | tidak dapat diubah oleh non-admin. Perubahan mendesak tetap dapat
    | dilakukan administrator.
    |
    */

    'freeze_closed_cycles' => (bool) env('UAT_FREEZE_CLOSED_CYCLES', false),

    /*
    |--------------------------------------------------------------------------
    | Retensi & Kuota Lampiran
    |--------------------------------------------------------------------------
    */

    'attachment_retention_days' => (int) env('UAT_ATTACHMENT_RETENTION_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Kuota Lampiran per Temuan (MB)
    |--------------------------------------------------------------------------
    | 0 = tanpa batas. Bila diisi, unggahan yang melebihi kuota ditolak.
    */
    'attachment_quota_mb' => (int) env('UAT_ATTACHMENT_QUOTA_MB', 0),

    /*
    |--------------------------------------------------------------------------
    | Kuota Evidence per Test Case (MB)
    |--------------------------------------------------------------------------
    | 0 = tanpa batas. Bila diisi, unggahan yang melebihi kuota ditolak.
    */
    'evidence_quota_mb' => (int) env('UAT_EVIDENCE_QUOTA_MB', 0),

    'project_storage_quota_mb' => (int) env('UAT_PROJECT_STORAGE_QUOTA_MB', 0),

    /*
    |--------------------------------------------------------------------------
    | Cache Dashboard
    |--------------------------------------------------------------------------
    |
    | Durasi cache statistik dashboard (menit).
    |
    */

    'dashboard_cache_minutes' => (int) env('UAT_DASHBOARD_CACHE_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Uji Otomatis (Playwright)
    |--------------------------------------------------------------------------
    |
    | Lokasi biner Node.js untuk merekam dan menjalankan ulang langkah uji.
    |
    */

    'automation_node' => env('AUTOMATION_NODE_BINARY', 'node'),

    /*
    |--------------------------------------------------------------------------
    | Tampilan Jendela Browser saat Uji Otomatis
    |--------------------------------------------------------------------------
    |
    | false (bawaan) berarti jendela Chromium terlihat di layar computer saat
    | langkah dijalankan ulang. Set true untuk menjalankan tanpa jendela
    | (headless), misalnya saat server tidak memiliki display.
    |
    */

    'automation_headless' => (bool) env('UAT_AUTOMATION_HEADLESS', false),

    /*
    |--------------------------------------------------------------------------
    | Batas Waktu & Retensi Uji Otomatis
    |--------------------------------------------------------------------------
    |
    | Run/rekaman yang melewati batas waktu dianggap macet dan ditutup gagal
    | oleh perintah automation:watchdog. Data lama dibersihkan oleh
    | uat:prune-logs.
    |
    */

    'automation_run_timeout_minutes' => (int) env('UAT_AUTOMATION_RUN_TIMEOUT_MINUTES', 15),
    'automation_retry_count' => (int) env('UAT_AUTOMATION_RETRY_COUNT', 0),
    'automation_batch_concurrency' => (int) env('UAT_AUTOMATION_BATCH_CONCURRENCY', 2),
    'visual_diff_threshold' => (float) env('UAT_VISUAL_DIFF_THRESHOLD', 1.0),
    'automation_summary_webhook_url' => env('UAT_AUTOMATION_WEBHOOK_URL', ''),
    'automation_auto_finding' => (bool) env('UAT_AUTOMATION_AUTO_FINDING', true),

    'automation_recording_timeout_minutes' => (int) env('UAT_AUTOMATION_RECORDING_TIMEOUT_MINUTES', 30),
    'automation_retention_days' => (int) env('UAT_AUTOMATION_RETENTION_DAYS', 90),
    'webhook_log_retention_days' => (int) env('UAT_WEBHOOK_LOG_RETENTION_DAYS', 30),


    'pii_retention_days' => (int) env('UAT_PII_RETENTION_DAYS', 365),
    'file_access_log_retention_days' => (int) env('UAT_FILE_ACCESS_LOG_RETENTION_DAYS', 730),

    /*
    |--------------------------------------------------------------------------
    | Provider Issue Tracker (generic | jira | azure)
    |--------------------------------------------------------------------------
    */

    'tracker_provider' => env('UAT_TRACKER_PROVIDER', 'generic'),
    'jira_email' => env('UAT_JIRA_EMAIL', ''),
    'tracker_base_url' => env('UAT_TRACKER_BASE_URL', ''),
];
