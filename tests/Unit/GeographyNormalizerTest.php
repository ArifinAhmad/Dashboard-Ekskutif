<?php

namespace Tests\Unit;

use App\Services\Simrs\GeographyNormalizer;
use Tests\TestCase;

class GeographyNormalizerTest extends TestCase
{
    public function test_it_merges_ntb_synonyms_abbreviations_and_prefixes_into_canonical_regions(): void
    {
        $normalizer = new GeographyNormalizer;

        $rows = [
            (object) ['label' => 'Mataram', 'total' => 12],
            (object) ['label' => 'Kota Mataram', 'total' => 30],
            (object) ['label' => 'KOTA MATARAM', 'total' => 8],
            (object) ['label' => 'mtr', 'total' => 5],
            (object) ['label' => 'Mataram, NTB', 'total' => 3],
            (object) ['label' => 'lotim', 'total' => 14],
            (object) ['label' => 'Lombok Timur', 'total' => 40],
            (object) ['label' => 'Kab. Lombok Timur', 'total' => 11],
            (object) ['label' => 'KABUPATEN LOMBOK TIMUR', 'total' => 5],
            (object) ['label' => 'lobar', 'total' => 9],
            (object) ['label' => 'Kab. Lombok Barat', 'total' => 21],
            (object) ['label' => 'loteng', 'total' => 10],
            (object) ['label' => 'Lombok Tengah', 'total' => 15],
            (object) ['label' => 'klu', 'total' => 6],
            (object) ['label' => 'K.L.U', 'total' => 2],
            (object) ['label' => 'Lotara', 'total' => 4],
            (object) ['label' => 'Kabupaten Lombok Utara', 'total' => 8],
            (object) ['label' => 'ksb', 'total' => 7],
            (object) ['label' => 'Kab. Sumbawa Barat', 'total' => 13],
            (object) ['label' => 'Sumbawa Besar', 'total' => 10],
            (object) ['label' => 'Kab. Sumbawa', 'total' => 12],
            (object) ['label' => 'SBW', 'total' => 3],
            (object) ['label' => 'Dompu', 'total' => 8],
            (object) ['label' => 'Kab. Dompu', 'total' => 7],
            (object) ['label' => 'Kota Bima', 'total' => 11],
            (object) ['label' => 'Kodya Bima', 'total' => 4],
            (object) ['label' => 'Bima', 'total' => 9],
            (object) ['label' => 'Kab. Bima', 'total' => 6],
        ];

        $result = $normalizer->aggregate($rows)->pluck('total', 'label')->all();

        $this->assertSame([
            'Lombok Timur' => 70,
            'Kota Mataram' => 58,
            'Lombok Barat' => 30,
            'Lombok Tengah' => 25,
            'Sumbawa' => 25,
            'Lombok Utara' => 20,
            'Sumbawa Barat' => 20,
            'Bima' => 15,
            'Dompu' => 15,
            'Kota Bima' => 15,
        ], $result);
    }

    public function test_it_merges_generic_regions_with_shared_words_and_preserves_special_sentinels(): void
    {
        $normalizer = new GeographyNormalizer;

        $rows = [
            (object) ['label' => 'Denpasar', 'total' => 5],
            (object) ['label' => 'Kota Denpasar', 'total' => 10],
            (object) ['label' => 'Kab. Badung', 'total' => 4],
            (object) ['label' => 'Badung', 'total' => 6],
            (object) ['label' => 'Depok', 'total' => 2],
            (object) ['label' => 'Kota Depok', 'total' => 3],
            (object) ['label' => '-', 'total' => 2],
            (object) ['label' => '', 'total' => 1],
            (object) ['label' => 'Tidak diketahui', 'total' => 4],
            (object) ['label' => 'Luar Nusa Tenggara Barat', 'total' => 9],
            (object) ['label' => 'NTB - Kabupaten Tidak Diketahui', 'total' => 3],
        ];

        $result = $normalizer->aggregate($rows)->pluck('total', 'label')->all();

        $this->assertSame([
            'Kota Denpasar' => 15,
            'Badung' => 10,
            'Luar Nusa Tenggara Barat' => 9,
            'Tidak diketahui' => 7,
            'Kota Depok' => 5,
            'NTB - Kabupaten Tidak Diketahui' => 3,
        ], $result);
    }
}
