<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class CommunitySatisfactionSurvey extends Model
{
    protected $fillable = [
        'year',
        'quarter',
        'achievement_100',
        'respondents',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['achievement_4', 'period_label'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'quarter' => 'integer',
            'achievement_100' => 'decimal:2',
            'respondents' => 'integer',
        ];
    }

    protected function achievement4(): Attribute
    {
        return Attribute::get(fn () => round((float) $this->achievement_100 / 25, 2));
    }

    protected function periodLabel(): Attribute
    {
        return Attribute::get(fn () => 'Triwulan '.$this->quarter);
    }
}
