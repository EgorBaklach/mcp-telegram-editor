<?php

use App\Dispatchers\Source\{FLDispatcher, HHDispatcher, OpenRouterDispatcher};
use App\Models\{FLOrder, HHVacancy, OpenRouterModel};
use Magistrale\Clients\{FLClient, HHClient, OpenRouterClient};

return [
    OpenRouterDispatcher::class => [
        OpenRouterClient::class,
        OpenRouterModel::class
    ],
    FLDispatcher::class => [
        FLClient::class,
        FLOrder::class
    ],
    HHDispatcher::class => [
        HHClient::class,
        HHVacancy::class
    ],
];
