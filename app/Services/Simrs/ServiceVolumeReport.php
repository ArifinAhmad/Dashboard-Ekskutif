<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ServiceVolumeReport
{
    private GeographyNormalizer $geography;

    public function __construct(private ReadOnlySimrs $simrs, ?GeographyNormalizer $geography = null)
    {
        $this->geography = $geography ?? new GeographyNormalizer;
    }

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'rawat-jalan' => $this->registration($from, $to, '<>'),
            'igd' => $this->registration($from, $to, '='),
            'rawat-inap' => $this->inpatient($from, $to),
            'laboratorium' => $this->ancillary($from, $to, 'periksa_lab', 'jns_perawatan_lab'),
            'radiologi' => $this->ancillary($from, $to, 'periksa_radiologi', 'jns_perawatan_radiologi'),
            default => ['summary' => [], 'rows' => []],
        };
    }

    private function registration(CarbonImmutable $from, CarbonImmutable $to, string $operator): array
    {
        $igdCode = config('simrs.igd_code');
        $fromDate = $from->toDateString();
        $toDate = $to->addDay()->toDateString();
        $noRawatFrom = $from->subDays(30)->format('Y/m/d').'/';
        $noRawatTo = $to->addDays(31)->format('Y/m/d').'/';

        if ($operator === '<>') {
            return $this->outpatientRegistration($from, $to, $igdCode, $fromDate, $toDate, $noRawatFrom, $noRawatTo);
        }

        $dates = [$igdCode, $fromDate, $toDate];
        $where = 'r.kd_poli = ? AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?';
        $daily = $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, '%d-%m-%Y') AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r WHERE r.no_rawat >= ? AND r.no_rawat < ? AND {$where} GROUP BY r.tgl_registrasi ORDER BY r.tgl_registrasi", [$noRawatFrom, $noRawatTo, ...$dates]);
        $status = $this->simrs->select("SELECT CASE WHEN r.stts = 'Batal' THEN 'Batal' WHEN r.stts = 'Dirujuk' THEN 'Dirujuk' WHEN r.stts = 'Meninggal' THEN 'Meninggal' WHEN r.stts = 'Pulang Paksa' THEN 'Pulang Paksa' WHEN r.stts IN ('Belum','Sudah','Berkas Diterima','Dirawat') THEN 'Terlayani' ELSE r.stts END AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r WHERE r.no_rawat >= ? AND r.no_rawat < ? AND {$where} GROUP BY label ORDER BY total DESC", [$noRawatFrom, $noRawatTo, ...$dates]);
        $total = (int) $daily->sum('total');
        $payer = $this->simrs->select("SELECT p.png_jawab AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r INNER JOIN penjab p ON p.kd_pj = r.kd_pj WHERE r.no_rawat >= ? AND r.no_rawat < ? AND {$where} GROUP BY p.kd_pj, p.png_jawab ORDER BY total DESC", [$noRawatFrom, $noRawatTo, ...$dates]);
        $doctor = $this->simrs->select("SELECT d.nm_dokter AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter WHERE r.no_rawat >= ? AND r.no_rawat < ? AND {$where} GROUP BY d.kd_dokter, d.nm_dokter ORDER BY total DESC", [$noRawatFrom, $noRawatTo, ...$dates]);

        return $this->emergencyRegistration($dates, $where, $payer, $doctor, $daily, $status, $total);
    }

    private function emergencyRegistration(array $dates, string $where, $payer, $doctor, $daily, $status, int $total): array
    {
        $referrers = $this->referrerCategories($where, $dates);
        $monthly = $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, '%m-%Y') AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r WHERE {$where} GROUP BY DATE_FORMAT(r.tgl_registrasi, '%Y-%m'), DATE_FORMAT(r.tgl_registrasi, '%m-%Y') ORDER BY DATE_FORMAT(r.tgl_registrasi, '%Y-%m')", $dates);
        $newDaily = $this->registrationTrend($where, $dates, 'Baru', 'day');
        $newMonthly = $this->registrationTrend($where, $dates, 'Baru', 'month');
        $oldDaily = $this->registrationTrend($where, $dates, 'Lama', 'day');
        $oldMonthly = $this->registrationTrend($where, $dates, 'Lama', 'month');

        return [
            'summary' => [
                'Total kunjungan' => $total,
                'Pasien rujukan' => (int) collect($referrers)->sum('total'),
                'Pasien baru' => (int) collect($newDaily)->sum('total'),
                'Pasien lama' => (int) collect($oldDaily)->sum('total'),
            ],
            'sections' => [
                $this->section('Pelayanan Per Cara Bayar', $payer),
                $this->section('Pelayanan Per Dokter', $doctor),
                $this->section('Pelayanan Per Perujuk', $referrers),
                $this->section('Pelayanan Per Tanggal', $daily),
                $this->section('Pelayanan Per Minggu', $this->weeklyFromDaily($daily)),
                $this->section('Pelayanan Per Bulan', $monthly),
                $this->section('Pasien Baru Per Tanggal', $newDaily),
                $this->section('Pasien Baru Per Bulan', $newMonthly),
                $this->section('Pasien Lama Per Tanggal', $oldDaily),
                $this->section('Pasien Lama Per Bulan', $oldMonthly),
                $this->section('Status Pelayanan Pasien', $status),
            ],
        ];
    }

    private function registrationTrend(string $where, array $dates, string $registrationStatus, string $period)
    {
        $format = $period === 'day' ? '%d-%m-%Y' : '%m-%Y';
        $group = $period === 'day' ? 'DATE(r.tgl_registrasi)' : "DATE_FORMAT(r.tgl_registrasi, '%Y-%m')";

        return $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, '{$format}') AS label, COUNT(r.no_rawat) AS total FROM reg_periksa r WHERE {$where} AND r.stts_daftar = ? GROUP BY {$group}, DATE_FORMAT(r.tgl_registrasi, '{$format}') ORDER BY {$group}", [...$dates, $registrationStatus]);
    }

    private function referrerCategories(string $where, array $dates)
    {
        $category = <<<'SQL'
            CASE
                WHEN rm.no_rawat IS NULL THEN 'Datang Sendiri'
                WHEN LOWER(TRIM(COALESCE(rm.perujuk, ''))) REGEXP '(^|[^a-z])(rumah[[:space:]]*sakit|rumkit|rsud|rsup|rsi|rsia|rs)([^a-z]|$)' THEN 'Rumah Sakit'
                WHEN LOWER(TRIM(COALESCE(rm.perujuk, ''))) REGEXP '(^|[^a-z])(dokter|drg|dr|praktek|praktik|klinik[[:space:]]*pribadi)([^a-z]|$)' THEN 'Dokter Praktek'
                WHEN LOWER(TRIM(COALESCE(rm.perujuk, ''))) REGEXP '(^|[^a-z])(klinik)([^a-z]|$)' THEN 'Klinik'
                WHEN LOWER(TRIM(COALESCE(rm.perujuk, ''))) REGEXP '(^|[^a-z])(puskesmas|pustu|pkm|kota[[:space:]]*mataram|mataram|lombok[[:space:]]*barat|lobar|lombok[[:space:]]*tengah|loteng|lombok[[:space:]]*timur|lotim|lombok[[:space:]]*utara|klu|sumbawa[[:space:]]*barat|ksb|sumbawa|dompu|kota[[:space:]]*bima|bima)([^a-z]|$)' THEN 'Puskesmas'
                ELSE 'Lainnya'
            END
        SQL;

        return $this->simrs->select("SELECT {$category} AS label, COUNT(DISTINCT r.no_rawat) AS total FROM reg_periksa r LEFT JOIN rujuk_masuk rm ON rm.no_rawat = r.no_rawat WHERE {$where} GROUP BY label ORDER BY total DESC, label", $dates);
    }

    private function outpatientRegistration(CarbonImmutable $from, CarbonImmutable $to, string $igdCode, string $fromDate, string $toDate, string $noRawatFrom, string $noRawatTo): array
    {
        $pkWhere = 'r.no_rawat >= ? AND r.no_rawat < ? AND r.kd_poli <> ? AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?';
        $pkDates = [$noRawatFrom, $noRawatTo, $igdCode, $fromDate, $toDate];
        $dates = [$igdCode, $fromDate, $toDate];

        // 1 scan gabungan reg_periksa menggantikan 7 scan terpisah (daily, monthly, status, dokter-poli, baru-lama-poli, cara-bayar-poli, cara-bayar/dokter/poli)
        $visitRows = collect($this->simrs->select(
            "SELECT DATE_FORMAT(r.tgl_registrasi, '%Y-%m-%d') AS tgl,
                DATE_FORMAT(r.tgl_registrasi, '%d-%m-%Y') AS tgl_label,
                CASE WHEN r.stts = 'Batal' THEN 'Batal' WHEN r.stts = 'Dirujuk' THEN 'Dirujuk' WHEN r.stts = 'Meninggal' THEN 'Meninggal' WHEN r.stts = 'Pulang Paksa' THEN 'Pulang Paksa' WHEN r.stts IN ('Belum','Sudah','Berkas Diterima','Dirawat') THEN 'Terlayani' ELSE r.stts END AS stts_group,
                p.nm_poli AS poli,
                d.nm_dokter AS dokter,
                pj.png_jawab AS cara_bayar,
                SUM(r.status_poli = 'Baru') AS baru,
                SUM(r.status_poli = 'Lama') AS lama,
                COUNT(*) AS total
             FROM reg_periksa r
             INNER JOIN poliklinik p ON p.kd_poli = r.kd_poli
             INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter
             INNER JOIN penjab pj ON pj.kd_pj = r.kd_pj
             WHERE {$pkWhere}
             GROUP BY tgl, tgl_label, stts_group, p.kd_poli, p.nm_poli, d.kd_dokter, d.nm_dokter, pj.kd_pj, pj.png_jawab",
            $pkDates
        ));

        $daily = $visitRows
            ->groupBy('tgl')
            ->sortKeys()
            ->map(fn ($items) => (object) [
                'label' => (string) ($items->first()->tgl_label ?? ''),
                'total' => (int) $items->sum('total'),
            ])
            ->values();
        $total = (int) $daily->sum('total');
        $monthly = $this->monthlyFromDaily($daily);
        $status = $visitRows
            ->groupBy(fn ($row) => (string) ($row->stts_group ?? '-'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->sortByDesc('total')
            ->values();
        $doctorClinic = $visitRows
            ->groupBy(fn ($row) => ((string) ($row->poli ?? '')).'|'.((string) ($row->dokter ?? '')))
            ->map(fn ($items) => (object) [
                'poli' => (string) ($items->first()->poli ?? ''),
                'dokter' => (string) ($items->first()->dokter ?? ''),
                'total' => (int) $items->sum('total'),
            ])
            ->sortBy([['poli', 'asc'], ['total', 'desc']])
            ->values();
        $patientTypeClinic = $visitRows
            ->groupBy(fn ($row) => (string) ($row->poli ?? ''))
            ->map(fn ($items, string $poli) => (object) [
                'poli' => $poli,
                'baru' => (int) $items->sum('baru'),
                'lama' => (int) $items->sum('lama'),
                'total' => (int) $items->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();
        $payerClinic = $visitRows
            ->groupBy(fn ($row) => ((string) ($row->cara_bayar ?? '')).'|'.((string) ($row->poli ?? '')))
            ->map(fn ($items) => (object) [
                'cara_bayar' => (string) ($items->first()->cara_bayar ?? ''),
                'poli' => (string) ($items->first()->poli ?? ''),
                'total' => (int) $items->sum('total'),
            ])
            ->sortBy([['cara_bayar', 'asc'], ['total', 'desc']])
            ->values();

        $payer = $this->rollupFromDetail($payerClinic, 'cara_bayar');
        $doctor = $this->rollupFromDetail($doctorClinic, 'dokter');
        $clinic = $this->rollupFromDetail($patientTypeClinic, 'poli');

        $referrers = $this->referrerCategories($pkWhere, $pkDates);
        $topDiseases = $this->simrs->select("SELECT CONCAT(dp.kd_penyakit, ' - ', COALESCE(py.nm_penyakit, '')) AS label, COUNT(*) AS total FROM reg_periksa r INNER JOIN diagnosa_pasien dp ON dp.no_rawat = r.no_rawat AND dp.status = 'Ralan' AND dp.prioritas = 1 INNER JOIN penyakit py ON py.kd_penyakit = dp.kd_penyakit WHERE {$pkWhere} AND r.status_lanjut = 'Ralan' GROUP BY dp.kd_penyakit, py.nm_penyakit ORDER BY total DESC, dp.kd_penyakit LIMIT 10", $pkDates);
        $topProcedures = $this->simrs->select("SELECT CONCAT(pp.kode, ' - ', COALESCE(i.deskripsi_panjang, '')) AS label, COUNT(*) AS total FROM reg_periksa r INNER JOIN prosedur_pasien pp ON pp.no_rawat = r.no_rawat AND pp.status = 'Ralan' INNER JOIN icd9 i ON i.kode = pp.kode WHERE {$pkWhere} AND r.status_lanjut = 'Ralan' GROUP BY pp.kode, i.deskripsi_panjang ORDER BY total DESC, pp.kode LIMIT 10", $pkDates);
        $billingBindings = [$fromDate, $toDate, ...$pkDates];
        $topBillingActions = $this->simrs->select("SELECT billing.label, SUM(billing.total) AS total FROM (SELECT CONCAT(j.kd_jenis_prw, ' - ', j.nm_perawatan) AS label, COUNT(*) AS total FROM reg_periksa r INNER JOIN rawat_jl_dr x ON x.no_rawat = r.no_rawat AND x.tgl_perawatan >= ? AND x.tgl_perawatan < ? INNER JOIN jns_perawatan j ON j.kd_jenis_prw = x.kd_jenis_prw WHERE {$pkWhere} AND r.status_lanjut = 'Ralan' GROUP BY j.kd_jenis_prw, j.nm_perawatan UNION ALL SELECT CONCAT(j.kd_jenis_prw, ' - ', j.nm_perawatan), COUNT(*) FROM reg_periksa r INNER JOIN rawat_jl_pr x ON x.no_rawat = r.no_rawat AND x.tgl_perawatan >= ? AND x.tgl_perawatan < ? INNER JOIN jns_perawatan j ON j.kd_jenis_prw = x.kd_jenis_prw WHERE {$pkWhere} AND r.status_lanjut = 'Ralan' GROUP BY j.kd_jenis_prw, j.nm_perawatan UNION ALL SELECT CONCAT(j.kd_jenis_prw, ' - ', j.nm_perawatan), COUNT(*) FROM reg_periksa r INNER JOIN rawat_jl_drpr x ON x.no_rawat = r.no_rawat AND x.tgl_perawatan >= ? AND x.tgl_perawatan < ? INNER JOIN jns_perawatan j ON j.kd_jenis_prw = x.kd_jenis_prw WHERE {$pkWhere} AND r.status_lanjut = 'Ralan' GROUP BY j.kd_jenis_prw, j.nm_perawatan) billing GROUP BY billing.label ORDER BY total DESC, billing.label LIMIT 10", [...$billingBindings, ...$billingBindings, ...$billingBindings]);
        $estimatedRevenue = $this->generalOutpatientRevenue($fromDate, $toDate);
        [$genderClinic, $demographics] = $this->outpatientDemographicsConsolidated($pkWhere, $pkDates);
        $mobileJkn = $this->outpatientMobileJkn($from, $to, $dates, $pkDates, $noRawatFrom, $noRawatTo, $total);
        $patientTypeTotals = collect($patientTypeClinic);
        $genderTotals = collect($genderClinic);

        return [
            'summary' => [
                'Total kunjungan' => $total,
                'Pasien rujukan' => (int) collect($referrers)->sum('total'),
                'Pasien baru' => (int) $patientTypeTotals->sum('baru'),
                'Pasien lama' => (int) $patientTypeTotals->sum('lama'),
                'Pasien laki-laki' => (int) $genderTotals->sum('laki_laki'),
                'Pasien perempuan' => (int) $genderTotals->sum('perempuan'),
                'Estimasi pendapatan pasien umum' => (float) $estimatedRevenue->sum('total'),
            ],
            'mjkn' => $mobileJkn['summary'],
            'sections' => [
                $this->section('Pelayanan Per Cara Bayar', $payer),
                $this->section('Pelayanan Per Dokter', $doctor),
                $this->section('Pelayanan Per Poli', $clinic),
                $this->section('Pelayanan Per Perujuk', $referrers),
                $this->section('Pelayanan Per Tanggal', $daily),
                $this->section('Pelayanan Per Minggu', $this->weeklyFromDaily($daily)),
                $this->section('Pelayanan Per Bulan', $monthly),
                $this->detailSection('Pelayanan Per Dokter Poli', ['poli' => 'Poliklinik', 'dokter' => 'Dokter', 'total' => 'Jumlah'], $doctorClinic),
                $this->detailSection('Pelayanan Pasien Baru & Lama Per Poli', ['poli' => 'Poliklinik', 'baru' => 'Baru', 'lama' => 'Lama', 'total' => 'Jumlah'], $patientTypeClinic),
                $this->detailSection('Pelayanan Pasien Laki & Perempuan Per Poli', ['poli' => 'Poliklinik', 'laki_laki' => 'Laki-laki', 'perempuan' => 'Perempuan', 'total' => 'Jumlah'], $genderClinic),
                $this->detailSection('Pelayanan Per Cara Bayar Per Poli', ['cara_bayar' => 'Cara Bayar', 'poli' => 'Poliklinik', 'total' => 'Jumlah'], $payerClinic),
                $this->section('Status Pelayanan Pasien', $status),
                $this->section('10 Penyakit Terbanyak Rawat Jalan', $topDiseases),
                $this->section('10 Prosedur ICD-9 Terbanyak Rawat Jalan', $topProcedures),
                $this->section('10 Tindakan Billing Terbanyak Rawat Jalan', $topBillingActions),
                $this->detailSection('Estimasi Pendapatan Rawat Jalan Pasien Umum', ['komponen' => 'Komponen Pemeriksaan', 'total' => 'Estimasi Pendapatan'], $estimatedRevenue),
                ...$demographics,
                ...$mobileJkn['sections'],
            ],
        ];
    }

    private function outpatientMobileJkn(CarbonImmutable $from, CarbonImmutable $to, array $dates, array $pkDates, string $noRawatFrom, string $noRawatTo, int $outpatientTotal): array
    {
        $bookingDates = [$dates[1], $dates[2]];
        $mjknFrom = $from->subDays(30)->toDateString();
        $mjknTo = $to->addDays(31)->toDateString();

        try {
            $bookings = $this->simrs->select(
                "SELECT COALESCE(NULLIF(TRIM(p.nm_poli), ''), NULLIF(TRIM(m.kodepoli), ''), 'Tidak diketahui') AS poli,
                    COALESCE(NULLIF(TRIM(m.status), ''), 'Belum') AS status,
                    COALESCE(NULLIF(TRIM(m.jeniskunjungan), ''), 'Tidak diketahui') AS jenis_kunjungan,
                    COUNT(*) AS total
                FROM referensi_mobilejkn_bpjs m
                LEFT JOIN reg_periksa r ON r.no_rawat = m.no_rawat
                LEFT JOIN poliklinik p ON p.kd_poli = r.kd_poli
                WHERE m.tanggalperiksa >= ? AND m.tanggalperiksa < ?
                GROUP BY poli, status, jenis_kunjungan",
                $bookingDates
            );
        } catch (\Throwable) {
            $bookings = collect();
        }

        try {
            $taskRows = $this->simrs->select(
                'SELECT CAST(t.taskid AS CHAR) AS task_id,
                    COUNT(*) AS total,
                    SUM(CASE WHEN m.no_rawat IS NOT NULL THEN 1 ELSE 0 END) AS mjkn,
                    SUM(CASE WHEN m.no_rawat IS NULL THEN 1 ELSE 0 END) AS non_mjkn
                FROM reg_periksa r
                INNER JOIN referensi_mobilejkn_bpjs_taskid t
                    ON t.no_rawat = r.no_rawat AND t.no_rawat >= ? AND t.no_rawat < ?
                LEFT JOIN (
                    SELECT DISTINCT no_rawat
                    FROM referensi_mobilejkn_bpjs
                    WHERE tanggalperiksa >= ? AND tanggalperiksa < ?
                      AND no_rawat IS NOT NULL AND no_rawat <> \'\'
                ) m ON m.no_rawat = r.no_rawat
                WHERE r.no_rawat >= ? AND r.no_rawat < ?
                  AND r.kd_poli <> ? AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY t.taskid
                ORDER BY CAST(t.taskid AS UNSIGNED)',
                [$noRawatFrom, $noRawatTo, $mjknFrom, $mjknTo, ...$pkDates]
            );
        } catch (\Throwable) {
            $taskRows = collect();
        }

        $bookings = collect($bookings);
        $totalBooking = (int) $bookings->sum('total');
        $checkin = (int) $bookings->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Checkin') === 0)->sum('total');
        $belum = (int) $bookings->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Belum') === 0)->sum('total');
        $batal = (int) $bookings->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Batal') === 0)->sum('total');
        $onsite = max(0, $outpatientTotal - $checkin);
        $adoptionRate = $outpatientTotal > 0 ? round(($checkin / $outpatientTotal) * 100, 1) : 0.0;

        $statusRows = collect([
            (object) ['label' => 'MJKN Check-in', 'total' => $checkin],
            (object) ['label' => 'MJKN Belum Check-in', 'total' => $belum],
            (object) ['label' => 'MJKN Batal', 'total' => $batal],
            (object) ['label' => 'Non-MJKN / Onsite', 'total' => $onsite],
        ])->filter(fn (object $row) => $row->total > 0)->values();

        $visitTypeRows = $bookings
            ->groupBy(fn ($row) => (string) ($row->jenis_kunjungan ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->sortByDesc('total')
            ->values();

        $byPoli = $bookings
            ->groupBy(fn ($row) => (string) ($row->poli ?? 'Tidak diketahui'))
            ->map(function ($items, string $poli): object {
                $poliCheckin = (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Checkin') === 0)->sum('total');
                $poliBelum = (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Belum') === 0)->sum('total');
                $poliBatal = (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Batal') === 0)->sum('total');

                return (object) [
                    'poli' => $poli,
                    'checkin' => $poliCheckin,
                    'belum' => $poliBelum,
                    'batal' => $poliBatal,
                    'total' => (int) $items->sum('total'),
                ];
            })
            ->sortByDesc('total')
            ->values();

        $taskLabels = [
            '1' => 'Task ID 1 - Mulai Tunggu Admisi',
            '2' => 'Task ID 2 - Mulai Layan Admisi',
            '3' => 'Task ID 3 - Mulai Tunggu Poli',
            '4' => 'Task ID 4 - Mulai Layan Poli',
            '5' => 'Task ID 5 - Selesai Poli / Tunggu Farmasi',
            '6' => 'Task ID 6 - Mulai Layan Farmasi',
            '7' => 'Task ID 7 - Selesai Layan Farmasi',
            '99' => 'Task ID 99 - Batal / Tidak Hadir',
        ];

        $taskByCode = collect($taskRows)->keyBy(fn ($row) => (string) ($row->task_id ?? ''));
        $taskFormatted = collect($taskLabels)->map(function (string $label, string $code) use ($taskByCode): object {
            $match = $taskByCode->get($code);

            return (object) [
                'code' => $code,
                'tahap' => $label,
                'mjkn' => (int) ($match->mjkn ?? 0),
                'non_mjkn' => (int) ($match->non_mjkn ?? 0),
                'total' => (int) ($match->total ?? 0),
            ];
        })->values();

        $nonZeroTasks = $taskFormatted->filter(fn (object $row) => $row->total > 0)->values();

        return [
            'summary' => [
                'totalBooking' => $totalBooking,
                'checkin' => $checkin,
                'belum' => $belum,
                'batal' => $batal,
                'onsite' => $onsite,
                'adoptionRate' => $adoptionRate,
                'taskCoverage' => (int) $taskFormatted->whereNotIn('code', ['99'])->max('total'),
                'taskCompleted' => (int) ($taskFormatted->firstWhere('code', '7')->total ?? 0),
                'taskIds' => $taskFormatted->all(),
                'byPoli' => $byPoli->all(),
                'visitTypes' => $visitTypeRows->all(),
            ],
            'sections' => [
                $this->section('Penggunaan Mobile JKN (MJKN) Rawat Jalan', $statusRows),
                $this->detailSection('Penggunaan MJKN Per Poliklinik', ['poli' => 'Poliklinik', 'checkin' => 'Check-in', 'belum' => 'Belum', 'batal' => 'Batal', 'total' => 'Total'], $byPoli),
                $this->detailSection('Task ID Bridging Antrian Online (BPJS)', ['tahap' => 'Task ID & Tahapan', 'mjkn' => 'MJKN', 'non_mjkn' => 'Non-MJKN', 'total' => 'Total'], $nonZeroTasks),
            ],
        ];
    }

    /**
     * @return array{0: Collection<int, object>, 1: array<int, array<string, mixed>>}
     */
    private function outpatientDemographicsConsolidated(string $where, array $dates): array
    {
        $rows = collect($this->simrs->select(
            "SELECT po.nm_poli AS poli,
                p.jk AS jk,
                CASE WHEN p.tgl_lahir IS NULL OR p.tgl_lahir='0000-00-00' THEN 'Tidak diketahui' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,r.tgl_registrasi)<=5 THEN '0-5 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,r.tgl_registrasi)<=12 THEN '6-12 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,r.tgl_registrasi)<=17 THEN '13-17 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,r.tgl_registrasi)<=59 THEN '18-59 Tahun' ELSE '60+ Tahun' END AS age_group,
                CASE WHEN p.pnd IS NULL OR TRIM(p.pnd) IN ('','-') THEN 'Tidak diketahui' ELSE p.pnd END AS education,
                COALESCE(NULLIF(TRIM(p.pekerjaan),''),'Tidak diketahui') AS occupation,
                COALESCE(NULLIF(TRIM(k.nm_kab),''),'Tidak diketahui') AS kabupaten,
                COUNT(*) AS total
             FROM reg_periksa r
             INNER JOIN poliklinik po ON po.kd_poli = r.kd_poli
             INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
             LEFT JOIN kabupaten k ON k.kd_kab = p.kd_kab
             WHERE {$where} AND r.status_lanjut='Ralan' AND r.stts<>'Batal'
             GROUP BY po.kd_poli, po.nm_poli, p.jk, age_group, education, occupation, kabupaten",
            $dates
        ));

        $genderClinic = $rows
            ->groupBy(fn ($row) => (string) ($row->poli ?? ''))
            ->map(fn ($items, string $poli) => (object) [
                'poli' => $poli,
                'laki_laki' => (int) $items->where('jk', 'L')->sum('total'),
                'perempuan' => (int) $items->where('jk', 'P')->sum('total'),
                'total' => (int) $items->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();

        $ageOrder = ['0-5 Tahun' => 1, '6-12 Tahun' => 2, '13-17 Tahun' => 3, '18-59 Tahun' => 4, '60+ Tahun' => 5, 'Tidak diketahui' => 6];
        $age = $rows
            ->groupBy(fn ($row) => (string) ($row->age_group ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->filter(fn ($row) => $row->total > 0)
            ->sortBy(fn ($row) => $ageOrder[$row->label] ?? 99)
            ->values();

        $education = $rows
            ->groupBy(fn ($row) => (string) ($row->education ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->filter(fn ($row) => $row->total > 0)
            ->sortByDesc('total')
            ->values();

        $occupation = $rows
            ->groupBy(fn ($row) => (string) ($row->occupation ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->filter(fn ($row) => $row->total > 0)
            ->sortByDesc('total')
            ->take(15)
            ->values();

        $rawGeo = $rows
            ->groupBy(fn ($row) => (string) ($row->kabupaten ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
            ->filter(fn ($row) => $row->total > 0)
            ->sortByDesc('total')
            ->values();
        $geography = $this->geography->aggregate($rawGeo);

        return [$genderClinic, [
            $this->section('Kelompok Umur Pasien Rawat Jalan', $age),
            $this->section('Pendidikan Pasien Rawat Jalan', $education),
            $this->section('Pekerjaan Pasien Rawat Jalan', $occupation),
            $this->section('Geografis Pasien Rawat Jalan', $geography),
        ]];
    }

    private function generalOutpatientRevenue(string $from, string $toExclusive)
    {
        $codes = config('simrs.general_payer_codes', ['A09']);
        if ($codes === []) {
            return collect();
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        $bindings = [];
        foreach (range(1, 6) as $_) {
            $bindings = [...$bindings, $from, $toExclusive, ...$codes];
        }
        $sql = "SELECT revenue.komponen, CAST(SUM(revenue.total) AS DECIMAL(18,2)) AS total FROM (SELECT 'Tindakan Dokter' komponen,SUM(x.biaya_rawat) total FROM reg_periksa r INNER JOIN rawat_jl_dr x ON x.no_rawat=r.no_rawat WHERE x.tgl_perawatan>=? AND x.tgl_perawatan<? AND r.kd_pj IN ({$in}) AND r.stts<>'Batal' UNION ALL SELECT 'Tindakan Petugas',SUM(x.biaya_rawat) FROM reg_periksa r INNER JOIN rawat_jl_pr x ON x.no_rawat=r.no_rawat WHERE x.tgl_perawatan>=? AND x.tgl_perawatan<? AND r.kd_pj IN ({$in}) AND r.stts<>'Batal' UNION ALL SELECT 'Tindakan Dokter & Petugas',SUM(x.biaya_rawat) FROM reg_periksa r INNER JOIN rawat_jl_drpr x ON x.no_rawat=r.no_rawat WHERE x.tgl_perawatan>=? AND x.tgl_perawatan<? AND r.kd_pj IN ({$in}) AND r.stts<>'Batal' UNION ALL SELECT 'Laboratorium',SUM(x.biaya) FROM reg_periksa r INNER JOIN periksa_lab x ON x.no_rawat=r.no_rawat WHERE x.tgl_periksa>=? AND x.tgl_periksa<? AND x.status='Ralan' AND r.kd_pj IN ({$in}) AND r.stts<>'Batal' UNION ALL SELECT 'Detail Laboratorium',SUM(x.biaya_item) FROM reg_periksa r INNER JOIN periksa_lab h ON h.no_rawat=r.no_rawat AND h.status='Ralan' INNER JOIN detail_periksa_lab x ON x.no_rawat=h.no_rawat AND x.kd_jenis_prw=h.kd_jenis_prw AND x.tgl_periksa=h.tgl_periksa AND x.jam=h.jam WHERE x.tgl_periksa>=? AND x.tgl_periksa<? AND r.kd_pj IN ({$in}) AND r.stts<>'Batal' UNION ALL SELECT 'Radiologi',SUM(x.biaya) FROM reg_periksa r INNER JOIN periksa_radiologi x ON x.no_rawat=r.no_rawat WHERE x.tgl_periksa>=? AND x.tgl_periksa<? AND x.status='Ralan' AND r.kd_pj IN ({$in}) AND r.stts<>'Batal') revenue GROUP BY revenue.komponen HAVING total>0 ORDER BY total DESC";

        return $this->simrs->select($sql, $bindings);
    }

    private function ancillary(CarbonImmutable $from, CarbonImmutable $to, string $factTable, string $masterTable): array
    {
        $allowed = ['periksa_lab' => 'jns_perawatan_lab', 'periksa_radiologi' => 'jns_perawatan_radiologi'];
        abort_unless(($allowed[$factTable] ?? null) === $masterTable, 404);

        $bindings = [$from->toDateString(), $to->addDay()->toDateString()];
        [$rows, $outpatient, $inpatient] = $this->ancillaryDimension($factTable, $masterTable, 'treatment', $bindings);
        [$doctors, $outpatientDoctors, $inpatientDoctors] = $this->ancillaryDimension($factTable, $masterTable, 'doctor', $bindings);
        [$payers, $outpatientPayers, $inpatientPayers] = $this->ancillaryDimension($factTable, $masterTable, 'payer', $bindings);

        return [
            'summary' => [
                'Total pemeriksaan' => (int) $rows->sum('total'),
                'Pemeriksaan rawat jalan' => (int) $outpatient->sum('total'),
                'Pemeriksaan rawat inap' => (int) $inpatient->sum('total'),
                'Dokter perujuk' => $doctors->count(),
                'Cara bayar' => $payers->count(),
            ],
            'sections' => [
                $this->section('Pelayanan Per Pemeriksaan', $rows),
                $this->section('Pelayanan Per Pemeriksaan Rawat Jalan', $outpatient),
                $this->section('Pelayanan Per Pemeriksaan Rawat Inap', $inpatient),
                $this->section('Pelayanan Per Dokter Perujuk', $doctors),
                $this->section('Pelayanan Per Dokter Perujuk Rawat Inap', $inpatientDoctors),
                $this->section('Pelayanan Per Dokter Perujuk Rawat Jalan', $outpatientDoctors),
                $this->section('Pelayanan Per Cara Bayar', $payers),
                $this->section('Pelayanan Per Cara Bayar Rawat Inap', $inpatientPayers),
                $this->section('Pelayanan Per Cara Bayar Rawat Jalan', $outpatientPayers),
            ],
        ];
    }

    private function ancillaryDimension(string $factTable, string $masterTable, string $dimension, array $bindings): array
    {
        $query = match ($dimension) {
            'treatment' => "SELECT m.nm_perawatan AS label, COUNT(f.no_rawat) AS total, SUM(f.status = 'Ralan') AS ralan, SUM(f.status = 'Ranap') AS ranap FROM {$factTable} f INNER JOIN {$masterTable} m ON m.kd_jenis_prw = f.kd_jenis_prw WHERE f.tgl_periksa >= ? AND f.tgl_periksa < ? GROUP BY m.nm_perawatan ORDER BY total DESC",
            'doctor' => "SELECT d.nm_dokter AS label, COUNT(f.no_rawat) AS total, SUM(f.status = 'Ralan') AS ralan, SUM(f.status = 'Ranap') AS ranap FROM {$factTable} f INNER JOIN dokter d ON d.kd_dokter = f.dokter_perujuk WHERE f.tgl_periksa >= ? AND f.tgl_periksa < ? GROUP BY d.kd_dokter, d.nm_dokter ORDER BY total DESC",
            'payer' => "SELECT p.png_jawab AS label, COUNT(f.no_rawat) AS total, SUM(f.status = 'Ralan') AS ralan, SUM(f.status = 'Ranap') AS ranap FROM {$factTable} f INNER JOIN reg_periksa r ON r.no_rawat = f.no_rawat INNER JOIN penjab p ON p.kd_pj = r.kd_pj WHERE f.tgl_periksa >= ? AND f.tgl_periksa < ? GROUP BY p.kd_pj, p.png_jawab ORDER BY total DESC",
            default => abort(500),
        };

        $all = $this->simrs->select($query, $bindings);
        $forStatus = fn (string $key) => $all->filter(fn ($row) => (int) $row->{$key} > 0)->map(fn ($row) => (object) ['label' => $row->label, 'total' => (int) $row->{$key}])->sortByDesc('total')->values();

        return [$all->map(fn ($row) => (object) ['label' => $row->label, 'total' => (int) $row->total]), $forStatus('ralan'), $forStatus('ranap')];
    }

    private function inpatient(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [$from->toDateString(), $to->addDay()->toDateString()];
        $admission = $this->inpatientScope('tgl_masuk', 'Tanggal Masuk', $dates, false);
        $discharge = $this->inpatientScope('tgl_keluar', 'Tanggal Pulang', $dates, true);
        $beds = $this->bedAvailability();
        $demographics = $this->inpatientDemographics($dates);

        return [
            'summary' => [
                'Pasien masuk' => $admission['total'],
                'Pasien keluar' => $discharge['total'],
                'Pasien baru masuk' => $admission['new'],
                'Pasien lama masuk' => $admission['old'],
                'Pasien laki-laki' => $admission['male'],
                'Pasien perempuan' => $admission['female'],
                'Pasien baru pulang' => $discharge['new'],
                'Pasien lama pulang' => $discharge['old'],
                'Tempat tidur tersedia' => $beds['empty'],
                'Tempat tidur terisi' => $beds['occupied'],
                'Total tempat tidur aktif' => $beds['total'],
            ],
            'sections' => [$beds['ward_section'], $beds['class_section'], ...$demographics, ...$admission['sections'], ...$discharge['sections']],
        ];
    }

    private function inpatientDemographics(array $dates): array
    {
        $excluded = $this->inpatientWardExclusion('bg');
        $cohort = "FROM (SELECT no_rawat, MIN(tgl_masuk) AS event_date FROM kamar_inap WHERE tgl_masuk >= ? AND tgl_masuk < ? AND stts_pulang <> 'Pindah Kamar' GROUP BY no_rawat) first_stay INNER JOIN kamar_inap ki ON ki.no_rawat=first_stay.no_rawat AND ki.tgl_masuk=first_stay.event_date INNER JOIN kamar km ON km.kd_kamar=ki.kd_kamar INNER JOIN bangsal bg ON bg.kd_bangsal=km.kd_bangsal INNER JOIN reg_periksa r ON r.no_rawat=ki.no_rawat INNER JOIN pasien p ON p.no_rkm_medis=r.no_rkm_medis LEFT JOIN kabupaten k ON k.kd_kab=p.kd_kab WHERE 1=1 {$excluded}";
        $age = $this->simrs->select("SELECT CASE WHEN p.tgl_lahir IS NULL OR p.tgl_lahir='0000-00-00' OR p.tgl_lahir>first_stay.event_date THEN 'Tidak diketahui' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,first_stay.event_date)<=5 THEN '0-5 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,first_stay.event_date)<=12 THEN '6-12 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,first_stay.event_date)<=17 THEN '13-17 Tahun' WHEN TIMESTAMPDIFF(YEAR,p.tgl_lahir,first_stay.event_date)<=59 THEN '18-59 Tahun' ELSE '60+ Tahun' END label, COUNT(DISTINCT ki.no_rawat) total {$cohort} GROUP BY label HAVING total>0 ORDER BY FIELD(label,'0-5 Tahun','6-12 Tahun','13-17 Tahun','18-59 Tahun','60+ Tahun','Tidak diketahui')", $dates);
        $education = $this->simrs->select("SELECT CASE WHEN p.pnd IS NULL OR TRIM(p.pnd) IN ('','-') THEN 'Tidak diketahui' ELSE p.pnd END label, COUNT(DISTINCT ki.no_rawat) total {$cohort} GROUP BY label HAVING total>0 ORDER BY total DESC", $dates);
        $occupation = $this->simrs->select("SELECT COALESCE(NULLIF(TRIM(p.pekerjaan),''),'Tidak diketahui') label, COUNT(DISTINCT ki.no_rawat) total {$cohort} GROUP BY label HAVING total>0 ORDER BY total DESC LIMIT 15", $dates);
        $geography = $this->geography->aggregate(
            $this->simrs->select("SELECT COALESCE(NULLIF(TRIM(k.nm_kab),''),'Tidak diketahui') label, COUNT(DISTINCT ki.no_rawat) total {$cohort} GROUP BY label HAVING total>0 ORDER BY total DESC", $dates)
        );

        return [$this->section('Kelompok Umur Pasien Rawat Inap', $age), $this->section('Pendidikan Pasien Rawat Inap', $education), $this->section('Pekerjaan Pasien Rawat Inap', $occupation), $this->section('Geografis Pasien Rawat Inap', $geography)];
    }

    private function bedAvailability(): array
    {
        $excluded = $this->inpatientWardExclusion('b');
        $rows = $this->simrs->select(<<<SQL
            SELECT b.nm_bangsal AS bangsal, k.kelas,
                COUNT(k.kd_kamar) AS total,
                SUM(k.status = 'KOSONG') AS kosong,
                SUM(k.status = 'ISI') AS terisi,
                SUM(k.status = 'DIBERSIHKAN') AS dibersihkan,
                SUM(k.status = 'DIBOOKING') AS dibooking,
                SUM(k.status = 'PERBAIKAN') AS perbaikan
            FROM kamar k
            INNER JOIN bangsal b ON b.kd_bangsal = k.kd_bangsal
            WHERE k.statusdata = '1' AND b.status = '1'
                {$excluded}
            GROUP BY b.kd_bangsal, b.nm_bangsal, k.kelas
            ORDER BY b.nm_bangsal, k.kelas
        SQL);
        $columns = ['bangsal' => 'Bangsal', 'total' => 'Total Bed', 'kosong' => 'Kosong', 'terisi' => 'Terisi', 'dibersihkan' => 'Dibersihkan', 'dibooking' => 'Dibooking', 'perbaikan' => 'Perbaikan'];
        $formats = array_fill_keys(['total', 'kosong', 'terisi', 'dibersihkan', 'dibooking', 'perbaikan'], 'number');
        $byWard = collect($rows)->groupBy('bangsal')->map(function ($items, $ward) {
            return (object) [
                'bangsal' => $ward,
                'total' => $items->sum('total'),
                'kosong' => $items->sum('kosong'),
                'terisi' => $items->sum('terisi'),
                'dibersihkan' => $items->sum('dibersihkan'),
                'dibooking' => $items->sum('dibooking'),
                'perbaikan' => $items->sum('perbaikan'),
            ];
        })->values();
        $byClass = collect($rows)->groupBy('kelas')->map(function ($items, $class) {
            return (object) [
                'kelas' => $class,
                'total' => $items->sum('total'),
                'kosong' => $items->sum('kosong'),
                'terisi' => $items->sum('terisi'),
                'dibersihkan' => $items->sum('dibersihkan'),
                'dibooking' => $items->sum('dibooking'),
                'perbaikan' => $items->sum('perbaikan'),
            ];
        })->values();

        return [
            'total' => (int) collect($rows)->sum('total'),
            'empty' => (int) collect($rows)->sum('kosong'),
            'occupied' => (int) collect($rows)->sum('terisi'),
            'ward_section' => ['title' => 'Ketersediaan Tempat Tidur Per Bangsal', 'columns' => $columns, 'formats' => $formats, 'rows' => $byWard],
            'class_section' => ['title' => 'Ketersediaan Tempat Tidur Per Kelas', 'columns' => ['kelas' => 'Kelas', ...array_diff_key($columns, ['bangsal' => true])], 'formats' => $formats, 'rows' => $byClass],
        ];
    }

    private function inpatientScope(string $dateColumn, string $scope, array $dates, bool $requiresDischarge): array
    {
        abort_unless(in_array($dateColumn, ['tgl_masuk', 'tgl_keluar'], true), 500);
        $excludedCodes = $this->inpatientWardCodes();
        $where = "ki.stts_pulang <> 'Pindah Kamar' AND ki.{$dateColumn} >= ? AND ki.{$dateColumn} < ? AND NOT EXISTS (SELECT 1 FROM kamar kmx WHERE kmx.kd_kamar=ki.kd_kamar AND kmx.kd_bangsal IN ({$excludedCodes}))";
        if ($requiresDischarge) {
            $where .= " AND ki.tgl_keluar <> '0000-00-00'";
        }
        $payers = $this->simrs->select("SELECT p.png_jawab AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat INNER JOIN penjab p ON p.kd_pj = r.kd_pj WHERE {$where} GROUP BY p.kd_pj, p.png_jawab ORDER BY total DESC", $dates);
        $wards = $this->simrs->select("SELECT b.nm_bangsal AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN kamar k ON k.kd_kamar = ki.kd_kamar INNER JOIN bangsal b ON b.kd_bangsal = k.kd_bangsal WHERE {$where} GROUP BY b.kd_bangsal, b.nm_bangsal HAVING total > 0 ORDER BY total DESC", $dates);
        $classes = $this->simrs->select("SELECT k.kelas AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN kamar k ON k.kd_kamar = ki.kd_kamar WHERE {$where} GROUP BY k.kelas ORDER BY total DESC", $dates);
        $clinics = $this->simrs->select("SELECT p.nm_poli AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat INNER JOIN poliklinik p ON p.kd_poli = r.kd_poli WHERE {$where} GROUP BY p.kd_poli, p.nm_poli ORDER BY total DESC", $dates);
        $doctors = $this->simrs->select("SELECT d.nm_dokter AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter WHERE {$where} GROUP BY d.kd_dokter, d.nm_dokter ORDER BY total DESC", $dates);
        $genders = $requiresDischarge ? collect() : $this->simrs->select("SELECT p.jk AS jenis_kelamin, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis WHERE {$where} GROUP BY p.jk", $dates);
        $statusWhere = $where." AND ki.tgl_keluar <> '0000-00-00'";
        $statuses = $this->simrs->select("SELECT ki.stts_pulang AS label, COUNT(DISTINCT ki.no_rawat) AS total FROM kamar_inap ki WHERE {$statusWhere} GROUP BY ki.stts_pulang ORDER BY total DESC", $dates);
        $daily = $this->inpatientTrend($dateColumn, $where, $dates, 'day');
        $monthly = $this->inpatientTrend($dateColumn, $where, $dates, 'month');

        return [
            'total' => (int) collect($daily)->sum('total'),
            'new' => (int) collect($daily)->sum('baru'),
            'old' => (int) collect($daily)->sum('lama'),
            'male' => (int) (collect($genders)->firstWhere('jenis_kelamin', 'L')->total ?? 0),
            'female' => (int) (collect($genders)->firstWhere('jenis_kelamin', 'P')->total ?? 0),
            'sections' => [
                $this->section("{$scope} - Pelayanan Per Cara Bayar", $payers),
                $this->section("{$scope} - Pelayanan Per Bangsal", $wards),
                $this->section("{$scope} - Pelayanan Per Kelas", $classes),
                $this->section("{$scope} - Asal Poli Pasien", $clinics),
                $this->section("{$scope} - Asal Dokter Pasien", $doctors),
                $this->section("{$scope} - Status Pulang Pasien", $statuses),
                $this->trendSection("{$scope} - Pelayanan Per Tanggal", $daily, 'total'),
                $this->section("{$scope} - Pelayanan Per Minggu", $this->weeklyFromDaily($daily, 'total')),
                $this->trendSection("{$scope} - Pelayanan Per Bulan", $monthly, 'total'),
                $this->trendSection("{$scope} - Pasien Baru Per Tanggal", $daily, 'baru'),
                $this->trendSection("{$scope} - Pasien Baru Per Bulan", $monthly, 'baru'),
                $this->trendSection("{$scope} - Pasien Lama Per Tanggal", $daily, 'lama'),
                $this->trendSection("{$scope} - Pasien Lama Per Bulan", $monthly, 'lama'),
            ],
        ];
    }

    private function inpatientTrend(string $dateColumn, string $where, array $dates, string $period)
    {
        $format = $period === 'day' ? '%d-%m-%Y' : '%m-%Y';
        $group = $period === 'day' ? "DATE(ki.{$dateColumn})" : "DATE_FORMAT(ki.{$dateColumn}, '%Y-%m')";

        return $this->simrs->select("SELECT DATE_FORMAT(ki.{$dateColumn}, '{$format}') AS label, COUNT(DISTINCT ki.no_rawat) AS total, COUNT(DISTINCT CASE WHEN r.stts_daftar = 'Baru' THEN ki.no_rawat END) AS baru, COUNT(DISTINCT CASE WHEN r.stts_daftar = 'Lama' THEN ki.no_rawat END) AS lama FROM kamar_inap ki LEFT JOIN reg_periksa r ON r.no_rawat = ki.no_rawat WHERE {$where} GROUP BY {$group}, DATE_FORMAT(ki.{$dateColumn}, '{$format}') ORDER BY {$group}", $dates);
    }

    private function trendSection(string $title, iterable $rows, string $valueKey): array
    {
        return $this->section($title, collect($rows)->map(fn ($row) => (object) ['label' => $row->label, 'total' => $row->{$valueKey}]));
    }

    private function monthlyFromDaily(iterable $rows)
    {
        return collect($rows)
            ->map(function ($row): ?array {
                $label = trim((string) ($row->label ?? ''));
                try {
                    $date = CarbonImmutable::createFromFormat('!d-m-Y', $label);
                } catch (\Throwable) {
                    return null;
                }

                return [
                    'sort' => $date->format('Y-m'),
                    'label' => $date->format('m-Y'),
                    'total' => (int) ($row->total ?? 0),
                ];
            })
            ->filter()
            ->groupBy('sort')
            ->sortKeys()
            ->map(fn ($items): object => (object) [
                'label' => $items->first()['label'],
                'total' => (int) $items->sum('total'),
            ])
            ->values();
    }

    private function rollupFromDetail(iterable $rows, string $labelKey)
    {
        return collect($rows)
            ->groupBy(fn ($row) => (string) ($row->{$labelKey} ?? $row->label ?? 'Tidak diketahui'))
            ->map(fn ($items, string $label): object => (object) [
                'label' => $label,
                'total' => (int) $items->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();
    }

    private function weeklyFromDaily(iterable $rows, string $valueKey = 'total')
    {
        $parsed = collect($rows)->map(function ($row) use ($valueKey): ?array {
            $label = trim((string) ($row->label ?? ''));
            try {
                $date = CarbonImmutable::createFromFormat('!d-m-Y', $label);
            } catch (\Throwable) {
                return null;
            }
            $week = min(5, max(1, (int) ceil($date->day / 7)));

            return [
                'sort' => $date->format('Y-m').'-W'.$week,
                'monthKey' => $date->format('Y-m'),
                'monthShort' => $date->translatedFormat('M Y'),
                'week' => $week,
                'total' => (int) ($row->{$valueKey} ?? 0),
            ];
        })->filter()->values();

        if ($parsed->isEmpty()) {
            return collect();
        }

        $multipleMonths = $parsed->pluck('monthKey')->unique()->count() > 1;

        return $parsed
            ->groupBy('sort')
            ->sortKeys()
            ->map(function ($items) use ($multipleMonths): object {
                $first = $items->first();
                $range = match ($first['week']) {
                    1 => '1-7',
                    2 => '8-14',
                    3 => '15-21',
                    4 => '22-28',
                    default => '29-akhir',
                };
                $label = $multipleMonths
                    ? "Minggu {$first['week']} ({$first['monthShort']})"
                    : "Minggu {$first['week']} ({$range})";

                return (object) [
                    'label' => $label,
                    'total' => (int) $items->sum('total'),
                ];
            })
            ->values();
    }

    private function inpatientWardCodes(): string
    {
        $codes = collect(config('simrs.igd_ward_codes', ['IGD', 'IGDP']))
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter(fn ($code) => preg_match('/^[A-Z0-9_-]+$/', $code))
            ->unique()
            ->values();

        return $codes->isEmpty() ? "'__NONE__'" : $codes->map(fn ($code) => "'{$code}'")->implode(',');
    }

    private function inpatientWardExclusion(string $alias): string
    {
        abort_unless(in_array($alias, ['b', 'bg'], true), 500);

        return "AND {$alias}.kd_bangsal NOT IN ({$this->inpatientWardCodes()})";
    }

    private function section(string $title, iterable $rows): array
    {
        return [
            'title' => $title,
            'columns' => ['label' => 'Kategori', 'total' => 'Jumlah'],
            'formats' => ['total' => 'number'],
            'rows' => collect($rows),
        ];
    }

    private function detailSection(string $title, array $columns, iterable $rows): array
    {
        return [
            'title' => $title,
            'columns' => $columns,
            'formats' => collect(array_keys($columns))->reject(fn ($key) => in_array($key, ['poli', 'dokter', 'cara_bayar'], true))->mapWithKeys(fn ($key) => [$key => 'number'])->all(),
            'rows' => collect($rows),
        ];
    }
}
