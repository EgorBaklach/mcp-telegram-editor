<?php

use Magistrale\Agents\{AgyAgent, HermesAgent};

return [
    AgyAgent::class => [
        'endpoint' => function(string $prompt, string $model, string $home)
        {
            return [['agy', '--dangerously-skip-permissions', '--print-timeout', '1200s', '--model', $model, '-p', $prompt], null, ['HTTP_PROXY' => false, 'HTTPS_PROXY' => false, 'HOME' => $home], null, null];
        },
        'links' => [
            '.gemini/AGENTS.md',
            '.gemini/config',
            '.gemini/antigravity-cli/antigravity-oauth-token',
            '.gemini/antigravity-cli/settings.json',
            '.gemini/antigravity-cli/installation_id',
            '.gemini/antigravity-cli/jetski_state.pbtxt',
            '.gemini/antigravity-cli/builtin',
            '.gemini/antigravity-cli/mcp',
            '.gemini/antigravity-cli/cache',
        ],
    ],
    HermesAgent::class => [
        'endpoint' => fn(string $prompt) => ''
    ],
];
