<?php

namespace App\Services\Simrs;

use App\Services\IncrementalCacheService;
use Carbon\CarbonImmutable;

class DashboardService
{
    private GeographyNormalizer $geography;

    private ?IncrementalCacheService $incremental;

    public function __construct(
        private ReadOnlySimrs $simrs,
        private SimrsCache $cache,
        ?GeographyNormalizer $geography = null,
        ?IncrementalCacheService $incremental = null,
    ) {
        $this->geography = $geography ?? new GeographyNormalizer;
        $this->incremental = $incremental ?? (app()->bound(IncrementalCacheService::class) ? app(IncrementalCacheService::class) : null);
    }

    public function get(CarbonImmutable $from, CarbonImmutable $to, bool $includeFinancial = false, bool $includePatientIdentity = false, bool $revenueOnly = false): array
    {
        if ($revenueOnly && ! $includeFinancial) {
            return ['dailyRevenue' => collect()];
        }

        $dates = [$from->toDateString(), $to->addDay()->toDateString()];

        if ($revenueOnly) {
            $cacheKey = $this->cacheKey($from, $to, true, false).':revenue-only';
            $freshTtl = (int) config('simrs.cache_ttl', 600);
            $staleTtl = max($freshTtl, (int) config('simrs.cache_stale_ttl', 3600));
            [$result] = $this->cache->rememberStaleWhileRevalidate($cacheKey, $freshTtl, $staleTtl, fn (): array => [
                'dailyRevenue' => collect($this->queryDailyRevenue($from, $to, $dates))->values(),
            ]);

            return $result;
        }

        $periodDays = $from->diffInDays($to) + 1;
        $previousFrom = $from->subDays($periodDays);
        $freshTtl = (int) config('simrs.cache_ttl', 600);
        $staleTtl = max($freshTtl, (int) config('simrs.cache_stale_ttl', 3600));

        [$result] = $this->cache->rememberStaleWhileRevalidate($this->cacheKey($from, $to, $includeFinancial, $includePatientIdentity), $freshTtl, $staleTtl, function () use ($dates, $from, $includeFinancial, $includePatientIdentity, $previousFrom, $to) {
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

            $dailyRevenue = $includeFinancial ? $this->queryDailyRevenue($from, $to, $dates) : collect();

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

        return $result;
    }

    public function statistics(CarbonImmutable $asOf, string $period = 'monthly', ?int $year = null, ?int $month = null, ?CarbonImmutable $rangeFrom = null, ?CarbonImmutable $rangeTo = null, bool $includeTaskIds = true): array
    {
        $selectedYear = $year ?? $asOf->year;
        $selectedMonth = $month ?? $asOf->month;
        [$from, $to, $bucketFormat, $labels, $groupByMonthWeek] = $this->statisticsRange($asOf, $period, $selectedYear, $selectedMonth, $rangeFrom, $rangeTo);
        $igdCode = config('simrs.igd_code');
        $rev = $this->dashboardRevision();
        $cacheKey = "simrs:dashboard:statistics:v7:rev-{$rev}:{$period}:t".(int) $includeTaskIds.":{$from->toDateString()}:{$to->toDateString()}:{$asOf->toDateString()}:igd-{$igdCode}";
        $freshTtl = (int) config('simrs.cache_ttl', 600);
        $staleTtl = max($freshTtl, (int) config('simrs.cache_stale_ttl', 3600));

        [$result] = $this->cache->rememberStaleWhileRevalidate($cacheKey, $freshTtl, $staleTtl, function () use ($asOf, $bucketFormat, $from, $groupByMonthWeek, $igdCode, $includeTaskIds, $labels, $period, $selectedMonth, $selectedYear, $to) {
            $registrationSeries = $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, ?) AS bucket,
                    SUM(r.kd_poli <> ?) AS ralan,
                    SUM(r.kd_poli = ?) AS igd
                FROM reg_periksa r
                WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.stts <> 'Batal'
                GROUP BY bucket ORDER BY bucket", [$bucketFormat, $igdCode, $igdCode, $from->toDateString(), $to->toDateString()]);

            $inpatientSeries = $this->simrs->select("SELECT DATE_FORMAT(x.tanggal, ?) AS bucket, COUNT(*) AS ranap
                FROM (
                    SELECT ki.no_rawat, MIN(ki.tgl_masuk) AS tanggal
                    FROM kamar_inap ki
                    INNER JOIN reg_periksa r ON r.no_rawat = ki.no_rawat
                    WHERE ki.tgl_masuk >= ? AND ki.tgl_masuk < ? AND r.stts <> 'Batal'
                        AND ki.stts_pulang <> 'Pindah Kamar'
                    GROUP BY ki.no_rawat
                ) x
                GROUP BY bucket ORDER BY bucket", [$bucketFormat, $from->toDateString(), $to->toDateString()]);

            $monthStart = $asOf->startOfMonth();
            $yearStart = $asOf->startOfYear();
            $selectedStart = $rangeFrom ?? $from;
            $selectedEnd = ($rangeTo ?? $to->subDay())->addDay();
            $selectedDays = $selectedStart->diffInDays($selectedEnd);
            $previousSelectedStart = $selectedStart->subDays($selectedDays);
            $summaryStart = $monthStart->subMonth();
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
                        AND ki.stts_pulang <> 'Pindah Kamar'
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

            try {
                $mjknRows = $this->simrs->select("SELECT DATE_FORMAT(m.tanggalperiksa, ?) AS bucket,
                        COALESCE(NULLIF(TRIM(p.nm_poli), ''), NULLIF(TRIM(m.kodepoli), ''), 'Tidak diketahui') AS poli,
                        COALESCE(NULLIF(TRIM(m.status), ''), 'Belum') AS status,
                        COALESCE(NULLIF(TRIM(m.jeniskunjungan), ''), 'Tidak diketahui') AS jenis_kunjungan,
                        COUNT(*) AS total
                    FROM referensi_mobilejkn_bpjs m
                    LEFT JOIN reg_periksa r ON r.no_rawat = m.no_rawat AND r.stts <> 'Batal'
                    LEFT JOIN poliklinik p ON p.kd_poli = r.kd_poli
                    WHERE m.tanggalperiksa >= ? AND m.tanggalperiksa < ?
                    GROUP BY bucket, poli, status, jenis_kunjungan", [$bucketFormat, $from->toDateString(), $to->toDateString()]);
            } catch (\Throwable) {
                $mjknRows = collect();
            }

            if ($includeTaskIds) {
                try {
                    $mjknTaskRows = $this->simrs->select("SELECT CAST(t.taskid AS CHAR) AS task_id,
                            COUNT(DISTINCT t.no_rawat) AS total,
                            COUNT(DISTINCT CASE WHEN m.no_rawat IS NOT NULL THEN t.no_rawat END) AS mjkn,
                            COUNT(DISTINCT CASE WHEN m.no_rawat IS NULL THEN t.no_rawat END) AS non_mjkn
                        FROM reg_periksa r
                        INNER JOIN referensi_mobilejkn_bpjs_taskid t ON t.no_rawat = r.no_rawat
                        LEFT JOIN referensi_mobilejkn_bpjs m ON m.no_rawat = r.no_rawat
                        WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.kd_poli <> ? AND r.stts <> 'Batal'
                        GROUP BY t.taskid
                        ORDER BY CAST(t.taskid AS UNSIGNED)", [$from->toDateString(), $to->toDateString(), $igdCode]);
                } catch (\Throwable) {
                    $mjknTaskRows = collect();
                }
            } else {
                $mjknTaskRows = collect();
            }

            try {
                $satusehatRows = $this->simrs->select("SELECT DATE_FORMAT(r.tgl_registrasi, ?) AS bucket,
                        CASE
                            WHEN r.kd_poli = ? THEN 'IGD'
                            WHEN r.status_lanjut = 'Ranap' THEN COALESCE(NULLIF(TRIM(p.nm_poli), ''), 'Rawat Inap')
                            ELSE COALESCE(NULLIF(TRIM(p.nm_poli), ''), 'Rawat Jalan')
                        END AS unit,
                        CASE
                            WHEN r.kd_poli = ? THEN 'IGD'
                            WHEN r.status_lanjut = 'Ranap' THEN 'Rawat Inap'
                            ELSE 'Rawat Jalan'
                        END AS instalasi,
                        COUNT(*) AS total_kunjungan,
                        SUM(CASE WHEN sse.id_encounter IS NOT NULL AND sse.id_encounter <> '' THEN 1 ELSE 0 END) AS terkirim
                    FROM reg_periksa r
                    LEFT JOIN poliklinik p ON p.kd_poli = r.kd_poli
                    LEFT JOIN satu_sehat_encounter sse ON sse.no_rawat = r.no_rawat
                    WHERE r.tgl_registrasi >= ? AND r.tgl_registrasi < ? AND r.stts <> 'Batal'
                    GROUP BY bucket, unit, instalasi
                    ORDER BY bucket", [$bucketFormat, $igdCode, $igdCode, $from->toDateString(), $to->toDateString()]);
            } catch (\Throwable) {
                $satusehatRows = collect();
            }

            $bucketResolver = static function (string $bucket) use ($groupByMonthWeek): string {
                if (! $groupByMonthWeek || strlen($bucket) < 10) {
                    return $bucket;
                }
                $day = (int) substr($bucket, 8, 2);

                return 'W'.min(5, max(1, (int) ceil($day / 7)));
            };

            $mjknRows = collect($mjknRows);
            $satusehatRows = collect($satusehatRows);
            $satusehatByBucket = $satusehatRows->groupBy(fn ($row) => $bucketResolver((string) ($row->bucket ?? '')))->map(function ($items): object {
                $total = (int) $items->sum('total_kunjungan');
                $sent = (int) $items->sum('terkirim');

                return (object) [
                    'sent' => $sent,
                    'total' => $total,
                    'percentage' => $total > 0 ? round(($sent / $total) * 100, 1) : 0.0,
                ];
            });
            $mjknByBucket = $mjknRows->groupBy(fn ($row) => $bucketResolver((string) ($row->bucket ?? '')))->map(function ($items): object {
                return (object) [
                    'booking' => (int) $items->sum('total'),
                    'checkin' => (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Checkin') === 0)->sum('total'),
                    'batal' => (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Batal') === 0)->sum('total'),
                ];
            });

            $registrationByBucket = collect($registrationSeries)
                ->groupBy(fn ($row) => $bucketResolver((string) ($row->bucket ?? '')))
                ->map(fn ($items) => (object) [
                    'ralan' => (int) $items->sum('ralan'),
                    'igd' => (int) $items->sum('igd'),
                ]);
            $inpatientByBucket = collect($inpatientSeries)
                ->groupBy(fn ($row) => $bucketResolver((string) ($row->bucket ?? '')))
                ->map(fn ($items) => (object) [
                    'ranap' => (int) $items->sum('ranap'),
                ]);
            $series = collect($labels)->map(fn (array $label) => [
                'bucket' => $label['bucket'],
                'label' => $label['label'],
                'ralan' => (int) ($registrationByBucket->get($label['bucket'])->ralan ?? 0),
                'ranap' => (int) ($inpatientByBucket->get($label['bucket'])->ranap ?? 0),
                'igd' => (int) ($registrationByBucket->get($label['bucket'])->igd ?? 0),
                'mjkn_booking' => (int) ($mjknByBucket->get($label['bucket'])->booking ?? 0),
                'mjkn_checkin' => (int) ($mjknByBucket->get($label['bucket'])->checkin ?? 0),
                'mjkn_batal' => (int) ($mjknByBucket->get($label['bucket'])->batal ?? 0),
                'satusehat_sent' => (int) ($satusehatByBucket->get($label['bucket'])->sent ?? 0),
                'satusehat_total' => (int) ($satusehatByBucket->get($label['bucket'])->total ?? 0),
                'satusehat_percentage' => (float) ($satusehatByBucket->get($label['bucket'])->percentage ?? 0.0),
            ])->values();

            $satusehatTotalVisits = (int) $satusehatRows->sum('total_kunjungan');
            $satusehatTotalSent = (int) $satusehatRows->sum('terkirim');
            $satusehatUnsent = max(0, $satusehatTotalVisits - $satusehatTotalSent);
            $satusehatPercentage = $satusehatTotalVisits > 0 ? round(($satusehatTotalSent / $satusehatTotalVisits) * 100, 1) : 0.0;

            $satusehatAllUnits = $satusehatRows
                ->groupBy(fn ($row) => (string) ($row->unit ?? 'Tidak diketahui').'|'.(string) ($row->instalasi ?? 'Rawat Jalan'))
                ->map(function ($items): object {
                    $first = $items->first();
                    $total = (int) $items->sum('total_kunjungan');
                    $sent = (int) $items->sum('terkirim');

                    return (object) [
                        'unit' => (string) ($first->unit ?? 'Tidak diketahui'),
                        'instalasi' => (string) ($first->instalasi ?? 'Rawat Jalan'),
                        'sent' => $sent,
                        'total' => $total,
                        'percentage' => $total > 0 ? round(($sent / $total) * 100, 1) : 0.0,
                    ];
                })
                ->sortByDesc('sent')
                ->values();

            $satusehatSendingUnits = $satusehatAllUnits->filter(fn (object $row) => $row->sent > 0)->values();

            $satusehatByInstalasi = $satusehatRows
                ->groupBy(fn ($row) => (string) ($row->instalasi ?? 'Rawat Jalan'))
                ->map(function ($items, string $instalasi): object {
                    $total = (int) $items->sum('total_kunjungan');
                    $sent = (int) $items->sum('terkirim');

                    return (object) [
                        'instalasi' => $instalasi,
                        'sent' => $sent,
                        'total' => $total,
                        'percentage' => $total > 0 ? round(($sent / $total) * 100, 1) : 0.0,
                    ];
                })
                ->sortByDesc('sent')
                ->values();

            $satusehatPanel = [
                'totalSent' => $satusehatTotalSent,
                'totalVisits' => $satusehatTotalVisits,
                'unsent' => $satusehatUnsent,
                'percentage' => $satusehatPercentage,
                'activeUnitsCount' => $satusehatSendingUnits->count(),
                'totalUnitsCount' => $satusehatAllUnits->count(),
                'byUnit' => $satusehatSendingUnits->all(),
                'byInstalasi' => $satusehatByInstalasi->all(),
            ];

            $ralanSeriesTotal = (int) $series->sum('ralan');
            $mjknBookingTotal = (int) $mjknRows->sum('total');
            $mjknCheckinTotal = (int) $mjknRows->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Checkin') === 0)->sum('total');
            $mjknBelumTotal = (int) $mjknRows->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Belum') === 0)->sum('total');
            $mjknBatalTotal = (int) $mjknRows->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Batal') === 0)->sum('total');
            $mjknOnsiteTotal = max(0, $ralanSeriesTotal - $mjknCheckinTotal);
            $mjknAdoptionRate = $ralanSeriesTotal > 0 ? round(($mjknCheckinTotal / $ralanSeriesTotal) * 100, 1) : 0.0;

            $mjknByPoli = $mjknRows
                ->groupBy(fn ($row) => (string) ($row->poli ?? 'Tidak diketahui'))
                ->map(fn ($items, string $poli) => (object) [
                    'poli' => $poli,
                    'checkin' => (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Checkin') === 0)->sum('total'),
                    'belum' => (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Belum') === 0)->sum('total'),
                    'batal' => (int) $items->filter(fn ($row) => strcasecmp((string) ($row->status ?? ''), 'Batal') === 0)->sum('total'),
                    'total' => (int) $items->sum('total'),
                ])
                ->sortByDesc('total')
                ->values();

            $mjknVisitTypes = $mjknRows
                ->groupBy(fn ($row) => (string) ($row->jenis_kunjungan ?? 'Tidak diketahui'))
                ->map(fn ($items, string $label) => (object) ['label' => $label, 'total' => (int) $items->sum('total')])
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
            $taskByCode = collect($mjknTaskRows)->keyBy(fn ($row) => (string) ($row->task_id ?? ''));
            $mjknTaskIds = collect($taskLabels)->map(function (string $label, string $code) use ($taskByCode): object {
                $match = $taskByCode->get($code);

                return (object) [
                    'code' => $code,
                    'tahap' => $label,
                    'mjkn' => (int) ($match->mjkn ?? 0),
                    'non_mjkn' => (int) ($match->non_mjkn ?? 0),
                    'total' => (int) ($match->total ?? 0),
                ];
            })->values();

            $mjknPanel = [
                'totalBooking' => $mjknBookingTotal,
                'checkin' => $mjknCheckinTotal,
                'belum' => $mjknBelumTotal,
                'batal' => $mjknBatalTotal,
                'onsite' => $mjknOnsiteTotal,
                'adoptionRate' => $mjknAdoptionRate,
                'taskCoverage' => (int) $mjknTaskIds->whereNotIn('code', ['99'])->max('total'),
                'taskCompleted' => (int) ($mjknTaskIds->firstWhere('code', '7')->total ?? 0),
                'taskIds' => $mjknTaskIds->all(),
                'byPoli' => $mjknByPoli->all(),
                'visitTypes' => $mjknVisitTypes->all(),
            ];

            return [
                'period' => $period,
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'from' => $from->toDateString(),
                'to' => $to->subDay()->toDateString(),
                'series' => $series,
                'mjkn' => $mjknPanel,
                'satusehat' => $satusehatPanel,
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
                    'mjkn_booking_total' => $mjknBookingTotal,
                    'mjkn_checkin_total' => $mjknCheckinTotal,
                    'mjkn_batal_total' => $mjknBatalTotal,
                    'mjkn_adoption_rate' => $mjknAdoptionRate,
                    'satusehat_sent_total' => $satusehatTotalSent,
                    'satusehat_visits_total' => $satusehatTotalVisits,
                    'satusehat_percentage' => $satusehatPercentage,
                ],
            ];
        });

        return $result;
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

                return [$from, $to, '%Y-%m', $labels->all(), false];
            }
            $labels = collect(range(0, $from->diffInDays($to) - 1))->map(function (int $offset) use ($from) {
                $date = $from->addDays($offset);

                return ['bucket' => $date->format('Y-m-d'), 'label' => $date->translatedFormat('d M')];
            })->all();

            return [$from, $to, '%Y-%m-%d', $labels, false];
        }

        if ($period === 'daily') {
            $from = $rangeFrom ? $rangeFrom->startOfDay() : CarbonImmutable::create($year, $month, 1)->startOfDay();
            $to = $rangeTo ? $rangeTo->addDay()->startOfDay() : $from->endOfMonth()->addDay()->startOfDay();
            $days = max(1, min(62, $from->diffInDays($to)));
            $labels = collect(range(0, $days - 1))->map(function (int $offset) use ($from) {
                $date = $from->addDays($offset);

                return ['bucket' => $date->format('Y-m-d'), 'label' => $date->translatedFormat('d M')];
            })->all();

            return [$from, $to, '%Y-%m-%d', $labels, false];
        }

        if ($period === 'monthly_weeks') {
            $from = CarbonImmutable::create($year, $month, 1)->startOfDay();
            $endOfMonth = $from->endOfMonth();
            $to = $endOfMonth->addDay()->startOfDay();
            $monthShort = $from->translatedFormat('M');
            $labels = [
                ['bucket' => 'W1', 'label' => "Minggu 1 (1-7 {$monthShort})"],
                ['bucket' => 'W2', 'label' => "Minggu 2 (8-14 {$monthShort})"],
                ['bucket' => 'W3', 'label' => "Minggu 3 (15-21 {$monthShort})"],
                ['bucket' => 'W4', 'label' => "Minggu 4 (22-28 {$monthShort})"],
            ];
            if ($endOfMonth->day > 28) {
                $labels[] = ['bucket' => 'W5', 'label' => "Minggu 5 (29-{$endOfMonth->day} {$monthShort})"];
            }

            return [$from, $to, '%Y-%m-%d', $labels, true];
        }

        if ($period === 'weekly') {
            $from = $asOf->subDays(6)->startOfDay();
            $to = $asOf->addDay()->startOfDay();
            $labels = collect(range(0, 6))->map(function (int $offset) use ($from) {
                $date = $from->addDays($offset);

                return ['bucket' => $date->format('Y-m-d'), 'label' => $date->translatedFormat('D, d M')];
            })->all();

            return [$from, $to, '%Y-%m-%d', $labels, false];
        }

        if ($period === 'yearly') {
            $from = CarbonImmutable::create($year - 4, 1, 1);
            $to = CarbonImmutable::create($year + 1, 1, 1);
            $labels = collect(range($year - 4, $year))->map(fn (int $item) => ['bucket' => (string) $item, 'label' => (string) $item])->all();

            return [$from, $to, '%Y', $labels, false];
        }

        $from = CarbonImmutable::create($year, 1, 1);
        $to = $from->addYear();
        $labels = collect(range(1, 12))->map(function (int $item) use ($year) {
            $date = CarbonImmutable::create($year, $item, 1);

            return ['bucket' => $date->format('Y-m'), 'label' => $date->translatedFormat('M')];
        })->all();

        return [$from, $to, '%Y-%m', $labels, false];
    }

    private function queryDailyRevenue(CarbonImmutable $from, CarbonImmutable $to, array $dates)
    {
        $revenueMonthly = $from->diffInDays($to) > 62;
        $revenueDateExpr = $revenueMonthly ? "DATE_FORMAT(%s, '%%Y-%%m')" : 'DATE(%s)';
        $jalanDate = sprintf($revenueDateExpr, 'n.tanggal');
        $inapDate = sprintf($revenueDateExpr, 'n.tanggal');
        $jualDate = sprintf($revenueDateExpr, 'p.tgl_jual');
        $depositDate = sprintf($revenueDateExpr, 'd.tgl_deposit');

        return $this->simrs->select(<<<SQL
            SELECT x.tanggal,
                SUM(x.rawat_jalan) AS rawat_jalan,
                SUM(x.rawat_inap) AS rawat_inap,
                SUM(x.farmasi) AS farmasi,
                SUM(x.lainnya) AS lainnya,
                SUM(x.total) AS total
            FROM (
                SELECT {$jalanDate} AS tanggal, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, 0 AS farmasi, 0 AS lainnya, SUM(d.besar_bayar) AS total
                FROM detail_nota_jalan d
                INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat
                WHERE n.tanggal >= ? AND n.tanggal < ?
                GROUP BY {$jalanDate}
                UNION ALL
                SELECT {$inapDate}, 0, SUM(d.besar_bayar), 0, 0, SUM(d.besar_bayar)
                FROM detail_nota_inap d
                INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat
                WHERE n.tanggal >= ? AND n.tanggal < ?
                GROUP BY {$inapDate}
                UNION ALL
                SELECT {$jualDate}, 0, 0, SUM(d.total), 0, SUM(d.total)
                FROM penjualan p
                INNER JOIN detailjual d ON d.nota_jual = p.nota_jual
                WHERE p.tgl_jual >= ? AND p.tgl_jual < ? AND p.status = 'Sudah Dibayar'
                GROUP BY {$jualDate}
                UNION ALL
                SELECT {$depositDate}, 0, 0, 0, SUM(d.besar_deposit), SUM(d.besar_deposit)
                FROM deposit d
                WHERE d.tgl_deposit >= ? AND d.tgl_deposit < ?
                GROUP BY {$depositDate}
            ) x
            GROUP BY x.tanggal
            ORDER BY x.tanggal
        SQL, [...$dates, ...$dates, ...$dates, ...$dates]);
    }

    private function cacheKey(CarbonImmutable $from, CarbonImmutable $to, bool $includeFinancial, bool $includePatientIdentity): string
    {
        $rev = $this->dashboardRevision();

        return 'simrs:dashboard:v11:rev-'.$rev.':'.$from->toDateString().':'.$to->toDateString().':financial-'.(int) $includeFinancial.':patients-'.(int) $includePatientIdentity;
    }

    private function dashboardRevision(): int
    {
        if (! config('simrs.incremental_enabled', true)) {
            return 0;
        }

        return ($this->incremental ?? app(IncrementalCacheService::class))->moduleRevision('dashboard');
    }
}
