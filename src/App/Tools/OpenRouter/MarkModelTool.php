<?php namespace App\Tools\OpenRouter;

use App\Enums\SourceStatus;
use App\Models\OpenRouterModel;
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;

final class MarkModelTool
{
    public function __construct(private readonly Capsule $capsule) {}

    public function mark(string $modelId, string $status = 'published'): string
    {
        if(!$modelId) throw new InvalidArgumentException('$modelId must not be empty');

        return OpenRouterModel::mark($modelId, SourceStatus::from($status)) ? 'success' : 'not found';
    }
}
