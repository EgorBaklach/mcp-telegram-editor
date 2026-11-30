<?php

use Cli\Providers\ServiceProvider as CliServiceProvider;
use Framework\Providers\{AggregateProvider, ServiceProvider};
use Magistrale\Providers\{AgentProvider, CallbackProvider, ClientProvider, DatabaseServiceProvider, McpServiceProvider, RedisProvider, TemplateProvider};

return new AggregateProvider([
    CliServiceProvider::class,
    ServiceProvider::class,
    TemplateProvider::class,
    CallbackProvider::class,
    AgentProvider::class,
    ClientProvider::class,
    RedisProvider::class,
    McpServiceProvider::class,
    DatabaseServiceProvider::class,
]);
