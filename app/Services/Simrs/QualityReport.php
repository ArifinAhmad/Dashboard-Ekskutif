<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class QualityReport
{
    private const REQUEST_TABLES = [
        'lab-pa' => 'permintaan_labpa',
        'lab-pk' => 'permintaan_lab',
        'lab-mb' => 'permintaan_labmb',
        'radiologi' => 'permintaan_radiologi',
    ];

    public function __construct(private ReadOnlySimrs $simrs) {}

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'pelayanan-poli' => $this->clinicDuration($from, $to),
            'pelayanan-ralan' => $this->outpatientDuration($from, $to),
            'pelayanan-apotek' => $this->pharmacyDuration($from, $to),
            'lab-pa', 'lab-pk', 'lab-mb', 'radiologi' => $this->requestDuration($report, $from, $to),
            'perkiraan-biaya-ranap' => $this->inpatientCost(),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function clinicDuration(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $source = 'SELECT r.no_rawat, d.nm_dokter AS dokter, p.nm_poli AS poli, TIMESTAMPDIFF(SECOND, TIMESTAMP(r.tgl_registrasi, r.jam_reg), MIN(TIMESTAMP(pr.tgl_perawatan, pr.jam_rawat))) / 60.0 AS durasi FROM reg_periksa r INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter INNER JOIN poliklinik p ON p.kd_poli = r.kd_poli INNER JOIN pemeriksaan_ralan pr ON pr.no_rawat = r.no_rawat WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? GROUP BY r.no_rawat, d.nm_dokter, p.nm_poli, r.tgl_registrasi, r.jam_reg';

        return $this->durationReport($source, [$from->toDateString(), $to->addDay()->toDateString()]);
    }

    private function outpatientDuration(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $source = 'SELECT r.no_rawat, d.nm_dokter AS dokter, p.nm_poli AS poli, TIMESTAMPDIFF(SECOND, TIMESTAMP(r.tgl_registrasi, r.jam_reg), TIMESTAMP(n.tanggal, n.jam)) / 60.0 AS durasi FROM reg_periksa r INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter INNER JOIN poliklinik p ON p.kd_poli = r.kd_poli INNER JOIN nota_jalan n ON n.no_rawat = r.no_rawat WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?';

        return $this->durationReport($source, [$from->toDateString(), $to->addDay()->toDateString()]);
    }

    private function pharmacyDuration(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $agg = $this->simrs->select(<<<'SQL'
            SELECT
                COUNT(*) AS total_antrian,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' THEN 1 ELSE 0 END) AS selesai_dilayani,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' THEN 1 ELSE 0 END) AS validasi_count,
                AVG(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) / 60.0 END) AS validasi_avg,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS validasi_15,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) <= 1800 THEN 1 ELSE 0 END) AS validasi_30,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) <= 3600 THEN 1 ELSE 0 END) AS validasi_60,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) > 3600 THEN 1 ELSE 0 END) AS validasi_over_60,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_perawatan, jam)) < 0 THEN 1 ELSE 0 END) AS validasi_invalid,

                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' THEN 1 ELSE 0 END) AS penyerahan_count,
                AVG(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) / 60.0 END) AS penyerahan_avg,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS penyerahan_15,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) <= 1800 THEN 1 ELSE 0 END) AS penyerahan_30,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) <= 3600 THEN 1 ELSE 0 END) AS penyerahan_60,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 3600 THEN 1 ELSE 0 END) AS penyerahan_over_60,
                SUM(CASE WHEN tgl_perawatan <> '0000-00-00' AND tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_perawatan, jam), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) < 0 THEN 1 ELSE 0 END) AS penyerahan_invalid,

                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' THEN 1 ELSE 0 END) AS pelayanan_count,
                AVG(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) / 60.0 END) AS pelayanan_avg,
                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS pelayanan_15,
                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) <= 1800 THEN 1 ELSE 0 END) AS pelayanan_30,
                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) <= 3600 THEN 1 ELSE 0 END) AS pelayanan_60,
                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) > 3600 THEN 1 ELSE 0 END) AS pelayanan_over_60,
                SUM(CASE WHEN tgl_penyerahan <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_peresepan, jam_peresepan), TIMESTAMP(tgl_penyerahan, jam_penyerahan)) < 0 THEN 1 ELSE 0 END) AS pelayanan_invalid
            FROM resep_obat
            WHERE tgl_peresepan >= ? AND tgl_peresepan < ?
                AND tgl_peresepan <> '0000-00-00'
        SQL, [$from->toDateString(), $to->addDay()->toDateString()])->first();

        return $this->aggregatedStageReport(
            $agg,
            [
                'validasi' => 'Peresepan - Validasi',
                'penyerahan' => 'Validasi - Penyerahan',
                'pelayanan' => 'Peresepan - Penyerahan',
            ],
            'pelayanan',
            false
        );
    }

    private function requestDuration(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $table = self::REQUEST_TABLES[$report];

        $agg = $this->simrs->select(
            "SELECT
                COUNT(*) AS total_antrian,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' THEN 1 ELSE 0 END) AS selesai_dilayani,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' THEN 1 ELSE 0 END) AS permintaan_sampel_count,
                AVG(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) / 60.0 END) AS permintaan_sampel_avg,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS permintaan_sampel_15,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) <= 1800 THEN 1 ELSE 0 END) AS permintaan_sampel_30,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) <= 3600 THEN 1 ELSE 0 END) AS permintaan_sampel_60,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) > 3600 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) <= 7200 THEN 1 ELSE 0 END) AS permintaan_sampel_120,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) > 7200 THEN 1 ELSE 0 END) AS permintaan_sampel_over_120,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_sampel, jam_sampel)) < 0 THEN 1 ELSE 0 END) AS permintaan_sampel_invalid,

                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' THEN 1 ELSE 0 END) AS sampel_hasil_count,
                AVG(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) / 60.0 END) AS sampel_hasil_avg,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS sampel_hasil_15,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) <= 1800 THEN 1 ELSE 0 END) AS sampel_hasil_30,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) <= 3600 THEN 1 ELSE 0 END) AS sampel_hasil_60,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) > 3600 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) <= 7200 THEN 1 ELSE 0 END) AS sampel_hasil_120,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) > 7200 THEN 1 ELSE 0 END) AS sampel_hasil_over_120,
                SUM(CASE WHEN tgl_sampel <> '0000-00-00' AND tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_sampel, jam_sampel), TIMESTAMP(tgl_hasil, jam_hasil)) < 0 THEN 1 ELSE 0 END) AS sampel_hasil_invalid,

                SUM(CASE WHEN tgl_hasil <> '0000-00-00' THEN 1 ELSE 0 END) AS permintaan_hasil_count,
                AVG(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) >= 0 THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) / 60.0 END) AS permintaan_hasil_avg,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) BETWEEN 0 AND 900 THEN 1 ELSE 0 END) AS permintaan_hasil_15,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) > 900 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) <= 1800 THEN 1 ELSE 0 END) AS permintaan_hasil_30,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) > 1800 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) <= 3600 THEN 1 ELSE 0 END) AS permintaan_hasil_60,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) > 3600 AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) <= 7200 THEN 1 ELSE 0 END) AS permintaan_hasil_120,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) > 7200 THEN 1 ELSE 0 END) AS permintaan_hasil_over_120,
                SUM(CASE WHEN tgl_hasil <> '0000-00-00' AND TIMESTAMPDIFF(SECOND, TIMESTAMP(tgl_permintaan, jam_permintaan), TIMESTAMP(tgl_hasil, jam_hasil)) < 0 THEN 1 ELSE 0 END) AS permintaan_hasil_invalid
            FROM {$table}
            WHERE tgl_permintaan >= ? AND tgl_permintaan < ?",
            [$from->toDateString(), $to->addDay()->toDateString()]
        )->first();

        return $this->aggregatedStageReport(
            $agg,
            [
                'permintaan_sampel' => 'Permintaan - Sampel',
                'sampel_hasil' => 'Sampel - Hasil',
                'permintaan_hasil' => 'Permintaan - Hasil',
            ],
            'permintaan_hasil',
            true
        );
    }

    private function durationReport(string $source, array $bindings): array
    {
        // Single grouped scan by (dokter, poli) instead of 3 full scans over the same source.
        $grouped = $this->simrs->select(
            "SELECT dokter, poli,
                COUNT(*) AS jumlah_antrian,
                SUM(CASE WHEN durasi >= 0 THEN 1 ELSE 0 END) AS valid_count,
                SUM(CASE WHEN durasi >= 0 THEN durasi ELSE 0 END) AS durasi_sum,
                SUM(CASE WHEN durasi >= 0 AND durasi <= 15 THEN 1 ELSE 0 END) AS sampai_15,
                SUM(CASE WHEN durasi > 15 AND durasi <= 30 THEN 1 ELSE 0 END) AS menit_16_30,
                SUM(CASE WHEN durasi > 30 AND durasi <= 60 THEN 1 ELSE 0 END) AS menit_31_60,
                SUM(CASE WHEN durasi > 60 THEN 1 ELSE 0 END) AS lebih_60,
                SUM(CASE WHEN durasi < 0 THEN 1 ELSE 0 END) AS data_tidak_valid
            FROM ({$source}) x
            GROUP BY dokter, poli",
            $bindings
        );

        $overall = $this->summarizeDurationGroup($grouped, 'Keseluruhan');
        $byClinic = $this->rollupDurationBy($grouped, 'poli');
        $byDoctor = $this->rollupDurationBy($grouped, 'dokter');

        $totalQueue = (int) $overall->jumlah_antrian;
        $avgDuration = round((float) $overall->rata_rata, 2);
        $within30 = (int) $overall->sampai_15 + (int) $overall->menit_16_30;

        return [
            'summary' => [
                'Jumlah Antrian' => $totalQueue,
                'Rata-rata Waktu Dilayani (Menit)' => $avgDuration,
                'Dilayani <= 30 Menit' => $within30,
            ],
            'summary_formats' => [
                'Jumlah Antrian' => 'number',
                'Rata-rata Waktu Dilayani (Menit)' => 'duration',
                'Dilayani <= 30 Menit' => 'number',
            ],
            'sections' => [
                $this->durationSection('Rekap Antrian & Durasi per Poliklinik', $byClinic),
                $this->durationSection('Rekap Antrian & Durasi per Dokter', $byDoctor),
                $this->durationSection('Ringkasan Durasi Keseluruhan', $totalQueue > 0 ? collect([$overall]) : collect()),
            ],
        ];
    }

    private function aggregatedStageReport(?object $agg, array $stages, string $primaryStage, bool $extended): array
    {
        $totalQueue = (int) ($agg->total_antrian ?? 0);
        $completed = (int) ($agg->selesai_dilayani ?? 0);
        $primaryAvg = round((float) ($agg->{"{$primaryStage}_avg"} ?? 0), 2);

        $summaryRows = collect($stages)->map(function (string $label, string $key) use ($agg, $extended): object {
            return (object) [
                'label' => $label,
                'jumlah_antrian' => (int) ($agg->{"{$key}_count"} ?? 0),
                'rata_rata' => round((float) ($agg->{"{$key}_avg"} ?? 0), 2),
                'sampai_15' => (int) ($agg->{"{$key}_15"} ?? 0),
                'menit_16_30' => (int) ($agg->{"{$key}_30"} ?? 0),
                'menit_31_60' => (int) ($agg->{"{$key}_60"} ?? 0),
                'menit_61_120' => $extended ? (int) ($agg->{"{$key}_120"} ?? 0) : 0,
                'lebih_60' => $extended ? 0 : (int) ($agg->{"{$key}_over_60"} ?? 0),
                'lebih_120' => $extended ? (int) ($agg->{"{$key}_over_120"} ?? 0) : 0,
                'data_tidak_valid' => (int) ($agg->{"{$key}_invalid"} ?? 0),
            ];
        })->values();

        $columns = [
            'label' => 'Tahapan',
            'jumlah_antrian' => 'Jumlah Antrian',
            'rata_rata' => 'Rata-rata Menit',
            'sampai_15' => '<= 15',
            'menit_16_30' => '16-30',
            'menit_31_60' => '31-60',
        ];
        $columns += $extended ? ['menit_61_120' => '61-120', 'lebih_120' => '> 120'] : ['lebih_60' => '> 60'];
        $columns['data_tidak_valid'] = 'Tidak Valid';

        $formats = collect($columns)->keys()
            ->reject(fn (string $key) => $key === 'label')
            ->mapWithKeys(fn (string $key) => [$key => $key === 'rata_rata' ? 'duration' : 'number'])
            ->all();

        return [
            'summary' => [
                'Jumlah Antrian' => $totalQueue,
                'Rata-rata Waktu Dilayani (Menit)' => $primaryAvg,
                'Selesai Dilayani' => $completed,
            ],
            'summary_formats' => [
                'Jumlah Antrian' => 'number',
                'Rata-rata Waktu Dilayani (Menit)' => 'duration',
                'Selesai Dilayani' => 'number',
            ],
            'sections' => [[
                'title' => 'Rekap Antrian & Waktu Pelayanan',
                'columns' => $columns,
                'formats' => $formats,
                'rows' => $summaryRows,
            ]],
        ];
    }

    private function inpatientCost(): array
    {
        // Scoped correlated lookups per active no_rawat avoid full-table scans over historical billing tables.
        $rows = $this->simrs->select(<<<'SQL'
            SELECT ki.no_rawat, r.no_rkm_medis, p.nm_pasien, b.nm_bangsal AS bangsal,
                CONCAT(k.kd_kamar, ' - ', b.nm_bangsal) AS kamar,
                ki.diagnosa_awal, pb.kd_penyakit, pb.tarif,
                CASE
                    WHEN ki.tgl_masuk IS NOT NULL AND ki.tgl_masuk <> '0000-00-00'
                        AND TIMESTAMP(ki.tgl_masuk, ki.jam_masuk) >= TIMESTAMP(r.tgl_registrasi, r.jam_reg)
                    THEN TIMESTAMPDIFF(SECOND, TIMESTAMP(r.tgl_registrasi, r.jam_reg), TIMESTAMP(ki.tgl_masuk, ki.jam_masuk)) / 60.0
                    ELSE NULL
                END AS waktu_dilayani,
                r.biaya_reg
                    + COALESCE((SELECT SUM(biaya) FROM periksa_lab WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(biaya) FROM periksa_radiologi WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(total) FROM detail_pemberian_obat WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(biaya_rawat) FROM rawat_inap_dr WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(biaya_rawat) FROM rawat_inap_pr WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(biaya_rawat) FROM rawat_inap_drpr WHERE no_rawat = ki.no_rawat), 0)
                    + COALESCE((SELECT SUM(ttl_biaya) FROM kamar_inap WHERE no_rawat = ki.no_rawat), 0) AS total,
                COALESCE((SELECT SUM(besar_deposit) FROM deposit WHERE no_rawat = ki.no_rawat), 0) AS deposit
            FROM kamar_inap ki
            INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat
            INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
            INNER JOIN kamar k ON k.kd_kamar = ki.kd_kamar
            INNER JOIN bangsal b ON b.kd_bangsal = k.kd_bangsal
            INNER JOIN perkiraan_biaya_ranap pb ON pb.no_rawat = ki.no_rawat
            WHERE ki.stts_pulang = '-'
            ORDER BY b.nm_bangsal, p.nm_pasien
        SQL)->map(function (object $row): object {
            $total = (float) ($row->total ?? 0);
            $tarif = (float) ($row->tarif ?? 0);
            $row->sisa_limit = $tarif - $total;
            $row->status = $tarif <= $total ? 'Tidak Aman' : 'Aman';
            $row->waktu_dilayani = $row->waktu_dilayani !== null ? round((float) $row->waktu_dilayani, 2) : null;

            return $row;
        });

        $validDurations = $rows->pluck('waktu_dilayani')->filter(fn ($value) => $value !== null && $value >= 0);
        $avgDuration = $validDurations->isNotEmpty() ? round((float) $validDurations->avg(), 2) : 0.0;

        $byWard = $rows->groupBy(fn (object $row) => (string) ($row->bangsal ?? 'Tidak diketahui'))
            ->map(function (Collection $items, string $ward): object {
                $durations = $items->pluck('waktu_dilayani')->filter(fn ($value) => $value !== null && $value >= 0);

                return (object) [
                    'label' => $ward,
                    'jumlah_antrian' => $items->count(),
                    'rata_rata' => $durations->isNotEmpty() ? round((float) $durations->avg(), 2) : 0.0,
                    'total' => round((float) $items->sum('total'), 2),
                ];
            })
            ->sortByDesc('jumlah_antrian')
            ->values();

        return [
            'summary' => [
                'Jumlah Antrian' => $rows->count(),
                'Rata-rata Waktu Dilayani (Menit)' => $avgDuration,
                'Total Estimasi Biaya' => round((float) $rows->sum('total'), 2),
            ],
            'summary_formats' => [
                'Jumlah Antrian' => 'number',
                'Rata-rata Waktu Dilayani (Menit)' => 'duration',
                'Total Estimasi Biaya' => 'currency',
            ],
            'sections' => [
                [
                    'title' => 'Rekap Antrian & Waktu Dilayani per Bangsal',
                    'columns' => [
                        'label' => 'Bangsal',
                        'jumlah_antrian' => 'Jumlah Antrian',
                        'rata_rata' => 'Rata-rata Menit',
                        'total' => 'Total Estimasi',
                    ],
                    'formats' => [
                        'jumlah_antrian' => 'number',
                        'rata_rata' => 'duration',
                        'total' => 'currency',
                    ],
                    'rows' => $byWard,
                ],
                [
                    'title' => 'Perkiraan biaya pasien rawat inap',
                    'columns' => [
                        'no_rawat' => 'No. Rawat',
                        'no_rkm_medis' => 'No. RM',
                        'nm_pasien' => 'Pasien',
                        'kamar' => 'Kamar',
                        'diagnosa_awal' => 'Diagnosa',
                        'kd_penyakit' => 'Kode Penyakit',
                        'waktu_dilayani' => 'Waktu Dilayani (Menit)',
                        'total' => 'Total Biaya',
                        'deposit' => 'Deposit',
                        'tarif' => 'Limit',
                        'sisa_limit' => 'Sisa Limit',
                        'status' => 'Status',
                    ],
                    'formats' => [
                        'waktu_dilayani' => 'duration',
                        'total' => 'currency',
                        'deposit' => 'currency',
                        'tarif' => 'currency',
                        'sisa_limit' => 'currency',
                    ],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    private function rollupDurationBy(Collection $grouped, string $key): Collection
    {
        return $grouped
            ->groupBy(fn (object $row) => (string) ($row->{$key} ?? 'Tidak diketahui'))
            ->map(fn (Collection $items, string $label) => $this->summarizeDurationGroup($items, $label))
            ->sort(fn (object $left, object $right) => $right->jumlah_antrian <=> $left->jumlah_antrian ?: $right->rata_rata <=> $left->rata_rata)
            ->values();
    }

    private function summarizeDurationGroup(Collection $items, string $label): object
    {
        $validCount = (int) $items->sum(fn (object $row) => (int) ($row->valid_count ?? 0));
        $durationSum = (float) $items->sum(fn (object $row) => (float) ($row->durasi_sum ?? 0));

        return (object) [
            'label' => $label,
            'jumlah_antrian' => (int) $items->sum(fn (object $row) => (int) ($row->jumlah_antrian ?? 0)),
            'rata_rata' => $validCount > 0 ? round($durationSum / $validCount, 2) : 0.0,
            'sampai_15' => (int) $items->sum(fn (object $row) => (int) ($row->sampai_15 ?? 0)),
            'menit_16_30' => (int) $items->sum(fn (object $row) => (int) ($row->menit_16_30 ?? 0)),
            'menit_31_60' => (int) $items->sum(fn (object $row) => (int) ($row->menit_31_60 ?? 0)),
            'lebih_60' => (int) $items->sum(fn (object $row) => (int) ($row->lebih_60 ?? 0)),
            'data_tidak_valid' => (int) $items->sum(fn (object $row) => (int) ($row->data_tidak_valid ?? 0)),
        ];
    }

    private function durationSection(string $title, Collection $rows): array
    {
        return [
            'title' => $title,
            'columns' => [
                'label' => 'Kategori',
                'jumlah_antrian' => 'Jumlah Antrian',
                'rata_rata' => 'Rata-rata Menit',
                'sampai_15' => '<= 15',
                'menit_16_30' => '16-30',
                'menit_31_60' => '31-60',
                'lebih_60' => '> 60',
                'data_tidak_valid' => 'Tidak Valid',
            ],
            'formats' => [
                'jumlah_antrian' => 'number',
                'rata_rata' => 'duration',
                'sampai_15' => 'number',
                'menit_16_30' => 'number',
                'menit_31_60' => 'number',
                'lebih_60' => 'number',
                'data_tidak_valid' => 'number',
            ],
            'rows' => $rows,
        ];
    }
}
