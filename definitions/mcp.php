<?php

use App\Tools\FL\{GetPendingOrdersTool, MarkOrderTool, NotifyOrderTool};
use App\Tools\HH\{GetPendingVacanciesTool, MarkVacancyTool, NotifyVacancyTool};
use App\Tools\Mcp\PingTool;
use App\Tools\OpenRouter\{GetPendingModelsTool, MarkModelTool};
use App\Tools\Telegram\{DeleteByTextTool, DeleteTool, EditTool, NotifyTool, PublishTool, SearchPostsTool};

return [
    'server_name' => 'mcp-telegram-editor',
    'server_ver' => '1.0.0',
    'session_dir' => sys_get_temp_dir().'/mcp-sessions',
    'logging' => [
        'stream' => 'php://stderr',
    ],
    'tools' => [
        ['handler' => [PublishTool::class, 'publish'], 'name' => 'publish', 'description' => 'Publishes on the Telegram channel by post'],
        ['handler' => [NotifyTool::class, 'notify'], 'name' => 'notify', 'description' => 'Sends a personal HTML notification or analytical insight directly to the admin in Telegram'],
        ['handler' => [PingTool::class, 'ping'], 'name' => 'ping', 'description' => 'Returns pong: {message}. Useful for connectivity tests.'],
        ['handler' => [DeleteTool::class, 'delete'], 'name' => 'delete', 'description' => 'Deletes a message from the Telegram channel by message ID'],
        ['handler' => [DeleteByTextTool::class, 'delete'], 'name' => 'delete_by_text', 'description' => 'Deletes a message from the Telegram channel by searching its text content in DB'],
        ['handler' => [EditTool::class, 'edit'], 'name' => 'edit', 'description' => 'Edits an existing Telegram channel post by its message ID'],
        ['handler' => [SearchPostsTool::class, 'search'], 'name' => 'search_posts', 'description' => 'Searches published Telegram channel posts in DB by keyword/substring and returns their message IDs and text'],

        ['handler' => [GetPendingModelsTool::class, 'get'], 'name' => 'get_pending_models', 'description' => 'Returns JSON batch of pending OpenRouter models from DB; pass sync=true to sync with OpenRouter API first'],
        ['handler' => [MarkModelTool::class, 'mark'], 'name' => 'mark_model', 'description' => 'Marks an OpenRouter model in DB by model_id with terminal status: published or skipped'],

        ['handler' => [GetPendingOrdersTool::class, 'get'], 'name' => 'get_pending_orders', 'description' => 'Returns JSON batch of pending FL.ru orders from DB; pass sync=true to sync with FL.ru first'],
        ['handler' => [NotifyOrderTool::class, 'notify'], 'name' => 'notify_order', 'description' => 'Renders FL.ru order template storage/app/templates/fl.plate.php and sends notification card to admin in Telegram'],
        ['handler' => [MarkOrderTool::class, 'mark'], 'name' => 'mark_order', 'description' => 'Marks an FL.ru order in DB by project_id with terminal status: published or skipped'],

        ['handler' => [GetPendingVacanciesTool::class, 'get'], 'name' => 'get_pending_vacancies', 'description' => 'Returns JSON batch of pending HH.ru vacancies from DB; pass sync=true to sync with HH.ru first'],
        ['handler' => [NotifyVacancyTool::class, 'notify'], 'name' => 'notify_vacancy', 'description' => 'Renders HH.ru vacancy template storage/app/templates/hh.plate.php and sends notification card to admin in Telegram'],
        ['handler' => [MarkVacancyTool::class, 'mark'], 'name' => 'mark_vacancy', 'description' => 'Marks an HH.ru vacancy in DB by vacancy_id with terminal status: published or skipped'],
    ],
];
