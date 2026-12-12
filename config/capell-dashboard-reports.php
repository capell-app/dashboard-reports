<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Stale page threshold
    |--------------------------------------------------------------------------
    |
    | Number of days after which published pages count as stale in the Content
    | Health dashboard widget and its Page resource drill-down filter.
    |
    */
    'stale_page_threshold_days' => 90,

    /*
    |--------------------------------------------------------------------------
    | Digest recipients
    |--------------------------------------------------------------------------
    |
    | Email addresses that should receive the scheduled dashboard report digest
    | when capell:dashboard-reports:send-digest runs without --recipient.
    | Each address must belong to a Capell user so report counts stay scoped to
    | that user's site access.
    |
    */
    'digest_recipients' => [],

    /*
    |--------------------------------------------------------------------------
    | Weekly digest schedule
    |--------------------------------------------------------------------------
    |
    | When enabled, the digest command runs once a week on the given day
    | (0 is Sunday, 1 is Monday) at the given time in the app timezone, and
    | each recipient is emailed once per week. It stays off until you switch it
    | on, so nothing is emailed until recipients are configured and you want it.
    |
    */
    'digest_schedule_enabled' => false,
    'digest_schedule_day' => 1,
    'digest_schedule_time' => '08:00',
];
