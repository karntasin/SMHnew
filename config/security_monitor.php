<?php

return [
    'enabled' => filter_var(env('SECURITY_MONITOR_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Alert destination
    |--------------------------------------------------------------------------
    | แจ้งห้องแชทแผนกศูนย์สารสนเทศ ผ่าน S-Chat
    */
    'notify_chat' => filter_var(env('SECURITY_MONITOR_NOTIFY_CHAT', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Thresholds (ภายในหน้าต่างเวลา)
    |--------------------------------------------------------------------------
    */
    'window_minutes' => (int) env('SECURITY_MONITOR_WINDOW_MINUTES', 15),

    'failed_logins' => (int) env('SECURITY_MONITOR_FAILED_LOGINS', 8),
    'forbidden' => (int) env('SECURITY_MONITOR_FORBIDDEN', 20),
    'exports' => (int) env('SECURITY_MONITOR_EXPORTS', 8),
    'patient_lookups' => (int) env('SECURITY_MONITOR_PATIENT_LOOKUPS', 40),
    'suspicious_payloads' => (int) env('SECURITY_MONITOR_SUSPICIOUS', 3),

    /*
    |--------------------------------------------------------------------------
    | Cooldown ระหว่างแจ้งซ้ำเหตุการณ์ชนิดเดียวกันจาก IP เดิม
    |--------------------------------------------------------------------------
    */
    'alert_cooldown_minutes' => (int) env('SECURITY_MONITOR_ALERT_COOLDOWN', 30),

    /*
    |--------------------------------------------------------------------------
    | Behavioral AI-Attack Detection & Risk Scoring
    |--------------------------------------------------------------------------
    */
    'behavioral' => [
        'enabled' => filter_var(env('SECURITY_MONITOR_BEHAVIORAL', true), FILTER_VALIDATE_BOOLEAN),
        'window_minutes' => (int) env('SECURITY_MONITOR_BEHAVIOR_WINDOW', 10),
        'alert_score_threshold' => (int) env('SECURITY_MONITOR_ALERT_SCORE', 50),
        'quarantine_score_threshold' => (int) env('SECURITY_MONITOR_QUARANTINE_SCORE', 80),
        'quarantine_minutes' => (int) env('SECURITY_MONITOR_QUARANTINE_MINUTES', 30),
        'not_found_burst_threshold' => (int) env('SECURITY_MONITOR_404_BURST', 12),
        'validation_burst_threshold' => (int) env('SECURITY_MONITOR_422_BURST', 15),
        'whitelist_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'SECURITY_MONITOR_WHITELIST_IPS',
            '127.0.0.1,::1'
        ))))),
        'weights' => [
            'canary_hit' => 60,
            'obfuscated_payload' => 35,
            'suspicious_payload' => 30,
            'forbidden_burst' => 25,
            'not_found_burst' => 20,
            'validation_probe' => 20,
        ],
    ],

    'external_feed_token' => (string) env('THREAT_INTEL_EXTERNAL_FEED_TOKEN', ''),
];
