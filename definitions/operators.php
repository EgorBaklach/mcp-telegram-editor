<?php

use App\Dispatchers\Source\{FLDispatcher, HHDispatcher};
use App\Operators\{FLOperator, HHOperator};
use Magistrale\Contracts\CacheInterface;
use Magistrale\Dispatchers\Migration\AbstractDispatcher as MigrationDispatcher;
use Magistrale\Operators\{MigrateOperator, RedisOperator};

return [
    FLDispatcher::class => FLOperator::class,
    HHDispatcher::class => HHOperator::class,
    MigrationDispatcher::class => MigrateOperator::class,
    CacheInterface::class => RedisOperator::class,
];
