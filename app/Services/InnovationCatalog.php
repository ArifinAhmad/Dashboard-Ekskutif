<?php

namespace App\Services;

use App\Models\InovasiLaporBudir;
use App\Models\InovasiMutiaraSukma;
use App\Models\InovasiPgts;
use App\Models\InovasiPojokHealing;
use App\Models\InovasiSiDoireg;
use Illuminate\Database\Eloquent\Model;

class InnovationCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return [
            'pojok-healing' => [
                'slug' => 'pojok-healing',
                'menuLabel' => 'Inovasi Pojok Healing',
                'title' => 'Inovasi Pojok Healing',
                'subtitle' => 'Input & rekapitulasi capaian kegiatan, sasaran, distribusi jenis kelamin, kelompok usia, serta hasil skrining kesehatan jiwa.',
                'table' => 'inovasi_pojok_healing',
                'model' => InovasiPojokHealing::class,
                'nullableFields' => [],
                'numericFields' => [
                    'jumlah_kegiatan', 'jumlah_sasaran',
                    'jk_perempuan', 'jk_laki_laki',
                    'usia_4_11', 'usia_12_16', 'usia_17_25', 'usia_26_35', 'usia_36_45', 'usia_46_55', 'usia_56_65',
                    'skrining_depresi', 'skrining_cemas', 'skrining_somatik', 'skrining_kognitif', 'skrining_energi',
                    'skrining_rbd', 'skrining_napza', 'skrining_psikotik', 'skrining_ptsd', 'skrining_gme',
                ],
                'columns' => [
                    'tahun' => 'Tahun',
                    'periode' => 'Keterangan Periode',
                    'jumlah_kegiatan' => 'Jumlah Kegiatan',
                    'jumlah_sasaran' => 'Jumlah Sasaran',
                    'jk_perempuan' => 'Perempuan',
                    'jk_laki_laki' => 'Laki-Laki',
                    'usia_4_11' => 'Usia 4-11 Thn',
                    'usia_12_16' => 'Usia 12-16 Thn',
                    'usia_17_25' => 'Usia 17-25 Thn',
                    'usia_26_35' => 'Usia 26-35 Thn',
                    'usia_36_45' => 'Usia 36-45 Thn',
                    'usia_46_55' => 'Usia 46-55 Thn',
                    'usia_56_65' => 'Usia 56-65 Thn',
                    'skrining_depresi' => 'Skrining Depresi',
                    'skrining_cemas' => 'Skrining Cemas',
                    'skrining_somatik' => 'Skrining Somatik',
                    'skrining_kognitif' => 'Skrining Kognitif',
                    'skrining_energi' => 'Skrining Energi',
                    'skrining_rbd' => 'Skrining RBD',
                    'skrining_napza' => 'Skrining Napza',
                    'skrining_psikotik' => 'Skrining Psikotik',
                    'skrining_ptsd' => 'Skrining PTSD',
                    'skrining_gme' => 'Skrining GME',
                ],
            ],
            'pgts' => [
                'slug' => 'pgts',
                'menuLabel' => 'Psikolog Goes To School (PGTS)',
                'title' => 'Psikolog Goes To School (PGTS)',
                'subtitle' => 'Input & rekapitulasi jumlah sekolah yang diberikan layanan dan total siswa yang dilayani dalam program PGTS.',
                'table' => 'inovasi_pgts',
                'model' => InovasiPgts::class,
                'nullableFields' => ['jumlah_sekolah'],
                'numericFields' => ['jumlah_sekolah', 'total_siswa'],
                'columns' => [
                    'tahun' => 'Tahun',
                    'periode' => 'Keterangan Periode',
                    'jumlah_sekolah' => 'Jumlah Sekolah yang Diberikan Layanan',
                    'total_siswa' => 'Total Siswa yang Dilayani',
                ],
            ],
            'mutiara-sukma' => [
                'slug' => 'mutiara-sukma',
                'menuLabel' => 'Aplikasi Mutiara Sukma',
                'title' => 'Aplikasi Mutiara Sukma',
                'subtitle' => 'Input & rekapitulasi jumlah penggunaan Aplikasi Mutiara Sukma serta fitur Pendaftaran Online.',
                'table' => 'inovasi_mutiara_sukma',
                'model' => InovasiMutiaraSukma::class,
                'nullableFields' => [],
                'numericFields' => ['penggunaan_aplikasi', 'penggunaan_pendaftaran_online'],
                'columns' => [
                    'tahun' => 'Tahun',
                    'periode' => 'Keterangan Periode',
                    'penggunaan_aplikasi' => 'Penggunaan Aplikasi Mutiara Sukma',
                    'penggunaan_pendaftaran_online' => 'Penggunaan Fitur Pendaftaran Online',
                ],
            ],
            'lapor-budir' => [
                'slug' => 'lapor-budir',
                'menuLabel' => 'Fitur Lapor Budir Mutiara Sukma',
                'title' => 'Fitur Lapor Budir Mutiara Sukma',
                'subtitle' => 'Input & rekapitulasi capaian penggunaan Fitur Lapor Budir pada Aplikasi Mutiara Sukma.',
                'table' => 'inovasi_lapor_budir',
                'model' => InovasiLaporBudir::class,
                'nullableFields' => [],
                'numericFields' => ['penggunaan_lapor_budir'],
                'columns' => [
                    'tahun' => 'Tahun',
                    'periode' => 'Keterangan Periode',
                    'penggunaan_lapor_budir' => 'Penggunaan Fitur Lapor Budir',
                ],
            ],
            'si-doireg' => [
                'slug' => 'si-doireg',
                'menuLabel' => 'SI DOIREG',
                'title' => 'SI DOIREG',
                'subtitle' => 'Input & rekapitulasi total produk hukum dan total pengakses pada Sistem Informasi Dokumentasi & Regulasi (SI DOIREG).',
                'table' => 'inovasi_si_doireg',
                'model' => InovasiSiDoireg::class,
                'nullableFields' => [],
                'numericFields' => ['total_produk_hukum', 'total_pengakses'],
                'columns' => [
                    'tahun' => 'Tahun',
                    'periode' => 'Keterangan Periode',
                    'total_produk_hukum' => 'Total Produk Hukum',
                    'total_pengakses' => 'Total Pengakses',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findOrFail(string $type): array
    {
        $catalog = $this->all();
        abort_unless(isset($catalog[$type]), 404);

        return $catalog[$type];
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(string $type): string
    {
        return $this->findOrFail($type)['model'];
    }
}
