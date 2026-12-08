<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InovasiPgts extends Model
{
    protected $table = 'inovasi_pgts';

    protected $fillable = [
        'tahun',
        'periode',
        'jumlah_sekolah',
        'total_siswa',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'jumlah_sekolah' => 'integer',
            'total_siswa' => 'integer',
        ];
    }
}
