<?php namespace App\Models;

use App\Enums\SourceStatus;
use App\Traits\SourceTrait;
use Illuminate\Database\Eloquent\Model;

class HHVacancy extends Model
{
    use SourceTrait;

    public $incrementing = false;

    protected $table = 'hh_vacancies';

    protected $primaryKey = 'vacancy_id';

    protected $fillable = [
        'vacancy_id',
        'hash',
        'title',
        'company',
        'address',
        'schedule',
        'link',
        'salary',
        'description',
        'status'
    ];

    protected $hidden = [
        'hash',
        'status'
    ];

    protected $casts = [
        'vacancy_id' => 'integer',
        'status' => SourceStatus::class
    ];
}
