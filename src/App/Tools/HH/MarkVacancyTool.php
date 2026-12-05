<?php namespace App\Tools\HH;

use App\Enums\SourceStatus;
use App\Models\HHVacancy;
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;

final class MarkVacancyTool
{
    public function __construct(private readonly Capsule $capsule) {}

    public function mark(int $vacancyId, string $status = 'published'): string
    {
        if($vacancyId <= 0) throw new InvalidArgumentException('$vacancyId must be a positive integer');

        return HHVacancy::mark($vacancyId, SourceStatus::from($status)) ? 'success' : 'not found';
    }
}
