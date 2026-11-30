<?php

use App\Dispatchers\Source\AbstractDispatcher as SourceDispatcher;
use Cli\Commands\AbstractCommand;
use Magistrale\Contracts\CacheInterface;
use Magistrale\Helpers\ArrayHelper;

return [
    AbstractCommand::class => [
        ArrayHelper::class,
    ],
    SourceDispatcher::class => [
        ArrayHelper::class,
    ],
    CacheInterface::class => [
        ArrayHelper::class,
    ],
];
