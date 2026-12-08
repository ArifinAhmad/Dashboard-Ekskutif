<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InovasiSiDoireg extends Model
{
    protected $table = 'inovasi_si_doireg';

    protected $fillable = [
        'tahun',
        'periode',
        'total_produk_hukum',
        'total_pengakses',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'total_produk_hukum' => 'integer',
            'total_pengakses' => 'integer',
        ];
    }
}
