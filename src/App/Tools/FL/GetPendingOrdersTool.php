<?php namespace App\Tools\FL;

use App\Dispatchers\Source\FLDispatcher;

final class GetPendingOrdersTool
{
    public function __construct(private FLDispatcher $dispatcher) {}

    public function get(bool $sync = false): string
    {
        if($sync && !$this->dispatcher->dispatch()) return json_encode(['status' => 'error', 'message' => 'sync failed']);

        return json_encode(['status' => 'ok', 'orders' => $this->dispatcher->pending()], JSON_UNESCAPED_UNICODE);
    }
}
