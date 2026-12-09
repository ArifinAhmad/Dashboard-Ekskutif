<?php

namespace App\Services\Simrs;

use App\Services\IncrementalCacheService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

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
        $cacheKey = "simrs:dashboard:statistics:v9:rev-{$rev}:{$period}:t".(int) $includeTaskIds.":{$from->toDateString()}:{$to->toDateString()}:{$asOf->toDateString()}:igd-{$igdCode}";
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
                    $taskNoRawatFrom = $from->subDays(30)->format('Y/m/d').'/';
                    $taskNoRawatTo = $to->addDays(31)->format('Y/m/d').'/';
                    $taskMjknFrom = $from->subDays(30)->toDateString();
                    $taskMjknTo = $to->addDays(31)->toDateString();
                    $mjknTaskRows = $this->simrs->select("SELECT CAST(t.taskid AS CHAR) AS task_id,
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
                              AND no_rawat IS NOT NULL AND no_rawat <> ''
                        ) m ON m.no_rawat = r.no_rawat
                        WHERE r.no_rawat >= ? AND r.no_rawat < ?
                          AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                          AND r.kd_poli <> ? AND r.stts <> 'Batal'
                        GROUP BY t.taskid
                        ORDER BY CAST(t.taskid AS UNSIGNED)", [
                        $taskNoRawatFrom, $taskNoRawatTo,
                        $taskMjknFrom, $taskMjknTo,
                        $taskNoRawatFrom, $taskNoRawatTo,
                        $from->toDateString(), $to->toDateString(), $igdCode,
                    ]);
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

            $satusehatCategoryRows = $this->satusehatCategoryRows($from, $to, $bucketFormat);
            $satusehatCategoryByBucket = $satusehatCategoryRows
                ->groupBy(fn ($row) => $bucketResolver((string) ($row->bucket ?? '')))
                ->map(function ($items): object {
                    $conditionItems = $items->where('category', 'condition');
                    $supportingItems = $items->reject(fn ($row) => in_array((string) ($row->category ?? ''), ['encounter', 'condition'], true));

                    return (object) [
                        'condition_sent' => (int) $conditionItems->sum('sent'),
                        'condition_visits' => (int) $conditionItems->sum('visits'),
                        'supporting_sent' => (int) $supportingItems->sum('sent'),
                    ];
                });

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
            $series = collect($labels)->map(function (array $label) use ($inpatientByBucket, $mjknByBucket, $registrationByBucket, $satusehatByBucket, $satusehatCategoryByBucket): array {
                $ssBucket = $satusehatByBucket->get($label['bucket']);
                $ssCatBucket = $satusehatCategoryByBucket->get($label['bucket']);
                $ssTotal = (int) ($ssBucket->total ?? 0);
                $ssEncounterSent = (int) ($ssBucket->sent ?? 0);
                $ssEncounterPct = (float) ($ssBucket->percentage ?? 0.0);
                $ssConditionSent = (int) ($ssCatBucket->condition_sent ?? 0);
                $ssConditionVisits = min($ssTotal, (int) ($ssCatBucket->condition_visits ?? 0));
                $ssConditionPct = $ssTotal > 0 ? round(($ssConditionVisits / $ssTotal) * 100, 1) : 0.0;
                $ssSupportingSent = (int) ($ssCatBucket->supporting_sent ?? 0);
                $ssBasicSent = $ssEncounterSent + $ssConditionSent;
                $ssAllSent = $ssBasicSent + $ssSupportingSent;
                $ssOverallScore = $ssTotal > 0 ? round(($ssEncounterPct + $ssConditionPct) / 2, 1) : 0.0;

                return [
                    'bucket' => $label['bucket'],
                    'label' => $label['label'],
                    'ralan' => (int) ($registrationByBucket->get($label['bucket'])->ralan ?? 0),
                    'ranap' => (int) ($inpatientByBucket->get($label['bucket'])->ranap ?? 0),
                    'igd' => (int) ($registrationByBucket->get($label['bucket'])->igd ?? 0),
                    'mjkn_booking' => (int) ($mjknByBucket->get($label['bucket'])->booking ?? 0),
                    'mjkn_checkin' => (int) ($mjknByBucket->get($label['bucket'])->checkin ?? 0),
                    'mjkn_batal' => (int) ($mjknByBucket->get($label['bucket'])->batal ?? 0),
                    'satusehat_sent' => $ssEncounterSent,
                    'satusehat_total' => $ssTotal,
                    'satusehat_percentage' => $ssEncounterPct,
                    'satusehat_condition_sent' => $ssConditionSent,
                    'satusehat_condition_visits' => $ssConditionVisits,
                    'satusehat_condition_percentage' => $ssConditionPct,
                    'satusehat_basic_sent' => $ssBasicSent,
                    'satusehat_supporting_sent' => $ssSupportingSent,
                    'satusehat_all_sent' => $ssAllSent,
                    'satusehat_overall_score' => $ssOverallScore,
                ];
            })->values();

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

            [$satusehatCategories, $satusehatGroups, $satusehatTotalAllResources, $satusehatActiveCategoriesCount, $satusehatCompliance] = $this->buildSatusehatCategories(
                $satusehatCategoryRows,
                $satusehatTotalSent,
                $satusehatTotalVisits,
            );

            $satusehatPanel = [
                'orgCode' => (string) config('simrs.satusehat_org_code', '1000266238'),
                'facilityName' => (string) config('simrs.satusehat_facility_name', 'RS Mutiara Sukma'),
                'dashboardUrl' => (string) config('simrs.satusehat_dashboard_url', 'https://satusehat.kemkes.go.id/data/dashboard/7afbe4cf-32df-4738-a833-2ab378271300'),
                'totalSent' => $satusehatTotalSent,
                'totalVisits' => $satusehatTotalVisits,
                'unsent' => $satusehatUnsent,
                'percentage' => $satusehatPercentage,
                'activeUnitsCount' => $satusehatSendingUnits->count(),
                'totalUnitsCount' => $satusehatAllUnits->count(),
                'byUnit' => $satusehatSendingUnits->all(),
                'byInstalasi' => $satusehatByInstalasi->all(),
                'categories' => $satusehatCategories,
                'byGroup' => $satusehatGroups,
                'compliance' => $satusehatCompliance,
                'totalAllResourcesSent' => $satusehatTotalAllResources,
                'activeCategoriesCount' => $satusehatActiveCategoriesCount,
                'totalCategoriesCount' => count($satusehatCategories),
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
                    'satusehat_all_resources_total' => $satusehatTotalAllResources,
                    'satusehat_active_categories_count' => $satusehatActiveCategoriesCount,
                    'satusehat_condition_sent_total' => (int) ($satusehatCompliance['basic']['conditionSent'] ?? 0),
                    'satusehat_supporting_sent_total' => (int) ($satusehatCompliance['supporting']['totalSent'] ?? 0),
                    'satusehat_overall_score' => (float) ($satusehatCompliance['basic']['averagePercentage'] ?? 0.0),
                    'satusehat_kemenkes_category' => (int) ($satusehatCompliance['categoryNumber'] ?? 5),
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

    private function satusehatCategoryRows(CarbonImmutable $from, CarbonImmutable $to, string $bucketFormat = '%Y-%m-%d'): Collection
    {
        $prefixFrom = $from->subDay()->format('Y/m/d').'/';
        $prefixTo = $to->addDay()->format('Y/m/d').'/';
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $sql = <<<'SQL'
            WITH v AS (
                SELECT r.no_rawat, DATE_FORMAT(r.tgl_registrasi, ?) AS bucket
                FROM reg_periksa r
                WHERE r.no_rawat >= ? AND r.no_rawat < ?
                  AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                  AND r.stts <> 'Batal'
            )
            SELECT 'condition' AS category, v.bucket, COUNT(*) AS sent, COUNT(DISTINCT s.no_rawat) AS visits FROM v INNER JOIN satu_sehat_condition s ON s.no_rawat = v.no_rawat WHERE s.id_condition IS NOT NULL AND s.id_condition <> '' GROUP BY v.bucket
            UNION ALL SELECT 'procedure', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_procedure s ON s.no_rawat = v.no_rawat WHERE s.id_procedure IS NOT NULL AND s.id_procedure <> '' GROUP BY v.bucket
            UNION ALL SELECT 'clinical_impression', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_clinicalimpression s ON s.no_rawat = v.no_rawat WHERE s.id_clinicalimpression IS NOT NULL AND s.id_clinicalimpression <> '' GROUP BY v.bucket
            UNION ALL SELECT 'careplan', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_careplan s ON s.no_rawat = v.no_rawat WHERE s.id_careplan IS NOT NULL AND s.id_careplan <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_respirasi', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvrespirasi s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_spo2', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvspo2 s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_kesadaran', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvkesadaran s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_nadi', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvnadi s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_suhu', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvsuhu s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_gcs', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvgcs s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_tensi', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvtensi s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_tb', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvtb s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_bb', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvbb s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'obs_ttv_lp', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_observationttvlp s ON s.no_rawat = v.no_rawat WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'medication_request', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN resep_obat ro ON ro.no_rawat = v.no_rawat INNER JOIN satu_sehat_medicationrequest s ON s.no_resep = ro.no_resep WHERE s.id_medicationrequest IS NOT NULL AND s.id_medicationrequest <> '' GROUP BY v.bucket
            UNION ALL SELECT 'medication_request_racikan', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN resep_obat ro ON ro.no_rawat = v.no_rawat INNER JOIN satu_sehat_medicationrequest_racikan s ON s.no_resep = ro.no_resep WHERE s.id_medicationrequest IS NOT NULL AND s.id_medicationrequest <> '' GROUP BY v.bucket
            UNION ALL SELECT 'medication_statement', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN resep_obat ro ON ro.no_rawat = v.no_rawat INNER JOIN satu_sehat_medicationstatement s ON s.no_resep = ro.no_resep WHERE s.id_medicationstatement IS NOT NULL AND s.id_medicationstatement <> '' GROUP BY v.bucket
            UNION ALL SELECT 'medication_statement_racikan', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN resep_obat ro ON ro.no_rawat = v.no_rawat INNER JOIN satu_sehat_medicationstatement_racikan s ON s.no_resep = ro.no_resep WHERE s.id_medicationstatement IS NOT NULL AND s.id_medicationstatement <> '' GROUP BY v.bucket
            UNION ALL SELECT 'medication_dispense', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_medicationdispense s ON s.no_rawat = v.no_rawat WHERE s.id_medicationdispanse IS NOT NULL AND s.id_medicationdispanse <> '' GROUP BY v.bucket
            UNION ALL SELECT 'questionnaire_response', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_questionnaireresponse s ON s.no_rawat = v.no_rawat WHERE s.id_questionnaireresponse IS NOT NULL AND s.id_questionnaireresponse <> '' GROUP BY v.bucket
            UNION ALL SELECT 'questionnaire_farmasi', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN resep_obat ro ON ro.no_rawat = v.no_rawat INNER JOIN satu_sehat_questionresponse_telaah_farmasi s ON s.no_resep = ro.no_resep WHERE s.id_questionresponse IS NOT NULL AND s.id_questionresponse <> '' GROUP BY v.bucket
            UNION ALL SELECT 'servicerequest_lab', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_lab p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_servicerequest_lab s ON s.noorder = p.noorder WHERE s.id_servicerequest IS NOT NULL AND s.id_servicerequest <> '' GROUP BY v.bucket
            UNION ALL SELECT 'servicerequest_radiologi', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_radiologi p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_servicerequest_radiologi s ON s.noorder = p.noorder WHERE s.id_servicerequest IS NOT NULL AND s.id_servicerequest <> '' GROUP BY v.bucket
            UNION ALL SELECT 'specimen_lab', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_lab p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_specimen_lab s ON s.noorder = p.noorder WHERE s.id_specimen IS NOT NULL AND s.id_specimen <> '' GROUP BY v.bucket
            UNION ALL SELECT 'specimen_radiologi', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_radiologi p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_specimen_radiologi s ON s.noorder = p.noorder WHERE s.id_specimen IS NOT NULL AND s.id_specimen <> '' GROUP BY v.bucket
            UNION ALL SELECT 'observation_lab', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_lab p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_observation_lab s ON s.noorder = p.noorder WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'observation_radiologi', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_radiologi p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_observation_radiologi s ON s.noorder = p.noorder WHERE s.id_observation IS NOT NULL AND s.id_observation <> '' GROUP BY v.bucket
            UNION ALL SELECT 'diagnosticreport_lab', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_lab p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_diagnosticreport_lab s ON s.noorder = p.noorder WHERE s.id_diagnosticreport IS NOT NULL AND s.id_diagnosticreport <> '' GROUP BY v.bucket
            UNION ALL SELECT 'diagnosticreport_radiologi', v.bucket, COUNT(*), COUNT(DISTINCT v.no_rawat) FROM v INNER JOIN permintaan_radiologi p ON p.no_rawat = v.no_rawat INNER JOIN satu_sehat_diagnosticreport_radiologi s ON s.noorder = p.noorder WHERE s.id_diagnosticreport IS NOT NULL AND s.id_diagnosticreport <> '' GROUP BY v.bucket
            UNION ALL SELECT 'diet', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_diet s ON s.no_rawat = v.no_rawat WHERE s.id_diet IS NOT NULL AND s.id_diet <> '' GROUP BY v.bucket
            UNION ALL SELECT 'allergy', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_allergy_intolerance s ON s.no_rawat = v.no_rawat WHERE s.id_allergy_intolerance IS NOT NULL AND s.id_allergy_intolerance <> '' GROUP BY v.bucket
            UNION ALL SELECT 'immunization', v.bucket, COUNT(*), COUNT(DISTINCT s.no_rawat) FROM v INNER JOIN satu_sehat_immunization s ON s.no_rawat = v.no_rawat WHERE s.id_immunization IS NOT NULL AND s.id_immunization <> '' GROUP BY v.bucket
        SQL;

        try {
            return collect($this->simrs->select($sql, [$bucketFormat, $prefixFrom, $prefixTo, $fromDate, $toDate]));
        } catch (\Throwable) {
            return $this->satusehatFallbackCategoryRows($bucketFormat, $prefixFrom, $prefixTo, $fromDate, $toDate);
        }
    }

    private function satusehatFallbackCategoryRows(string $bucketFormat, string $prefixFrom, string $prefixTo, string $fromDate, string $toDate): Collection
    {
        $coreTables = [
            'condition' => ['satu_sehat_condition', 'id_condition'],
            'procedure' => ['satu_sehat_procedure', 'id_procedure'],
            'clinical_impression' => ['satu_sehat_clinicalimpression', 'id_clinicalimpression'],
            'careplan' => ['satu_sehat_careplan', 'id_careplan'],
            'medication_dispense' => ['satu_sehat_medicationdispense', 'id_medicationdispanse'],
        ];

        $collected = collect();
        foreach ($coreTables as $key => [$table, $idCol]) {
            try {
                $rows = $this->simrs->select(
                    "SELECT ? AS category, DATE_FORMAT(r.tgl_registrasi, ?) AS bucket, COUNT(*) AS sent, COUNT(DISTINCT s.no_rawat) AS visits
                     FROM reg_periksa r
                     INNER JOIN {$table} s ON s.no_rawat = r.no_rawat
                     WHERE r.no_rawat >= ? AND r.no_rawat < ?
                       AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ?
                       AND r.stts <> 'Batal'
                       AND s.{$idCol} IS NOT NULL AND s.{$idCol} <> ''
                     GROUP BY bucket",
                    [$key, $bucketFormat, $prefixFrom, $prefixTo, $fromDate, $toDate]
                );

                foreach ($rows as $row) {
                    $collected->push($row);
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $collected;
    }

    /**
     * @return array{0: array<int, object>, 1: array<int, object>, 2: int, 3: int, 4: array<string, mixed>}
     */
    private function buildSatusehatCategories(Collection $rows, int $encounterSent, int $totalVisits): array
    {
        $byKey = $rows->groupBy(fn ($row) => (string) ($row->category ?? ''))->map(function (Collection $items): object {
            return (object) [
                'sent' => (int) $items->sum('sent'),
                'visits' => (int) $items->sum('visits'),
            ];
        });
        $metric = static function (string $key) use ($byKey): array {
            $row = $byKey->get($key);

            return [
                'sent' => (int) ($row->sent ?? 0),
                'visits' => (int) ($row->visits ?? 0),
            ];
        };

        $definitions = [
            [
                'key' => 'encounter',
                'label' => 'Encounter',
                'group' => 'Kunjungan',
                'description' => 'Data kunjungan & registrasi pasien',
                'tableHint' => 'satu_sehat_encounter',
                'override' => ['sent' => $encounterSent, 'visits' => $encounterSent],
            ],
            [
                'key' => 'condition',
                'label' => 'Condition (Diagnosis)',
                'group' => 'Klinis',
                'description' => 'Diagnosis klinis ICD-10 pasien',
                'tableHint' => 'satu_sehat_condition',
                'sources' => ['condition' => 'Diagnosis'],
            ],
            [
                'key' => 'observation_ttv',
                'label' => 'Observation TTV',
                'group' => 'Klinis',
                'description' => 'Observasi tanda vital (Respirasi, SpO2, Nadi, Suhu, Tensi, GCS, TB/BB/LP)',
                'tableHint' => 'satu_sehat_observationttv*',
                'sources' => [
                    'obs_ttv_respirasi' => 'Respirasi',
                    'obs_ttv_spo2' => 'SpO2',
                    'obs_ttv_kesadaran' => 'Kesadaran',
                    'obs_ttv_nadi' => 'Nadi',
                    'obs_ttv_suhu' => 'Suhu',
                    'obs_ttv_gcs' => 'GCS',
                    'obs_ttv_tensi' => 'Tensi',
                    'obs_ttv_tb' => 'Tinggi Badan',
                    'obs_ttv_bb' => 'Berat Badan',
                    'obs_ttv_lp' => 'Lingkar Perut',
                ],
                'visitAggregate' => 'max',
            ],
            [
                'key' => 'procedure',
                'label' => 'Procedure (Tindakan)',
                'group' => 'Klinis',
                'description' => 'Tindakan & prosedur medis ICD-9-CM',
                'tableHint' => 'satu_sehat_procedure',
                'sources' => ['procedure' => 'Tindakan'],
            ],
            [
                'key' => 'clinical_impression',
                'label' => 'Clinical Impression',
                'group' => 'Klinis',
                'description' => 'Penilaian klinis & asesmen dokter',
                'tableHint' => 'satu_sehat_clinicalimpression',
                'sources' => ['clinical_impression' => 'Clinical Impression'],
            ],
            [
                'key' => 'careplan',
                'label' => 'CarePlan',
                'group' => 'Klinis',
                'description' => 'Rencana perawatan & tindak lanjut pasien',
                'tableHint' => 'satu_sehat_careplan',
                'sources' => ['careplan' => 'CarePlan'],
            ],
            [
                'key' => 'medication_request',
                'label' => 'Medication Request',
                'group' => 'Farmasi',
                'description' => 'Permintaan resep obat non-racikan & racikan',
                'tableHint' => 'satu_sehat_medicationrequest*',
                'sources' => [
                    'medication_request' => 'Non-Racikan',
                    'medication_request_racikan' => 'Racikan',
                ],
                'visitAggregate' => 'max',
            ],
            [
                'key' => 'medication_statement',
                'label' => 'Medication Statement',
                'group' => 'Farmasi',
                'description' => 'Pernyataan / riwayat konsumsi obat pasien',
                'tableHint' => 'satu_sehat_medicationstatement*',
                'sources' => [
                    'medication_statement' => 'Non-Racikan',
                    'medication_statement_racikan' => 'Racikan',
                ],
                'visitAggregate' => 'max',
            ],
            [
                'key' => 'medication_dispense',
                'label' => 'Medication Dispense',
                'group' => 'Farmasi',
                'description' => 'Penyerahan / dispensing obat farmasi',
                'tableHint' => 'satu_sehat_medicationdispense',
                'sources' => ['medication_dispense' => 'Dispense'],
            ],
            [
                'key' => 'questionnaire_response',
                'label' => 'Questionnaire Response',
                'group' => 'Klinis',
                'description' => 'Kuesioner klinis & telaah resep farmasi',
                'tableHint' => 'satu_sehat_questionnaire*',
                'sources' => [
                    'questionnaire_response' => 'Klinis',
                    'questionnaire_farmasi' => 'Telaah Farmasi',
                ],
                'visitAggregate' => 'max',
            ],
            [
                'key' => 'service_request',
                'label' => 'ServiceRequest',
                'group' => 'Penunjang',
                'description' => 'Permintaan pemeriksaan Laboratorium & Radiologi',
                'tableHint' => 'satu_sehat_servicerequest_*',
                'sources' => [
                    'servicerequest_lab' => 'Laboratorium',
                    'servicerequest_radiologi' => 'Radiologi',
                ],
                'visitAggregate' => 'sum',
            ],
            [
                'key' => 'specimen',
                'label' => 'Specimen',
                'group' => 'Penunjang',
                'description' => 'Pengambilan spesimen Laboratorium & Radiologi',
                'tableHint' => 'satu_sehat_specimen_*',
                'sources' => [
                    'specimen_lab' => 'Laboratorium',
                    'specimen_radiologi' => 'Radiologi',
                ],
                'visitAggregate' => 'sum',
            ],
            [
                'key' => 'observation_penunjang',
                'label' => 'Observation Penunjang',
                'group' => 'Penunjang',
                'description' => 'Hasil observasi Laboratorium & Radiologi',
                'tableHint' => 'satu_sehat_observation_lab/rad',
                'sources' => [
                    'observation_lab' => 'Laboratorium',
                    'observation_radiologi' => 'Radiologi',
                ],
                'visitAggregate' => 'sum',
            ],
            [
                'key' => 'diagnostic_report',
                'label' => 'DiagnosticReport',
                'group' => 'Penunjang',
                'description' => 'Laporan diagnostik Laboratorium & Radiologi',
                'tableHint' => 'satu_sehat_diagnosticreport_*',
                'sources' => [
                    'diagnosticreport_lab' => 'Laboratorium',
                    'diagnosticreport_radiologi' => 'Radiologi',
                ],
                'visitAggregate' => 'sum',
            ],
            [
                'key' => 'diet',
                'label' => 'Diet / Nutrisi',
                'group' => 'Klinis',
                'description' => 'Permintaan diet & gizi pasien',
                'tableHint' => 'satu_sehat_diet',
                'sources' => ['diet' => 'Diet'],
            ],
            [
                'key' => 'allergy_intolerance',
                'label' => 'Allergy Intolerance',
                'group' => 'Klinis',
                'description' => 'Catatan alergi & intoleransi pasien',
                'tableHint' => 'satu_sehat_allergy_intolerance',
                'sources' => ['allergy' => 'Alergi'],
            ],
            [
                'key' => 'immunization',
                'label' => 'Immunization',
                'group' => 'Klinis',
                'description' => 'Data pemberian imunisasi / vaksinasi',
                'tableHint' => 'satu_sehat_immunization',
                'sources' => ['immunization' => 'Imunisasi'],
            ],
        ];

        $categories = collect($definitions)->map(function (array $def) use ($metric, $totalVisits): object {
            if (isset($def['override'])) {
                $sent = (int) $def['override']['sent'];
                $visits = (int) $def['override']['visits'];
                $subItems = [];
            } else {
                $sent = 0;
                $visits = 0;
                $subItems = [];
                $isMulti = count($def['sources']) > 1;
                $mode = $def['visitAggregate'] ?? 'max';
                foreach ($def['sources'] as $sourceKey => $sourceLabel) {
                    $m = $metric($sourceKey);
                    $sent += $m['sent'];
                    $visits = $mode === 'sum' ? ($visits + $m['visits']) : max($visits, $m['visits']);
                    if ($isMulti && $m['sent'] > 0) {
                        $subItems[] = (object) [
                            'label' => $sourceLabel,
                            'sent' => $m['sent'],
                            'visits' => $m['visits'],
                        ];
                    }
                }
            }

            if ($totalVisits > 0) {
                $visits = min($totalVisits, $visits);
            }
            $percentage = $totalVisits > 0 ? round(($visits / $totalVisits) * 100, 1) : 0.0;

            $isBasicResource = in_array($def['key'], ['encounter', 'condition'], true);

            return (object) [
                'key' => $def['key'],
                'label' => $def['label'],
                'group' => $def['group'],
                'resourceClass' => $isBasicResource ? 'Dasar' : 'Penunjang',
                'description' => $def['description'],
                'tableHint' => $def['tableHint'],
                'sent' => $sent,
                'visits' => $visits,
                'percentage' => $percentage,
                'subItems' => $subItems,
            ];
        })->values();

        $groupOrder = ['Kunjungan', 'Klinis', 'Farmasi', 'Penunjang'];
        $groups = collect($groupOrder)->map(function (string $group) use ($categories): object {
            $items = $categories->where('group', $group);

            return (object) [
                'group' => $group,
                'sent' => (int) $items->sum('sent'),
                'activeCount' => $items->filter(fn (object $item) => $item->sent > 0)->count(),
                'totalCount' => $items->count(),
            ];
        })->values();

        $totalAllResources = (int) $categories->sum('sent');
        $activeCategoriesCount = $categories->filter(fn (object $item) => $item->sent > 0)->count();

        $byKeyCat = $categories->keyBy('key');
        $conditionCat = $byKeyCat->get('condition');
        $encounterCat = $byKeyCat->get('encounter');
        $encounterPct = (float) ($encounterCat->percentage ?? ($totalVisits > 0 ? round(($encounterSent / $totalVisits) * 100, 1) : 0.0));
        $conditionSent = (int) ($conditionCat->sent ?? 0);
        $conditionVisits = (int) ($conditionCat->visits ?? 0);
        $conditionPct = (float) ($conditionCat->percentage ?? 0.0);
        $basicTotalSent = $encounterSent + $conditionSent;
        $basicAveragePct = round(($encounterPct + $conditionPct) / 2, 1);

        $supportingCats = $categories->where('resourceClass', 'Penunjang')->values();
        $supportingTotalSent = (int) $supportingCats->sum('sent');
        $supportingActiveCount = $supportingCats->filter(fn (object $item) => $item->sent > 0)->count();
        $hasSupportingResources = $supportingTotalSent > 0;
        $meetsBasicThreshold = $encounterPct > 50.0 && $conditionPct > 50.0;

        if ($totalAllResources === 0) {
            $categoryNumber = 5;
            $categoryTitle = 'Terdaftar · Belum Mengirim Data';
            $categoryDescription = 'Belum ada pengiriman data Resource Dasar maupun Resource Penunjang pada periode ini.';
            $categoryTone = 'slate';
        } elseif ($meetsBasicThreshold && $hasSupportingResources) {
            $categoryNumber = 1;
            $categoryTitle = 'Resource Dasar >50% + Penunjang Lengkap';
            $categoryDescription = 'Capaian Encounter & Condition melampaui 50% kunjungan disertai pengiriman Resource Penunjang aktif.';
            $categoryTone = 'emerald';
        } elseif ($meetsBasicThreshold) {
            $categoryNumber = 2;
            $categoryTitle = 'Resource Dasar >50% (Dasar Saja)';
            $categoryDescription = 'Capaian Encounter & Condition melampaui 50%, namun belum mengirimkan Resource Penunjang.';
            $categoryTone = 'sky';
        } elseif ($hasSupportingResources) {
            $categoryNumber = 3;
            $categoryTitle = 'Resource Dasar ≤50% + Penunjang';
            $categoryDescription = 'Pengiriman Resource Dasar dan Penunjang sudah berjalan, tingkatkan rasio Encounter & Condition agar >50%.';
            $categoryTone = 'amber';
        } else {
            $categoryNumber = 4;
            $categoryTitle = 'Resource Dasar ≤50% (Dasar Saja)';
            $categoryDescription = 'Baru mengirim sebagian Resource Dasar (≤50%) tanpa Resource Penunjang.';
            $categoryTone = 'rose';
        }

        $tiers = [
            ['number' => 1, 'label' => 'Kategori 1', 'rule' => 'Encounter & Condition >50% + Penunjang', 'active' => $categoryNumber === 1],
            ['number' => 2, 'label' => 'Kategori 2', 'rule' => 'Encounter & Condition >50% (Dasar Saja)', 'active' => $categoryNumber === 2],
            ['number' => 3, 'label' => 'Kategori 3', 'rule' => 'Encounter/Condition ≤50% + Penunjang', 'active' => $categoryNumber === 3],
            ['number' => 4, 'label' => 'Kategori 4', 'rule' => 'Encounter/Condition ≤50% (Dasar Saja)', 'active' => $categoryNumber === 4],
            ['number' => 5, 'label' => 'Kategori 5', 'rule' => 'Terdaftar · Belum Mengirim Data', 'active' => $categoryNumber === 5],
        ];

        $compliance = [
            'categoryNumber' => $categoryNumber,
            'categoryLabel' => "Kategori {$categoryNumber}",
            'categoryTitle' => $categoryTitle,
            'categoryDescription' => $categoryDescription,
            'tone' => $categoryTone,
            'meetsBasicThreshold' => $meetsBasicThreshold,
            'hasSupportingResources' => $hasSupportingResources,
            'basic' => [
                'totalSent' => $basicTotalSent,
                'encounterSent' => $encounterSent,
                'encounterPercentage' => $encounterPct,
                'conditionSent' => $conditionSent,
                'conditionVisits' => $conditionVisits,
                'conditionPercentage' => $conditionPct,
                'averagePercentage' => $basicAveragePct,
            ],
            'supporting' => [
                'totalSent' => $supportingTotalSent,
                'activeCategoriesCount' => $supportingActiveCount,
                'totalCategoriesCount' => $supportingCats->count(),
            ],
            'tiers' => $tiers,
        ];

        return [$categories->all(), $groups->all(), $totalAllResources, $activeCategoriesCount, $compliance];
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
