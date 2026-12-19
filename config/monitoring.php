<?php

return [
    'live' => env('MONITORING_LIVE', false) === true,
    'allowlist' => explode(',', (string) env('MONITORING_ALLOWLIST', '')),
    'retention_days' => filter_var(env('MONITORING_RETENTION_DAYS', 30), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'default' => 30],
    ]),
];
