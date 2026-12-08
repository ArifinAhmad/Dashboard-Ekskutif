<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;

class DashboardService
{
    private GeographyNormalizer $geography;

    public function __construct(private ReadOnlySimrs $simrs, private SimrsCache $cache, ?GeographyNormalizer $geography = null)
    {
        $this->geography = $geography ?? new GeographyNormalizer;
    }

    public function get(CarbonImmutable $from, CarbonImmutable $to, bool $includeFinancial = false, bool $includePatientIdentity = false): array
    {
        $dates = [$from->toDateString(), $to->addDay()->toDateString()];
        $periodDays = $from->diffInDays($to) + 1;
        $previousFrom = $from->subDays($periodDays);

        return $this->cache->remember($this->cacheKey($from, $to, $includeFinancial, $includePatientIdentity), config('simrs.cache_ttl'), function () use ($dates, $from, $includeFinancial, $includePatientIdentity, $previousFrom, $to) {
            $registration = $this->simrs->select(<<<'SQL'
                SELECT COUNT(*) AS total,
                    SUM(kd_poli = ?) AS igd,
                    SUM(kd_poli <> ?) AS rawat_jalan,
                    SUM(stts_daftar = 'Baru') AS pasien_baru,
                    SUM(stts_daftar = 'Lama') AS pasien_lama,
                    SUM(stts = 'Batal') AS batal,
                    SUM(stts IN ('Sudah','Berkas Diterima','Dirawat')) AS terlayani,
                    SUM(status_lanjut = 'Ralan' AND status_bayar = 'Sudah Bayar') AS sudah_bayar,
                    SUM(status_lanjut = 'Ralan' AND status_bayar = 'Belum Bayar') AS belum_bayar
                FROM reg_periksa
                WHERE tgl_registrasi >= ? AND tgl_registrasi < ?
            SQL, [config('simrs.igd_code'), config('simrs.igd_code'), ...$dates])->first();

            $inpatient = $this->simrs->select(<<<'SQL'
                SELECT
                    COUNT(DISTINCT CASE WHEN tgl_masuk >= ? AND tgl_masuk < ? AND stts_pulang <> 'Pindah Kamar' THEN no_rawat END) AS masuk,
                    COUNT(DISTINCT CASE WHEN tgl_keluar >= ? AND tgl_keluar < ? AND stts_pulang <> 'Pindah Kamar' THEN no_rawat END) AS keluar,
                    COUNT(DISTINCT CASE WHEN tgl_keluar = '0000-00-00' THEN no_rawat END) AS aktif,
                    COUNT(DISTINCT CASE WHEN tgl_keluar >= ? AND tgl_keluar < ? AND stts_pulang = 'Meninggal' THEN no_rawat END) AS meninggal
                FROM kamar_inap
                WHERE tgl_keluar = '0000-00-00'
                    OR (tgl_masuk >= ? AND tgl_masuk < ?)
                    OR (tgl_keluar >= ? AND tgl_keluar < ?)
            SQL, [...$dates, ...$dates, ...$dates, ...$dates, ...$dates])->first();

            $beds = $this->simrs->select(<<<'SQL'
                SELECT
                    COUNT(k.kd_kamar) AS total,
                    SUM(k.status = 'KOSONG') AS kosong,
                    SUM(k.status = 'ISI') AS terisi,
                    SUM(k.status = 'DIBERSIHKAN') AS dibersihkan,
                    SUM(k.status = 'DIBOOKING') AS dibooking,
                    SUM(k.status = 'PERBAIKAN') AS perbaikan
                FROM kamar k
                INNER JOIN bangsal b ON b.kd_bangsal = k.kd_bangsal
                WHERE k.statusdata = '1' AND b.status = '1'
            SQL)->first();

            $payers = $this->simrs->select(<<<'SQL'
                SELECT p.png_jawab AS label, COUNT(r.no_rawat) AS total
                FROM reg_periksa r
                INNER JOIN penjab p ON p.kd_pj = r.kd_pj
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY p.kd_pj, p.png_jawab
                ORDER BY total DESC
                LIMIT 8
            SQL, $dates);

            $ageGroups = $this->simrs->select(<<<'SQL'
                SELECT CASE
                    WHEN p.tgl_lahir IS NULL OR p.tgl_lahir = '0000-00-00' OR p.tgl_lahir > ? THEN 'Tidak diketahui'
                    WHEN TIMESTAMPDIFF(YEAR, p.tgl_lahir, ?) <= 5 THEN 'Balita (0-5)'
                    WHEN TIMESTAMPDIFF(YEAR, p.tgl_lahir, ?) <= 12 THEN 'Anak (6-12)'
                    WHEN TIMESTAMPDIFF(YEAR, p.tgl_lahir, ?) <= 17 THEN 'Remaja (13-17)'
                    WHEN TIMESTAMPDIFF(YEAR, p.tgl_lahir, ?) <= 59 THEN 'Dewasa (18-59)'
                    ELSE 'Lansia (60+)'
                END AS label, COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY label
                ORDER BY FIELD(label, 'Balita (0-5)', 'Anak (6-12)', 'Remaja (13-17)', 'Dewasa (18-59)', 'Lansia (60+)', 'Tidak diketahui')
            SQL, [$to->toDateString(), $to->toDateString(), $to->toDateString(), $to->toDateString(), $to->toDateString(), ...$dates]);

            $genders = $this->simrs->select(<<<'SQL'
                SELECT CASE p.jk WHEN 'L' THEN 'Laki-laki' WHEN 'P' THEN 'Perempuan' ELSE 'Tidak diketahui' END AS label,
                    COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY p.jk ORDER BY total DESC LIMIT 10
            SQL, $dates);

            $geographies = $this->geography->aggregate($this->simrs->select(<<<'SQL'
                SELECT COALESCE(NULLIF(TRIM(k.nm_kab), ''), 'Tidak diketahui') AS label,
                    COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r
                INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                LEFT JOIN kabupaten k ON k.kd_kab = p.kd_kab
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY k.kd_kab, k.nm_kab
                ORDER BY total DESC
            SQL, $dates));

            $districtPatients = $this->geography->aggregate($this->simrs->select(<<<'SQL'
                SELECT CASE
                    WHEN UPPER(TRIM(pr.nm_prop)) IN ('NUSA TENGGARA BARAT', 'NUSATENGGARA BARAT', 'NTB')
                        THEN COALESCE(NULLIF(TRIM(k.nm_kab), ''), 'NTB - Kabupaten Tidak Diketahui')
                    ELSE 'Luar Nusa Tenggara Barat'
                END AS label,
                    COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r
                INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                LEFT JOIN kabupaten k ON k.kd_kab = p.kd_kab
                LEFT JOIN propinsi pr ON pr.kd_prop = p.kd_prop
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY label
                ORDER BY total DESC
            SQL, $dates));

            $educations = $this->simrs->select(<<<'SQL'
                SELECT CASE WHEN p.pnd IS NULL OR TRIM(p.pnd) IN ('', '-') THEN 'Tidak diketahui' ELSE p.pnd END AS label,
                    COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY label ORDER BY total DESC LIMIT 10
            SQL, $dates);

            $occupations = $this->simrs->select(<<<'SQL'
                SELECT COALESCE(NULLIF(TRIM(p.pekerjaan), ''), 'Tidak diketahui') AS label,
                    COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY COALESCE(NULLIF(TRIM(p.pekerjaan), ''), 'Tidak diketahui')
                ORDER BY total DESC LIMIT 10
            SQL, $dates);

            $referrals = $this->simrs->select(<<<'SQL'
                SELECT COALESCE(rm.perujuk, 'Datang Sendiri') AS label, COUNT(DISTINCT r.no_rkm_medis) AS total
                FROM reg_periksa r
                LEFT JOIN rujuk_masuk rm ON rm.no_rawat = r.no_rawat
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY COALESCE(rm.perujuk, 'Datang Sendiri')
                ORDER BY total DESC LIMIT 10
            SQL, $dates);

            $dailyRegistrations = $this->simrs->select(<<<'SQL'
                SELECT tgl_registrasi AS tanggal,
                    COUNT(*) AS total,
                    SUM(status_lanjut = 'Ralan' AND kd_poli <> ?) AS rawat_jalan,
                    SUM(status_lanjut = 'Ranap') AS rawat_inap,
                    SUM(kd_poli = ?) AS igd
                FROM reg_periksa
                WHERE tgl_registrasi >= ? AND tgl_registrasi < ?
                GROUP BY tgl_registrasi
                ORDER BY tgl_registrasi
            SQL, [config('simrs.igd_code'), config('simrs.igd_code'), $previousFrom->toDateString(), $to->addDay()->toDateString()]);

            $dailyRevenue = $includeFinancial ? $this->simrs->select(<<<'SQL'
                SELECT x.tanggal,
                    SUM(x.rawat_jalan) AS rawat_jalan,
                    SUM(x.rawat_inap) AS rawat_inap,
                    SUM(x.farmasi) AS farmasi,
                    SUM(x.lainnya) AS lainnya,
                    SUM(x.total) AS total
                FROM (
                    SELECT t.tgl_bayar AS tanggal, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, 0 AS farmasi, 0 AS lainnya, SUM(d.besar_bayar) AS total
                    FROM detail_nota_jalan d INNER JOIN tagihan_sadewa t ON t.no_nota = d.no_rawat
                    WHERE t.tgl_bayar >= ? AND t.tgl_bayar < ? GROUP BY t.tgl_bayar
                    UNION ALL
                    SELECT t.tgl_bayar, 0, SUM(d.besar_bayar), 0, 0, SUM(d.besar_bayar)
                    FROM detail_nota_inap d INNER JOIN tagihan_sadewa t ON t.no_nota = d.no_rawat
                    WHERE t.tgl_bayar >= ? AND t.tgl_bayar < ? GROUP BY t.tgl_bayar
                    UNION ALL
                    SELECT t.tgl_bayar, 0, 0, SUM(d.total) + SUM(DISTINCT p.ongkir) + SUM(DISTINCT p.ppn), 0, SUM(d.total) + SUM(DISTINCT p.ongkir) + SUM(DISTINCT p.ppn)
                    FROM penjualan p INNER JOIN detailjual d ON d.nota_jual = p.nota_jual INNER JOIN tagihan_sadewa t ON t.no_nota = p.nota_jual
                    WHERE t.tgl_bayar >= ? AND t.tgl_bayar < ? GROUP BY t.tgl_bayar
                    UNION ALL
                    SELECT t.tgl_bayar, 0, 0, 0, SUM(d.besar_deposit), SUM(d.besar_deposit)
                    FROM deposit d INNER JOIN tagihan_sadewa t ON t.no_nota = d.no_deposit
                    WHERE t.tgl_bayar >= ? AND t.tgl_bayar < ? GROUP BY t.tgl_bayar
                ) x
                GROUP BY x.tanggal ORDER BY x.tanggal
            SQL, [...$dates, ...$dates, ...$dates, ...$dates]) : collect();

            $topDoctors = $this->simrs->select(<<<'SQL'
                SELECT d.nm_dokter AS nama, COALESCE(s.nm_sps, 'Dokter Umum') AS spesialisasi,
                    COUNT(r.no_rawat) AS total
                FROM reg_periksa r
                INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter
                LEFT JOIN spesialis s ON s.kd_sps = d.kd_sps
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                GROUP BY d.kd_dokter, d.nm_dokter, s.nm_sps
                ORDER BY total DESC LIMIT 6
            SQL, $dates);

            $recentPatients = $includePatientIdentity ? $this->simrs->select(<<<'SQL'
                SELECT r.no_rawat, p.nm_pasien AS nama, po.nm_poli AS layanan,
                    d.nm_dokter AS dokter, pj.png_jawab AS penjamin, r.stts AS status,
                    r.tgl_registrasi AS tanggal, r.jam_reg AS waktu
                FROM reg_periksa r
                INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                INNER JOIN poliklinik po ON po.kd_poli = r.kd_poli
                INNER JOIN dokter d ON d.kd_dokter = r.kd_dokter
                INNER JOIN penjab pj ON pj.kd_pj = r.kd_pj
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                ORDER BY r.tgl_registrasi DESC, r.jam_reg DESC LIMIT 10
            SQL, $dates) : collect();

            $compactRows = static fn ($rows) => collect($rows)->map(fn ($row) => (object) ['label' => (string) $row->label, 'total' => (int) $row->total])->values();
            $currentRegistrations = collect($dailyRegistrations)->filter(fn ($row) => $row->tanggal >= $from->toDateString());
            $previousRegistrations = collect($dailyRegistrations)->filter(fn ($row) => $row->tanggal < $from->toDateString());

            return [
                'registration' => $registration,
                'inpatient' => $inpatient,
                'beds' => $beds,
                'payers' => $compactRows($payers),
                'ageGroups' => $compactRows($ageGroups),
                'genders' => $compactRows($genders),
                'geographies' => $compactRows($geographies),
                'districtPatients' => $compactRows($districtPatients),
                'educations' => $compactRows($educations),
                'occupations' => $compactRows($occupations),
                'referrals' => $compactRows($referrals),
                'dailyRegistrations' => $currentRegistrations->values(),
                'previousRegistrations' => $previousRegistrations->values(),
                'dailyRevenue' => collect($dailyRevenue)->values(),
                'topDoctors' => collect($topDoctors)->values(),
                'recentPatients' => collect($recentPatients)->values(),
            ];
        });
    }

    public function statistics(CarbonImmutable $asOf, string $period = 'monthly', ?int $year = null, ?int $month = null, ?CarbonImmutable $rangeFrom = null, ?CarbonImmutable $rangeTo = null): array
    {
        $selectedYear = $year ?? $asOf->year;
        $selectedMonth = $month ?? $asOf->month;
        [$from, $to, $bucketFormat, $labels] = $this->statisticsRange($asOf, $period, $selectedYear, $selectedMonth, $rangeFrom, $rangeTo);
        $igdCode = config('simrs.igd_code');
        $cacheKey = "simrs:dashboard:statistics:v2:{$period}:{$from->toDateString()}:{$to->toDateString()}:{$asOf->toDateString()}:igd-{$igdCode}";

        return $this->cache->remember($cacheKey, config('simrs.cache_ttl'), function () use ($asOf, $bucketFormat, $from, $igdCode, $labels, $period, $selectedMonth, $selectedYear, $to) {
            $registrationSeries = $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, ?) AS bucket,
                    SUM(r.kd_poli <> ?) AS ralan,
                    SUM(r.kd_poli = ?) AS igd
                FROM reg_periksa r
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.stts <> 'Batal'
                GROUP BY bucket ORDER BY bucket", [$bucketFormat, $igdCode, $igdCode, $from->toDateString(), $to->toDateString()]);

            $inpatientSeries = $this->simrs->select("SELECT DATE_FORMAT(ki.tgl_masuk, ?) AS bucket, COUNT(DISTINCT ki.no_rawat) AS ranap
                FROM kamar_inap ki
                INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat
                WHERE ki.tgl_masuk >= ? AND ki.tgl_masuk < ? AND r.stts <> 'Batal'
                    AND NOT EXISTS (
                        SELECT 1 FROM kamar_inap earlier
                        WHERE earlier.no_rawat = ki.no_rawat
                            AND (earlier.tgl_masuk < ki.tgl_masuk OR (earlier.tgl_masuk = ki.tgl_masuk AND earlier.jam_masuk < ki.jam_masuk))
                    )
                    AND EXISTS (
                        SELECT 1 FROM kamar_inap valid_segment
                        WHERE valid_segment.no_rawat = ki.no_rawat
                            AND valid_segment.stts_pulang <> 'Pindah Kamar'
                    )
                GROUP BY bucket ORDER BY bucket", [$bucketFormat, $from->toDateString(), $to->toDateString()]);

            $monthStart = $asOf->startOfMonth();
            $yearStart = $asOf->startOfYear();
            $selectedStart = $rangeFrom ?? $from;
            $selectedEnd = ($rangeTo ?? $to->subDay())->addDay();
            $selectedDays = $selectedStart->diffInDays($selectedEnd);
            $previousSelectedStart = $selectedStart->subDays($selectedDays);
            $summaryStart = $yearStart->subYear();
            if ($previousSelectedStart->isBefore($summaryStart)) {
                $summaryStart = $previousSelectedStart;
            }
            $summaryEnd = $asOf->addDay();
            $registrationSummary = $this->simrs->select(<<<'SQL'
                SELECT
                    SUM(r.tgl_registrasi = ? AND r.kd_poli <> ?) AS ralan_today,
                    SUM(r.tgl_registrasi = ? AND r.kd_poli = ?) AS igd_today,
                    SUM(r.tgl_registrasi >= ? AND r.kd_poli <> ?) AS ralan_month,
                    SUM(r.tgl_registrasi >= ? AND r.kd_poli = ?) AS igd_month,
                    SUM(r.tgl_registrasi >= ? AND r.kd_poli <> ?) AS ralan_year,
                    SUM(r.tgl_registrasi >= ? AND r.kd_poli = ?) AS igd_year,
                    SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli <> ?) AS ralan_previous_month,
                    SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli = ?) AS igd_previous_month,
                    SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli <> ?) AS ralan_previous_year,
                    SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli = ?) AS igd_previous_year
                    ,SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli <> ?) AS ralan_selected
                    ,SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli = ?) AS igd_selected
                    ,SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli <> ?) AS ralan_previous_selected
                    ,SUM(r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli = ?) AS igd_previous_selected
                FROM reg_periksa r
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.stts <> 'Batal'
            SQL, [
                $asOf->toDateString(), $igdCode, $asOf->toDateString(), $igdCode,
                $monthStart->toDateString(), $igdCode, $monthStart->toDateString(), $igdCode,
                $yearStart->toDateString(), $igdCode, $yearStart->toDateString(), $igdCode,
                $monthStart->subMonth()->toDateString(), $monthStart->toDateString(), $igdCode,
                $monthStart->subMonth()->toDateString(), $monthStart->toDateString(), $igdCode,
                $yearStart->subYear()->toDateString(), $yearStart->toDateString(), $igdCode,
                $yearStart->subYear()->toDateString(), $yearStart->toDateString(), $igdCode,
                $selectedStart->toDateString(), $selectedEnd->toDateString(), $igdCode,
                $selectedStart->toDateString(), $selectedEnd->toDateString(), $igdCode,
                $previousSelectedStart->toDateString(), $selectedStart->toDateString(), $igdCode,
                $previousSelectedStart->toDateString(), $selectedStart->toDateString(), $igdCode,
                $summaryStart->toDateString(), $summaryEnd->toDateString(),
            ])->first();

            $inpatientSummary = $this->simrs->select(<<<'SQL'
                SELECT
                    SUM(x.tanggal = ?) AS ranap_today,
                    SUM(x.tanggal >= ?) AS ranap_month,
                    SUM(x.tanggal >= ?) AS ranap_year,
                    SUM(x.tanggal >= ? AND x.tanggal < ?) AS ranap_previous_month,
                    SUM(x.tanggal >= ? AND x.tanggal < ?) AS ranap_previous_year
                    ,SUM(x.tanggal >= ? AND x.tanggal < ?) AS ranap_selected
                    ,SUM(x.tanggal >= ? AND x.tanggal < ?) AS ranap_previous_selected
                FROM (
                    SELECT ki.no_rawat, MIN(ki.tgl_masuk) AS tanggal
                    FROM kamar_inap ki INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat
                    WHERE ki.tgl_masuk >= ? AND ki.tgl_masuk < ? AND r.stts <> 'Batal'
                        AND EXISTS (
                            SELECT 1 FROM kamar_inap valid_segment
                            WHERE valid_segment.no_rawat = ki.no_rawat
                                AND valid_segment.stts_pulang <> 'Pindah Kamar'
                        )
                    GROUP BY ki.no_rawat
                ) x
            SQL, [
                $asOf->toDateString(), $monthStart->toDateString(), $yearStart->toDateString(),
                $monthStart->subMonth()->toDateString(), $monthStart->toDateString(),
                $yearStart->subYear()->toDateString(), $yearStart->toDateString(),
                $selectedStart->toDateString(), $selectedEnd->toDateString(),
                $previousSelectedStart->toDateString(), $selectedStart->toDateString(),
                $summaryStart->toDateString(), $summaryEnd->toDateString(),
            ])->first();

            $registrationByBucket = collect($registrationSeries)->keyBy('bucket');
            $inpatientByBucket = collect($inpatientSeries)->keyBy('bucket');
            $series = collect($labels)->map(fn (array $label) => [
                'bucket' => $label['bucket'],
                'label' => $label['label'],
                'ralan' => (int) ($registrationByBucket->get($label['bucket'])->ralan ?? 0),
                'ranap' => (int) ($inpatientByBucket->get($label['bucket'])->ranap ?? 0),
                'igd' => (int) ($registrationByBucket->get($label['bucket'])->igd ?? 0),
            ])->values();

            return [
                'period' => $period,
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'from' => $from->toDateString(),
                'to' => $to->subDay()->toDateString(),
                'series' => $series,
                'summary' => [
                    'ralan_today' => (int) ($registrationSummary->ralan_today ?? 0),
                    'ranap_today' => (int) ($inpatientSummary->ranap_today ?? 0),
                    'igd_today' => (int) ($registrationSummary->igd_today ?? 0),
                    'ralan_month' => (int) ($registrationSummary->ralan_month ?? 0),
                    'ranap_month' => (int) ($inpatientSummary->ranap_month ?? 0),
                    'igd_month' => (int) ($registrationSummary->igd_month ?? 0),
                    'ralan_year' => (int) ($registrationSummary->ralan_year ?? 0),
                    'ranap_year' => (int) ($inpatientSummary->ranap_year ?? 0),
                    'igd_year' => (int) ($registrationSummary->igd_year ?? 0),
                    'ralan_previous_month' => (int) ($registrationSummary->ralan_previous_month ?? 0),
                    'ranap_previous_month' => (int) ($inpatientSummary->ranap_previous_month ?? 0),
                    'igd_previous_month' => (int) ($registrationSummary->igd_previous_month ?? 0),
                    'ralan_previous_year' => (int) ($registrationSummary->ralan_previous_year ?? 0),
                    'ranap_previous_year' => (int) ($inpatientSummary->ranap_previous_year ?? 0),
                    'igd_previous_year' => (int) ($registrationSummary->igd_previous_year ?? 0),
                    'ralan_selected' => (int) ($registrationSummary->ralan_selected ?? 0),
                    'ranap_selected' => (int) ($inpatientSummary->ranap_selected ?? 0),
                    'igd_selected' => (int) ($registrationSummary->igd_selected ?? 0),
                    'ralan_previous_selected' => (int) ($registrationSummary->ralan_previous_selected ?? 0),
                    'ranap_previous_selected' => (int) ($inpatientSummary->ranap_previous_selected ?? 0),
                    'igd_previous_selected' => (int) ($registrationSummary->igd_previous_selected ?? 0),
                ],
            ];
        });
    }

    private function statisticsRange(CarbonImmutable $asOf, string $period, int $year, int $month, ?CarbonImmutable $rangeFrom = null, ?CarbonImmutable $rangeTo = null): array
    {
        if ($period === 'range' && $rangeFrom && $rangeTo) {
            $from = $rangeFrom->startOfDay();
            $to = $rangeTo->addDay()->startOfDay();
            $useMonthlyBuckets = $from->diffInDays($to) > 62;
            if ($useMonthlyBuckets) {
                $cursor = $from->startOfMonth();
                $labels = collect();
                while ($cursor->isBefore($to)) {
                    $labels->push(['bucket' => $cursor->format('Y-m'), 'label' => $cursor->translatedFormat('M Y')]);
                    $cursor = $cursor->addMonth();
                }

                return [$from, $to, '%Y-%m', $labels->all()];
            }
            $labels = collect(range(0, $from->diffInDays($to) - 1))->map(function (int $offset) use ($from) {
                $date = $from->addDays($offset);

                return ['bucket' => $date->format('Y-m-d'), 'label' => $date->translatedFormat('d M')];
            })->all();

            return [$from, $to, '%Y-%m-%d', $labels];
        }

        if ($period === 'weekly') {
            $from = $asOf->subDays(6)->startOfDay();
            $to = $asOf->addDay()->startOfDay();
            $labels = collect(range(0, 6))->map(function (int $offset) use ($from) {
                $date = $from->addDays($offset);

                return ['bucket' => $date->format('Y-m-d'), 'label' => $date->translatedFormat('D, d M')];
            })->all();

            return [$from, $to, '%Y-%m-%d', $labels];
        }

        if ($period === 'yearly') {
            $from = CarbonImmutable::create($year - 4, 1, 1);
            $to = CarbonImmutable::create($year + 1, 1, 1);
            $labels = collect(range($year - 4, $year))->map(fn (int $item) => ['bucket' => (string) $item, 'label' => (string) $item])->all();

            return [$from, $to, '%Y', $labels];
        }

        $from = CarbonImmutable::create($year, 1, 1);
        $to = $from->addYear();
        $labels = collect(range(1, 12))->map(function (int $item) use ($year) {
            $date = CarbonImmutable::create($year, $item, 1);

            return ['bucket' => $date->format('Y-m'), 'label' => $date->translatedFormat('M')];
        })->all();

        return [$from, $to, '%Y-%m', $labels];
    }

    private function cacheKey(CarbonImmutable $from, CarbonImmutable $to, bool $includeFinancial, bool $includePatientIdentity): string
    {
        return 'simrs:dashboard:v10:'.$from->toDateString().':'.$to->toDateString().':financial-'.(int) $includeFinancial.':patients-'.(int) $includePatientIdentity;
    }
}
