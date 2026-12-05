<?php

use App\Dispatchers\Source\{
    FLDispatcher,
    HHDispatcher
};
use App\Operators\{
    FLOperator,
    HHOperator
};
use Magistrale\Dispatchers\Migration\AbstractDispatcher as MigrationDispatcher;
use Magistrale\Dispatchers\Queue\AbstractDispatcher as QueueDispatcher;
use Magistrale\Operators\{
    MigrateOperator,
    ScheduleOperator
};

return [
    FLDispatcher::class => FLOperator::class,
    HHDispatcher::class => HHOperator::class,
    MigrationDispatcher::class => MigrateOperator::class,
    QueueDispatcher::class => ScheduleOperator::class
];
