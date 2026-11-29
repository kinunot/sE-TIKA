<?php

$retentionMonths = env('PRIVACY_RETENTION_MONTHS');

return [
    'notice_version' => env('PRIVACY_NOTICE_VERSION', '2026-11-29'),
    'retention_months_inactive' => is_numeric($retentionMonths) && (int) $retentionMonths > 0
        ? (int) $retentionMonths
        : null,
];
