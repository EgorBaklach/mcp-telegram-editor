<?php

use App\Controllers\McpController;
use App\Middlewares\{CredentialsMiddleware, ProfilerMiddleware};
use Framework\Contracts\Router\RouterInterface;
use Psr\Container\ContainerInterface;

/** @var RouterInterface $router */
/** @var ContainerInterface $container */

$router->middleware($container->get(CredentialsMiddleware::class));
$router->middleware($container->get(ProfilerMiddleware::class));

$router->map(['POST', 'DELETE'], '/', McpController::class);
$router->map('OPTIONS', '/', McpController::class);
