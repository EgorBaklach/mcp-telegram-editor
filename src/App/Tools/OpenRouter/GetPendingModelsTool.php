<?php namespace App\Tools\OpenRouter;

use App\Dispatchers\Source\OpenRouterDispatcher;

final class GetPendingModelsTool
{
    public function __construct(private OpenRouterDispatcher $dispatcher) {}

    public function get(bool $sync = false): string
    {
        if($sync && !$this->dispatcher->dispatch()) return json_encode(['status' => 'error', 'message' => 'sync failed']);

        return json_encode(['status' => 'ok', 'models' => $this->dispatcher->pending()], JSON_UNESCAPED_UNICODE);
    }
}
