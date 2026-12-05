<?php namespace App\Models;

use App\Enums\SourceStatus;
use App\Traits\SourceTrait;
use Illuminate\Database\Eloquent\Model;

class OpenRouterModel extends Model
{
    use SourceTrait;

    public $incrementing = false;

    protected $table = 'openrouter_models';

    protected $primaryKey = 'model_id';

    protected $keyType = 'string';

    protected $fillable = [
        'model_id',
        'name',
        'accessible',
        'context_length',
        'modality',
        'status',
        'released_at'
    ];

    protected $hidden = [
        'status'
    ];

    protected $casts = [
        'status' => SourceStatus::class,
        'released_at' => 'datetime'
    ];
}
