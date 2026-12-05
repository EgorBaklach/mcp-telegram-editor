<?php namespace App\Tools\FL;

use App\Enums\SourceStatus;
use App\Models\FLOrder;
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;

final class MarkOrderTool
{
    public function __construct(private readonly Capsule $capsule) {}

    public function mark(int $projectId, string $status = 'published'): string
    {
        if($projectId <= 0) throw new InvalidArgumentException('$projectId must be a positive integer');

        return FLOrder::mark($projectId, SourceStatus::from($status)) ? 'success' : 'not found';
    }
}
