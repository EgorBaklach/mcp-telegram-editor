<?php namespace App\Tools\HH;

use App\Dispatchers\Source\HHDispatcher;

final class GetPendingVacanciesTool
{
    public function __construct(private HHDispatcher $dispatcher) {}

    public function get(bool $sync = false): string
    {
        if($sync && !$this->dispatcher->dispatch()) return json_encode(['status' => 'error', 'message' => 'sync failed']);

        return json_encode(['status' => 'ok', 'vacancies' => $this->dispatcher->pending()], JSON_UNESCAPED_UNICODE);
    }
}
