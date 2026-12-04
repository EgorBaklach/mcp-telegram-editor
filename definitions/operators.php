<?php

use App\Dispatchers\Source\{FLDispatcher, HHDispatcher};
use App\Operators\{FLOperator, HHOperator};
use Magistrale\Contracts\CacheInterface;
use Magistrale\Dispatchers\Migration\AbstractDispatcher as MigrationDispatcher;
use Magistrale\Dispatchers\Queue\AbstractDispatcher as QueueDispatcher;
use Magistrale\Operators\{MigrateOperator, RedisOperator, ScheduleOperator};

return [
    FLDispatcher::class => FLOperator::class,
    HHDispatcher::class => HHOperator::class,
    MigrationDispatcher::class => MigrateOperator::class,
    QueueDispatcher::class => ScheduleOperator::class,
    CacheInterface::class => RedisOperator::class,
];
