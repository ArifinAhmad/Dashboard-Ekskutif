<?php

namespace App\Services\Simrs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PharmacyReport
{
    private const TRANSACTIONS = [
        'hibah' => ['header' => 'hibah_obat_bhp', 'detail' => 'detailhibah_obat_bhp', 'key' => 'no_hibah', 'date' => 'tgl_hibah', 'quantity' => 'jumlah2', 'money' => 'subtotaldiakui'],
        'penjualan' => ['header' => 'penjualan', 'detail' => 'detailjual', 'key' => 'nota_jual', 'date' => 'tgl_jual', 'quantity' => 'jumlah', 'money' => 'total', 'where' => "h.status = 'Sudah Dibayar'"],
        'stok-keluar' => ['header' => 'pengeluaran_obat_bhp', 'detail' => 'detail_pengeluaran_obat_bhp', 'key' => 'no_keluar', 'date' => 'tanggal', 'quantity' => 'jumlah', 'money' => 'total'],
        'retur-pasien' => ['header' => 'returjual', 'detail' => 'detreturjual', 'key' => 'no_retur_jual', 'date' => 'tgl_retur', 'quantity' => 'jml_retur', 'money' => 'subtotal'],
    ];

    public function __construct(private ReadOnlySimrs $simrs) {}

    public function get(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'sisa-stok' => $this->stock(),
            'darurat-stok' => $this->defecta(),
            'kedaluwarsa' => $this->expired($from, $to),
            'hibah', 'penjualan', 'stok-keluar', 'retur-pasien' => $this->transaction($report, $from, $to),
            'pemberian-obat' => $this->medicineUsage($from, $to),
            'obat-per-poli' => $this->medicineBy('poli', $from, $to),
            'obat-per-dokter' => $this->medicineBy('dokter', $from, $to),
            'vendor-bulanan' => $this->vendors($from->year),
            default => ['summary' => [], 'sections' => []],
        };
    }

    private function stock(): array
    {
        $rawRows = $this->simrs->select(<<<'SQL'
            SELECT b.kode_brng, b.nama_brng, COALESCE(b.dasar, 0) AS harga,
                COALESCE(s.satuan, b.kode_sat, '-') AS satuan,
                COALESCE(j.nama, '-') AS jenis,
                COALESCE(k.nama, '-') AS kategori,
                COALESCE(g.nama, '-') AS golongan,
                st.kd_bangsal,
                TRIM(bg.nm_bangsal) AS lokasi,
                SUM(st.stok) AS stok,
                ROUND(SUM(st.stok) * COALESCE(b.dasar, 0), 2) AS nilai_aset
            FROM gudangbarang st
            INNER JOIN bangsal bg ON bg.kd_bangsal = st.kd_bangsal
                AND bg.status = '1' AND bg.kd_bangsal <> '-'
            INNER JOIN databarang b ON b.kode_brng = st.kode_brng
                AND b.status = '1'
            LEFT JOIN jenis j ON b.kdjns = j.kdjns
            LEFT JOIN kategori_barang k ON b.kode_kategori = k.kode
            LEFT JOIN golongan_barang g ON b.kode_golongan = g.kode
            LEFT JOIN kodesatuan s ON b.kode_sat = s.kode_sat
            WHERE st.no_batch = '' AND st.no_faktur = ''
            GROUP BY b.kode_brng, b.nama_brng, b.dasar, s.satuan, b.kode_sat,
                j.nama, k.nama, g.nama, st.kd_bangsal, bg.nm_bangsal
            HAVING SUM(st.stok) > 0
            ORDER BY lokasi ASC, nilai_aset DESC, b.kode_brng ASC
        SQL);

        // Consolidate identical depot names (case-insensitive / trimmed) so duplicate depots never appear separately.
        $normalizedRows = collect($rawRows)->map(function (object $row): object {
            $depoName = $this->normalizeDepoName((string) ($row->lokasi ?? ''));
            $stok = (float) ($row->stok ?? 0);
            $harga = (float) ($row->harga ?? 0);
            $nilaiAset = isset($row->nilai_aset) ? (float) $row->nilai_aset : round($stok * $harga, 2);

            return (object) [
                'kode_brng' => (string) ($row->kode_brng ?? ''),
                'nama_brng' => (string) ($row->nama_brng ?? ''),
                'jenis' => (string) ($row->jenis ?? '-'),
                'kategori' => (string) ($row->kategori ?? '-'),
                'golongan' => (string) ($row->golongan ?? '-'),
                'satuan' => (string) ($row->satuan ?? '-'),
                'harga' => $harga,
                'lokasi_key' => mb_strtolower($depoName, 'UTF-8'),
                'lokasi' => $depoName,
                'stok' => $stok,
                'nilai_aset' => round($nilaiAset, 2),
            ];
        })->filter(fn (object $row) => $row->stok > 0)->values();

        // Merge same (item + normalized depo name) rows if two bangsal codes shared the exact same name.
        $itemDepoRows = $normalizedRows
            ->groupBy(fn (object $row) => $row->lokasi_key.'|'.$row->kode_brng)
            ->map(function (Collection $items): object {
                $first = $items->first();
                $stok = round((float) $items->sum('stok'), 2);
                $nilaiAset = round((float) $items->sum('nilai_aset'), 2);

                return (object) [
                    'lokasi' => $first->lokasi,
                    'lokasi_key' => $first->lokasi_key,
                    'kode_brng' => $first->kode_brng,
                    'nama_brng' => $first->nama_brng,
                    'jenis' => $first->jenis,
                    'kategori' => $first->kategori,
                    'golongan' => $first->golongan,
                    'satuan' => $first->satuan,
                    'harga' => $first->harga,
                    'stok' => $stok,
                    'nilai_aset' => $nilaiAset,
                ];
            })
            ->sortByDesc('nilai_aset')
            ->values();

        $byDepo = $itemDepoRows
            ->groupBy('lokasi_key')
            ->map(fn (Collection $items): object => (object) [
                'lokasi' => $items->first()->lokasi,
                'jumlah_item' => $items->pluck('kode_brng')->unique()->count(),
                'stok' => round((float) $items->sum('stok'), 2),
                'nilai_aset' => round((float) $items->sum('nilai_aset'), 2),
            ])
            ->sortByDesc('nilai_aset')
            ->values();

        $groupAsset = fn (string $field): Collection => $itemDepoRows
            ->groupBy($field)
            ->map(fn (Collection $items, string $label): object => (object) [
                'label' => $label !== '' ? $label : '-',
                'jumlah_item' => $items->pluck('kode_brng')->unique()->count(),
                'stok' => round((float) $items->sum('stok'), 2),
                'nilai_aset' => round((float) $items->sum('nilai_aset'), 2),
            ])
            ->sortByDesc('nilai_aset')
            ->values();

        $totalStok = round((float) $byDepo->sum('stok'), 2);
        $totalNilaiAset = round((float) $byDepo->sum('nilai_aset'), 2);
        $uniqueItems = $itemDepoRows->pluck('kode_brng')->unique()->count();

        return [
            'summary' => [
                'Jumlah Depo' => $byDepo->count(),
                'Jumlah Item Aktif' => $uniqueItems,
                'Total Stok' => $totalStok,
                'Total Nilai Aset' => $totalNilaiAset,
            ],
            'summary_formats' => [
                'Jumlah Depo' => 'number',
                'Jumlah Item Aktif' => 'number',
                'Total Stok' => 'number',
                'Total Nilai Aset' => 'currency',
            ],
            'sections' => [
                [
                    'title' => 'Rekap Sisa Stok & Nilai Aset per Depo',
                    'columns' => [
                        'lokasi' => 'Depo / Lokasi',
                        'jumlah_item' => 'Jumlah Item',
                        'stok' => 'Total Stok',
                        'nilai_aset' => 'Nilai Aset',
                    ],
                    'formats' => [
                        'jumlah_item' => 'number',
                        'stok' => 'number',
                        'nilai_aset' => 'currency',
                    ],
                    'rows' => $byDepo,
                ],
                [
                    'title' => 'Rekap Nilai Aset per Jenis',
                    'columns' => ['label' => 'Jenis', 'jumlah_item' => 'Jumlah Item', 'stok' => 'Total Stok', 'nilai_aset' => 'Nilai Aset'],
                    'formats' => ['jumlah_item' => 'number', 'stok' => 'number', 'nilai_aset' => 'currency'],
                    'rows' => $groupAsset('jenis'),
                ],
                [
                    'title' => 'Rekap Nilai Aset per Kategori',
                    'columns' => ['label' => 'Kategori', 'jumlah_item' => 'Jumlah Item', 'stok' => 'Total Stok', 'nilai_aset' => 'Nilai Aset'],
                    'formats' => ['jumlah_item' => 'number', 'stok' => 'number', 'nilai_aset' => 'currency'],
                    'rows' => $groupAsset('kategori'),
                ],
                [
                    'title' => 'Rekap Nilai Aset per Golongan',
                    'columns' => ['label' => 'Golongan', 'jumlah_item' => 'Jumlah Item', 'stok' => 'Total Stok', 'nilai_aset' => 'Nilai Aset'],
                    'formats' => ['jumlah_item' => 'number', 'stok' => 'number', 'nilai_aset' => 'currency'],
                    'rows' => $groupAsset('golongan'),
                ],
                [
                    'title' => 'Rincian Sisa Stok per Barang & Depo',
                    'columns' => [
                        'lokasi' => 'Lokasi / Depo',
                        'kode_brng' => 'Kode',
                        'nama_brng' => 'Nama Barang',
                        'jenis' => 'Jenis',
                        'kategori' => 'Kategori',
                        'golongan' => 'Golongan',
                        'satuan' => 'Satuan',
                        'harga' => 'Harga Dasar',
                        'stok' => 'Stok',
                        'nilai_aset' => 'Nilai Aset',
                    ],
                    'formats' => ['harga' => 'currency', 'stok' => 'number', 'nilai_aset' => 'currency'],
                    'rows' => $itemDepoRows,
                ],
            ],
        ];
    }

    private function defecta(): array
    {
        $rows = $this->simrs->select(<<<'SQL'
            SELECT b.kode_brng, b.nama_brng,
                COALESCE(s.satuan, b.kode_sat, '-') AS satuan,
                COALESCE(j.nama, '-') AS jenis,
                COALESCE(b.stokminimal, 0) AS minimal,
                COALESCE(st.stok, 0) AS saat_ini,
                GREATEST(COALESCE(b.stokminimal, 0) - COALESCE(st.stok, 0), 0) AS kekurangan,
                CASE
                    WHEN COALESCE(st.stok, 0) <= 0 THEN 'Stok Habis'
                    WHEN COALESCE(st.stok, 0) < COALESCE(b.stokminimal, 0) THEN 'Di Bawah Minimal'
                    ELSE 'Tepat Batas Minimal'
                END AS status_stok,
                COALESCE(st.lokasi, 'Tidak ada stok di depo aktif') AS lokasi
            FROM databarang b
            LEFT JOIN kodesatuan s ON b.kode_sat = s.kode_sat
            LEFT JOIN jenis j ON b.kdjns = j.kdjns
            LEFT JOIN (
                SELECT gb.kode_brng,
                    SUM(gb.stok) AS stok,
                    GROUP_CONCAT(DISTINCT CASE WHEN gb.stok > 0 THEN CONCAT(TRIM(bg.nm_bangsal), ' (', ROUND(gb.stok, 0), ')') END ORDER BY bg.nm_bangsal SEPARATOR ', ') AS lokasi
                FROM gudangbarang gb
                INNER JOIN bangsal bg ON bg.kd_bangsal = gb.kd_bangsal
                WHERE bg.status = '1' AND bg.kd_bangsal <> '-' AND gb.no_batch = '' AND gb.no_faktur = ''
                GROUP BY gb.kode_brng
            ) st ON st.kode_brng = b.kode_brng
            WHERE b.status = '1'
                AND COALESCE(st.stok, 0) <= COALESCE(b.stokminimal, 0)
            ORDER BY kekurangan DESC, saat_ini ASC, b.nama_brng ASC
        SQL);

        $outOfStock = $rows->filter(fn (object $row) => (float) ($row->saat_ini ?? 0) <= 0)->count();
        $belowMin = $rows->filter(fn (object $row) => (float) ($row->saat_ini ?? 0) > 0 && (float) ($row->saat_ini ?? 0) < (float) ($row->minimal ?? 0))->count();
        $totalDeficit = round((float) $rows->sum(fn (object $row) => max(0, (float) ($row->minimal ?? 0) - (float) ($row->saat_ini ?? 0))), 2);

        return [
            'summary' => [
                'Item Darurat Stok' => $rows->count(),
                'Stok Habis (0)' => $outOfStock,
                'Di Bawah Minimal' => $belowMin,
                'Total Kekurangan' => $totalDeficit,
            ],
            'summary_formats' => [
                'Item Darurat Stok' => 'number',
                'Stok Habis (0)' => 'number',
                'Di Bawah Minimal' => 'number',
                'Total Kekurangan' => 'number',
            ],
            'sections' => [[
                'title' => 'Defecta / Darurat Stok (Stok Saat Ini vs Batas Minimal)',
                'columns' => [
                    'kode_brng' => 'Kode',
                    'nama_brng' => 'Nama Barang',
                    'jenis' => 'Jenis',
                    'satuan' => 'Satuan',
                    'saat_ini' => 'Stok Saat Ini',
                    'minimal' => 'Batas Minimal',
                    'kekurangan' => 'Kekurangan',
                    'status_stok' => 'Status',
                    'lokasi' => 'Lokasi / Depo',
                ],
                'formats' => [
                    'saat_ini' => 'number',
                    'minimal' => 'number',
                    'kekurangan' => 'number',
                ],
                'rows' => $rows,
            ]],
        ];
    }

    private function expired(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $end = $from->addMonths(3)->toDateString();
        $rows = $this->simrs->select(<<<'SQL'
            SELECT b.no_batch, b.kode_brng, d.nama_brng, s.satuan, b.tgl_beli,
                b.tgl_kadaluarsa, DATEDIFF(b.tgl_kadaluarsa, ?) AS sisa_hari,
                b.asal, b.no_faktur, b.dasar, b.jumlahbeli, b.sisa,
                GROUP_CONCAT(DISTINCT bg.nm_bangsal ORDER BY bg.nm_bangsal SEPARATOR ', ') AS lokasi
            FROM data_batch b
            INNER JOIN databarang d ON b.kode_brng = d.kode_brng
            INNER JOIN kodesatuan s ON d.kode_sat = s.kode_sat
            LEFT JOIN gudangbarang gb ON gb.kode_brng=b.kode_brng AND gb.no_batch=b.no_batch AND gb.no_faktur=b.no_faktur AND gb.stok>0
            LEFT JOIN bangsal bg ON bg.kd_bangsal=gb.kd_bangsal AND bg.status='1'
            WHERE b.tgl_kadaluarsa BETWEEN ? AND ?
            GROUP BY b.no_batch, b.kode_brng, d.nama_brng, s.satuan, b.tgl_beli, b.tgl_kadaluarsa, b.asal, b.no_faktur, b.dasar, b.jumlahbeli, b.sisa
            ORDER BY b.tgl_kadaluarsa
        SQL, [$from->toDateString(), $from->toDateString(), $end]);

        return [
            'summary' => [
                'Batch akan kedaluwarsa' => $rows->count(),
                'Item obat terdampak' => $rows->pluck('kode_brng')->unique()->count(),
                'Sisa kuantitas' => round((float) $rows->sum('sisa'), 2),
            ],
            'summary_formats' => [
                'Batch akan kedaluwarsa' => 'number',
                'Item obat terdampak' => 'number',
                'Sisa kuantitas' => 'number',
            ],
            'sections' => [[
                'title' => 'Kedaluwarsa tiga bulan ke depan',
                'columns' => [
                    'kode_brng' => 'Kode Obat',
                    'nama_brng' => 'Nama Obat',
                    'no_batch' => 'No. Batch',
                    'lokasi' => 'Lokasi / Depo',
                    'satuan' => 'Satuan',
                    'tgl_beli' => 'Tgl Datang',
                    'tgl_kadaluarsa' => 'Kedaluwarsa',
                    'sisa_hari' => 'Sisa Hari',
                    'asal' => 'Asal',
                    'no_faktur' => 'No. Faktur',
                    'dasar' => 'Harga Dasar',
                    'jumlahbeli' => 'Jumlah Beli',
                    'sisa' => 'Sisa',
                ],
                'formats' => ['dasar' => 'currency', 'jumlahbeli' => 'number', 'sisa' => 'number', 'sisa_hari' => 'number'],
                'rows' => $rows,
            ]],
        ];
    }

    private function transaction(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $config = self::TRANSACTIONS[$report];
        $extraWhere = isset($config['where']) ? " AND {$config['where']}" : '';
        $rows = $this->simrs->select("SELECT d.kode_brng, b.nama_brng, s.satuan, j.nama AS jenis, g.nama AS golongan, k.nama AS kategori, SUM(d.{$config['quantity']}) AS jumlah, SUM(d.{$config['money']}) AS total FROM {$config['header']} h INNER JOIN {$config['detail']} d ON d.{$config['key']} = h.{$config['key']} INNER JOIN databarang b ON b.kode_brng = d.kode_brng INNER JOIN kodesatuan s ON s.kode_sat = b.kode_sat INNER JOIN jenis j ON j.kdjns = b.kdjns INNER JOIN golongan_barang g ON g.kode = b.kode_golongan INNER JOIN kategori_barang k ON k.kode = b.kode_kategori WHERE h.{$config['date']} >= ? AND h.{$config['date']} < ? {$extraWhere} GROUP BY d.kode_brng, b.nama_brng, s.satuan, j.nama, g.nama, k.nama ORDER BY b.nama_brng", [$from->toDateString(), $to->addDay()->toDateString()]);

        return $this->itemReport('Rincian transaksi', $rows);
    }

    private function medicineUsage(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->simrs->select(<<<'SQL'
            SELECT d.kode_brng, b.nama_brng, s.satuan, j.nama AS jenis, g.nama AS golongan, k.nama AS kategori,
                SUM(d.jml) AS jumlah, SUM(d.total) AS total
            FROM detail_pemberian_obat d INNER JOIN databarang b ON b.kode_brng = d.kode_brng
            INNER JOIN kodesatuan s ON s.kode_sat = b.kode_sat INNER JOIN jenis j ON j.kdjns = b.kdjns
            INNER JOIN golongan_barang g ON g.kode = b.kode_golongan INNER JOIN kategori_barang k ON k.kode = b.kode_kategori
            WHERE d.tgl_perawatan >= ? AND d.tgl_perawatan < ?
            GROUP BY d.kode_brng, b.nama_brng, s.satuan, j.nama, g.nama, k.nama ORDER BY b.nama_brng
        SQL, [$from->toDateString(), $to->addDay()->toDateString()]);

        return $this->itemReport('Pemberian obat, alkes, dan BHP', $rows);
    }

    private function medicineBy(string $dimension, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $isClinic = $dimension === 'poli';
        $fromDate = $from->toDateString();
        $toDate = $to->addDay()->toDateString();
        $noRawatFrom = $from->subDay()->format('Y/m/d').'/';
        $noRawatTo = $to->addDays(2)->format('Y/m/d').'/';
        $pkBindings = [$noRawatFrom, $noRawatTo, $fromDate, $toDate];
        $dates = [$fromDate, $toDate];

        if ($isClinic) {
            $rows = $this->simrs->select(
                "SELECT x.kd_poli AS kode, x.nm_poli AS unit, b.kode_brng, b.nama_brng, COALESCE(s.satuan, b.kode_sat, '-') AS satuan, d.status, SUM(d.jml) AS jumlah, SUM(d.total - COALESCE(d.embalase, 0) - COALESCE(d.tuslah, 0)) AS biaya_obat, SUM(COALESCE(d.embalase, 0)) AS embalase, SUM(COALESCE(d.tuslah, 0)) AS tuslah, SUM(d.total) AS total FROM reg_periksa r INNER JOIN detail_pemberian_obat d ON d.no_rawat = r.no_rawat AND d.status = 'Ralan' INNER JOIN poliklinik x ON x.kd_poli = r.kd_poli INNER JOIN databarang b ON b.kode_brng = d.kode_brng LEFT JOIN kodesatuan s ON s.kode_sat = b.kode_sat WHERE r.no_rawat >= ? AND r.no_rawat < ? AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ? GROUP BY x.kd_poli, x.nm_poli, b.kode_brng, b.nama_brng, s.satuan, b.kode_sat, d.status ORDER BY unit, b.nama_brng",
                $pkBindings
            );
            $all = $this->combineMedicineRows($rows);
            $datasets = ['Obat per poliklinik' => $all];
        } else {
            $outpatientRows = $this->simrs->select(
                "SELECT x.kd_dokter AS kode, x.nm_dokter AS unit, b.kode_brng, b.nama_brng, COALESCE(s.satuan, b.kode_sat, '-') AS satuan, 'Ralan' AS status, SUM(d.jml) AS jumlah, SUM(d.total - COALESCE(d.embalase, 0) - COALESCE(d.tuslah, 0)) AS biaya_obat, SUM(COALESCE(d.embalase, 0)) AS embalase, SUM(COALESCE(d.tuslah, 0)) AS tuslah, SUM(d.total) AS total FROM reg_periksa r INNER JOIN detail_pemberian_obat d ON d.no_rawat = r.no_rawat AND d.status = 'Ralan' INNER JOIN dokter x ON x.kd_dokter = r.kd_dokter INNER JOIN databarang b ON b.kode_brng = d.kode_brng LEFT JOIN kodesatuan s ON s.kode_sat = b.kode_sat WHERE r.no_rawat >= ? AND r.no_rawat < ? AND r.tgl_registrasi >= ? AND r.tgl_registrasi < ? GROUP BY x.kd_dokter, x.nm_dokter, b.kode_brng, b.nama_brng, s.satuan, b.kode_sat ORDER BY unit, b.nama_brng",
                $pkBindings
            );
            $inpatientRows = $this->simrs->select(
                "SELECT x.kd_dokter AS kode, x.nm_dokter AS unit, b.kode_brng, b.nama_brng, COALESCE(s.satuan, b.kode_sat, '-') AS satuan, 'Ranap' AS status, SUM(sop.jumlah) AS jumlah, SUM(sop.jumlah * COALESCE(b.dasar, 0)) AS biaya_obat, 0 AS embalase, 0 AS tuslah, SUM(sop.jumlah * COALESCE(b.dasar, 0)) AS total FROM stok_obat_pasien sop INNER JOIN reg_periksa r ON r.no_rawat = sop.no_rawat INNER JOIN dokter x ON x.kd_dokter = r.kd_dokter INNER JOIN databarang b ON b.kode_brng = sop.kode_brng LEFT JOIN kodesatuan s ON s.kode_sat = b.kode_sat WHERE sop.tanggal >= ? AND sop.tanggal < ? GROUP BY x.kd_dokter, x.nm_dokter, b.kode_brng, b.nama_brng, s.satuan, b.kode_sat ORDER BY unit, b.nama_brng",
                $dates
            );
            $all = $this->combineMedicineRows($outpatientRows->concat($inpatientRows));
            $datasets = [
                'Obat per dokter - Semua' => $all,
                'Obat per dokter - Rawat Jalan' => $this->combineMedicineRows($outpatientRows),
                'Obat per dokter - Rawat Inap' => $this->combineMedicineRows($inpatientRows),
            ];
        }
        $columns = [
            'kode' => 'Kode',
            'unit' => $isClinic ? 'Poliklinik' : 'Dokter',
            'kode_brng' => 'Kode Obat',
            'nama_brng' => 'Nama Obat',
            'satuan' => 'Satuan',
            'jumlah' => 'Jumlah Keluar',
            'biaya_obat' => 'Biaya Obat',
            'embalase' => 'Embalase',
            'tuslah' => 'Tuslah',
            'total' => 'Total',
        ];
        $formats = ['jumlah' => 'number', 'biaya_obat' => 'currency', 'embalase' => 'currency', 'tuslah' => 'currency', 'total' => 'currency'];
        $sections = collect($datasets)->map(fn ($items, $title) => ['title' => $title, 'columns' => $columns, 'formats' => $formats, 'rows' => $items])->values()->all();

        return [
            'summary' => [
                'Jumlah item-unit' => $all->count(),
                'Total Obat Keluar' => round((float) $all->sum('jumlah'), 2),
                'Total' => round((float) $all->sum('total'), 2),
            ],
            'summary_formats' => [
                'Jumlah item-unit' => 'number',
                'Total Obat Keluar' => 'number',
                'Total' => 'currency',
            ],
            'sections' => $sections,
        ];
    }

    private function combineMedicineRows($rows): Collection
    {
        return collect($rows)->groupBy(fn ($row) => $row->kode.'|'.$row->kode_brng)->map(function ($items) {
            $first = $items->first();

            return (object) [
                'kode' => $first->kode,
                'unit' => $first->unit,
                'kode_brng' => $first->kode_brng,
                'nama_brng' => $first->nama_brng,
                'satuan' => $first->satuan ?? '-',
                'jumlah' => (float) $items->sum('jumlah'),
                'biaya_obat' => (float) $items->sum('biaya_obat'),
                'embalase' => (float) $items->sum('embalase'),
                'tuslah' => (float) $items->sum('tuslah'),
                'total' => (float) $items->sum('total'),
            ];
        })->sortBy(fn ($row) => mb_strtolower($row->unit.'|'.$row->nama_brng))->values();
    }

    private function vendors(int $year): array
    {
        $monthCases = collect(range(1, 12))->map(fn ($month) => "COALESCE(SUM(CASE WHEN a.bulan = {$month} THEN a.total ELSE 0 END), 0) AS bulan_{$month}")->implode(', ');
        $rows = $this->simrs->select("SELECT s.kode_suplier, s.nama_suplier, {$monthCases}, COALESCE(SUM(a.total), 0) AS total FROM datasuplier s LEFT JOIN (SELECT p.kode_suplier, MONTH(p.tgl_pesan) AS bulan, SUM(d.total) AS total FROM pemesanan p INNER JOIN detailpesan d ON d.no_faktur = p.no_faktur WHERE p.tgl_pesan >= ? AND p.tgl_pesan < ? GROUP BY p.kode_suplier, MONTH(p.tgl_pesan)) a ON a.kode_suplier = s.kode_suplier GROUP BY s.kode_suplier, s.nama_suplier HAVING total > 0 ORDER BY s.nama_suplier", ["{$year}-01-01", ($year + 1).'-01-01']);
        $columns = ['kode_suplier' => 'Kode', 'nama_suplier' => 'Vendor'];
        $formats = ['total' => 'currency'];
        foreach (['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'] as $index => $label) {
            $columns['bulan_'.($index + 1)] = $label;
            $formats['bulan_'.($index + 1)] = 'currency';
        }
        $columns['total'] = 'Total';

        return [
            'summary' => ['Jumlah vendor' => $rows->count(), 'Total penerimaan' => $rows->sum('total')],
            'summary_formats' => ['Jumlah vendor' => 'number', 'Total penerimaan' => 'currency'],
            'sections' => [['title' => "Penerimaan vendor {$year}", 'columns' => $columns, 'formats' => $formats, 'rows' => $rows]],
        ];
    }

    private function itemReport(string $title, $rows): array
    {
        $columns = ['kode_brng' => 'Kode', 'nama_brng' => 'Nama Barang', 'jenis' => 'Jenis', 'kategori' => 'Kategori', 'golongan' => 'Golongan', 'satuan' => 'Satuan', 'jumlah' => 'Jumlah Keluar', 'total' => 'Total'];
        $formats = ['jumlah' => 'number', 'total' => 'currency'];

        $subtotal = fn (string $key) => $rows->groupBy($key)->map(fn ($items, $label) => (object) [
            'label' => $label !== '' ? $label : '-',
            'jumlah' => round((float) $items->sum('jumlah'), 2),
            'total' => round((float) $items->sum('total'), 2),
        ])->sortByDesc('total')->values();

        $subtotalColumns = ['label' => 'Kategori', 'jumlah' => 'Jumlah Keluar', 'total' => 'Total Nilai'];
        $subtotalFormats = ['jumlah' => 'number', 'total' => 'currency'];

        return [
            'summary' => [
                'Jumlah item' => $rows->count(),
                'Total kuantitas' => round((float) $rows->sum('jumlah'), 2),
                'Total nilai' => round((float) $rows->sum('total'), 2),
            ],
            'summary_formats' => [
                'Jumlah item' => 'number',
                'Total kuantitas' => 'number',
                'Total nilai' => 'currency',
            ],
            'sections' => [
                ['title' => $title, 'columns' => $columns, 'formats' => $formats, 'rows' => $rows],
                ['title' => 'Nilai berdasarkan jenis', 'columns' => $subtotalColumns, 'formats' => $subtotalFormats, 'rows' => $subtotal('jenis')],
                ['title' => 'Nilai berdasarkan golongan', 'columns' => $subtotalColumns, 'formats' => $subtotalFormats, 'rows' => $subtotal('golongan')],
                ['title' => 'Nilai berdasarkan kategori', 'columns' => $subtotalColumns, 'formats' => $subtotalFormats, 'rows' => $subtotal('kategori')],
                ['title' => '10 kuantitas tertinggi', 'columns' => $columns, 'formats' => $formats, 'rows' => $rows->sortByDesc('jumlah')->take(10)->values()],
                ['title' => '10 nilai tertinggi', 'columns' => $columns, 'formats' => $formats, 'rows' => $rows->sortByDesc('total')->take(10)->values()],
            ],
        ];
    }

    private function normalizeDepoName(string $name): string
    {
        $cleaned = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return $cleaned !== '' ? $cleaned : 'Tanpa Lokasi';
    }
}
