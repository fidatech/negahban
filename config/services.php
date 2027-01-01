<?php

return [
    // Third-party service credentials. Kept server-side only (rule 2).
    // Add integrations here (e.g. Slack webhook for scan alerts).
    'slack' => [
        'webhook_url' => env('NEGAHBAN_SLACK_WEBHOOK'),
    ],
];
