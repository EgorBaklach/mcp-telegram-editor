<?php

return [
    'timezone' => getenv('QUEUE_TIMEZONE') ?: 'Asia/Yekaterinburg',
    'keys' => [
        'pending' => 'queue:pending',
        'active' => 'queue:active',
        'paused' => 'queue:paused',
    ],
    'templates' => [
        'weekdays' => ['@hourly', '*/30 6-22 * * *', '*/15 9-17 * * 1-5'],
    ],
    'schedules' => [
        'source:monitor --openrouter' => '0 */6 * * *',
        'source:monitor --fl' => 'weekdays',
        'source:monitor --hh' => 'weekdays',
        'source:report --daily' => '0 23 * * *',
    ],
];
