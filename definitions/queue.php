<?php

return [
    'timezone' => getenv('QUEUE_TIMEZONE') ?: 'Asia/Yekaterinburg',
    'keys' => [
        'pending' => 'queue:pending',
        'active' => 'queue:active',
        'paused' => 'queue:paused',
    ],
    'templates' => [
        // раз в час -> каждые полчаса с 6:00 до 22:00 -> каждые 15 минут с 9:00 до 17:00
        'weekdays' => ['@hourly', '*/30 6-22 * * *', '*/15 9-17 * * 1-5'],
    ],
    'schedules' => [
        // Каждые 6 часов
        'source:monitor --openrouter' => '0 */6 * * *',

        'source:monitor --fl' => 'weekdays',

        // в будни каждые 2 часа с 10:00 до 22:00 -> в выходные каждые 4 часа с 10:00 до 22:00
        'source:monitor --hh' => ['0 10,12,14,16,18,20,22 * * 1-5', '0 10,14,18,22 * * 6,0'],

        // Каждый день в 23:00
        'source:report --daily' => '0 23 * * *',
    ],
];
