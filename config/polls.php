<?php

return [
    'display_timezone' => env('POLLS_DISPLAY_TIMEZONE', 'Asia/Aqtau'),

    'short_code_length' => 7,
    'short_code_alphabet' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
    'short_code_max_attempts' => 5,

    'suspicious_seconds_per_question' => 3,
    'visit_dedup_minutes' => 30,

    'public_submit_rate_limit_per_minute' => 10,
    'api_rate_limit_per_minute' => 60,

    'login_max_attempts' => 5,
    'login_lockout_seconds' => 60,

    'polls_per_page' => 10,
    'responses_per_page' => 20,
    'audit_per_page' => 20,
];
