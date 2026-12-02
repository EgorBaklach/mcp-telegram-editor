<?php

return [
    'timezone' => getenv('QUEUE_TIMEZONE') ?: 'Asia/Yekaterinburg',
    'keys' => [
        'pending' => 'queue:pending',
        'active' => 'queue:active',
        'paused' => 'queue:paused',
    ],
    'schedules' => [
        'source:monitor --openrouter' => '0 */6 * * *',
        'source:monitor --fl' => ['@hourly', '*/30 6-22 * * *', '*/15 9-17 * * 1-5'],
        'source:monitor --hh' => ['@hourly', '*/30 6-22 * * *', '*/15 9-17 * * 1-5'],
        'source:report --daily' => '0 18 * * *',
    ]
];
