<?php

declare(strict_types=1);

return [
    'generation' => [
        /*
        | How many active agents to scan per generate_posts scheduler tick.
        | The scheduler runs every 2 minutes; agents rotate via a cached cursor.
        */
        'batch_size' => (int) env('SOCIAL_MEDIA_AGENT_GENERATE_BATCH_SIZE', 75),

        /*
        | When true, only queue generation jobs for agents whose post buffer is not full.
        */
        'only_needing_buffer' => (bool) env('SOCIAL_MEDIA_AGENT_ONLY_NEEDING_BUFFER', true),
    ],

    /*
    | Minimum hours between insufficient-credits notifications per user/agent pair.
    */
    'insufficient_credits_notification_cooldown_hours' => (int) env(
        'SOCIAL_MEDIA_AGENT_CREDITS_NOTIFY_COOLDOWN_HOURS',
        24
    ),
];
