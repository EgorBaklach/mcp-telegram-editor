<?php

return [
    'keys' => [
        'pending' => 'queue:pending',
        'active' => 'queue:active',
        'paused' => 'queue:paused',
    ],
    'schedules' => [
        'source:monitor --openrouter' => '0 */6 * * *',
        'source:monitor --fl' => '*/30 * * * *',
        'source:monitor --hh' => '*/30 * * * *',
        'source:report --daily' => '0 18 * * *',
    ],
];
