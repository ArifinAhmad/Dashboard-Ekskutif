<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardMonthlyTarget extends Model
{
    protected $fillable = ['month', 'ralan_target', 'ranap_target', 'igd_target'];

    protected function casts(): array
    {
        return [
            'ralan_target' => 'integer',
            'ranap_target' => 'integer',
            'igd_target' => 'integer',
        ];
    }
}
