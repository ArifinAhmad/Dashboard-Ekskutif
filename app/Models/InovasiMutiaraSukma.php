<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InovasiMutiaraSukma extends Model
{
    protected $table = 'inovasi_mutiara_sukma';

    protected $fillable = [
        'tahun',
        'periode',
        'penggunaan_aplikasi',
        'penggunaan_pendaftaran_online',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'penggunaan_aplikasi' => 'integer',
            'penggunaan_pendaftaran_online' => 'integer',
        ];
    }
}
