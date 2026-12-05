<?php namespace App\Models;

use App\Enums\SourceStatus;
use App\Traits\SourceTrait;
use Illuminate\Database\Eloquent\Model;

class FLOrder extends Model
{
    use SourceTrait;

    public $incrementing = false;

    protected $table = 'fl_orders';

    protected $primaryKey = 'project_id';

    protected $fillable = [
        'project_id', 
        'hash', 
        'title', 
        'link', 
        'budget', 
        'description', 
        'status'
    ];

    protected $hidden = [
        'hash', 
        'status'
    ];

    protected $casts = [
        'project_id' => 'integer', 
        'status' => SourceStatus::class
    ];
}
