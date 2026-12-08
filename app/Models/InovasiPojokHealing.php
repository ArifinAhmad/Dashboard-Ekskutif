<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InovasiPojokHealing extends Model
{
    protected $table = 'inovasi_pojok_healing';

    protected $fillable = [
        'tahun',
        'periode',
        'jumlah_kegiatan',
        'jumlah_sasaran',
        'jk_perempuan',
        'jk_laki_laki',
        'usia_4_11',
        'usia_12_16',
        'usia_17_25',
        'usia_26_35',
        'usia_36_45',
        'usia_46_55',
        'usia_56_65',
        'skrining_depresi',
        'skrining_cemas',
        'skrining_somatik',
        'skrining_kognitif',
        'skrining_energi',
        'skrining_rbd',
        'skrining_napza',
        'skrining_psikotik',
        'skrining_ptsd',
        'skrining_gme',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'jumlah_kegiatan' => 'integer',
            'jumlah_sasaran' => 'integer',
            'jk_perempuan' => 'integer',
            'jk_laki_laki' => 'integer',
            'usia_4_11' => 'integer',
            'usia_12_16' => 'integer',
            'usia_17_25' => 'integer',
            'usia_26_35' => 'integer',
            'usia_36_45' => 'integer',
            'usia_46_55' => 'integer',
            'usia_56_65' => 'integer',
            'skrining_depresi' => 'integer',
            'skrining_cemas' => 'integer',
            'skrining_somatik' => 'integer',
            'skrining_kognitif' => 'integer',
            'skrining_energi' => 'integer',
            'skrining_rbd' => 'integer',
            'skrining_napza' => 'integer',
            'skrining_psikotik' => 'integer',
            'skrining_ptsd' => 'integer',
            'skrining_gme' => 'integer',
        ];
    }
}
