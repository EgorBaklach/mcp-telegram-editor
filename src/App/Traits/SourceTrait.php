<?php namespace App\Traits;

use App\Enums\SourceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

/**
 * @method static Builder<Model> query()
 */
trait SourceTrait
{
    public static function pending(int $limit): array
    {
        $model = static::query()->getModel();

        $cursor = $model
            ->newQuery()
            ->toBase()
            ->select(array_values(array_diff($model->getFillable(), $model->getHidden())))
            ->where('status', SourceStatus::pending->value)
            ->orderBy('created_at')
            ->limit($limit)
            ->cursor();

        return iterator_to_array($cursor, false);
    }

    public static function pendingCount(): int
    {
        return static::query()
            ->toBase()
            ->where('status', SourceStatus::pending->value)
            ->count();
    }

    public static function mark(int|string $id, SourceStatus $status): bool
    {
        return (bool) static::query()->whereKey($id)->update(['status' => $status->value]);
    }
}
