<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InovasiLaporBudir extends Model
{
    protected $table = 'inovasi_lapor_budir';

    protected $fillable = [
        'tahun',
        'periode',
        'penggunaan_lapor_budir',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'penggunaan_lapor_budir' => 'integer',
        ];
    }
}
