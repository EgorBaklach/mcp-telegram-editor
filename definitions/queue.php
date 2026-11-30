<?php

return [
    'ttl' => (int) (getenv('REDIS_LOCK_TTL') ?: 1260),
    'keys' => [
        'pending' => 'queue:pending',
        'active' => 'queue:active',
        'paused' => 'queue:paused',
    ],
    'schedules' => [
        'source:monitor --openrouter' => '0 */6 * * *',
        'source:monitor --fl' => '@30minutes',
        'source:monitor --hh' => '@30minutes',
        'source:report --daily' => '0 18 * * *',
    ],
];
