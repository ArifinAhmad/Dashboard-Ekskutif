<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class NationalQualityIndicator extends Model
{
    protected $fillable = [
        'period',
        'code',
        'name',
        'numerator',
        'denominator',
        'target',
        'target_direction',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['achievement', 'target_met'];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'numerator' => 'integer',
            'denominator' => 'integer',
            'target' => 'decimal:2',
        ];
    }

    protected function achievement(): Attribute
    {
        return Attribute::get(fn () => $this->denominator > 0 ? round($this->numerator / $this->denominator * 100, 2) : 0.0);
    }

    protected function targetMet(): Attribute
    {
        return Attribute::get(fn () => $this->target_direction === 'maximum'
            ? $this->achievement <= (float) $this->target
            : $this->achievement >= (float) $this->target);
    }
}
