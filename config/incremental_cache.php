<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dataset Incremental Delta Sync (Read-Only SIMRS Khanza)
    |--------------------------------------------------------------------------
    |
    | Setiap dataset didefinisikan dengan Primary Key unik, kolom watermark
    | (timestamp/tanggal), query Initial Load, dan query Delta Sync agar
    | scheduler 10 menit hanya menarik data yang bertambah atau berubah.
    |
    */
    'datasets' => [
        'reg_periksa' => [
            'label' => 'Registrasi Pelayanan (Ralan & IGD)',
            'primary_key' => 'no_rawat',
            'watermark_column' => 'watermark',
            'affected_modules' => ['dashboard', 'pelayanan', 'mutu'],
            'initial_sql' => <<<'SQL'
                SELECT
                    r.no_rawat,
                    r.no_rkm_medis,
                    r.tgl_registrasi,
                    r.jam_reg,
                    r.kd_dokter,
                    r.kd_poli,
                    r.kd_pj,
                    r.stts,
                    r.stts_daftar,
                    r.status_lanjut,
                    r.status_bayar,
                    CONCAT(r.tgl_registrasi, ' ', r.jam_reg) AS watermark
                FROM reg_periksa r
                WHERE r.tgl_registrasi >= ?
                ORDER BY watermark ASC, r.no_rawat ASC
            SQL,
            'delta_sql' => <<<'SQL'
                SELECT
                    r.no_rawat,
                    r.no_rkm_medis,
                    r.tgl_registrasi,
                    r.jam_reg,
                    r.kd_dokter,
                    r.kd_poli,
                    r.kd_pj,
                    r.stts,
                    r.stts_daftar,
                    r.status_lanjut,
                    r.status_bayar,
                    CONCAT(r.tgl_registrasi, ' ', r.jam_reg) AS watermark
                FROM reg_periksa r
                WHERE CONCAT(r.tgl_registrasi, ' ', r.jam_reg) > ?
                ORDER BY watermark ASC, r.no_rawat ASC
            SQL,
        ],

        'kamar_inap' => [
            'label' => 'Rawat Inap (Kamar Inap)',
            'primary_key' => 'record_key',
            'watermark_column' => 'watermark',
            'affected_modules' => ['dashboard', 'pelayanan', 'mutu'],
            'initial_sql' => <<<'SQL'
                SELECT
                    CONCAT(ki.no_rawat, '|', ki.kd_kamar, '|', ki.tgl_masuk, '|', ki.jam_masuk) AS record_key,
                    ki.no_rawat,
                    ki.kd_kamar,
                    ki.tgl_masuk,
                    ki.jam_masuk,
                    ki.tgl_keluar,
                    ki.jam_keluar,
                    ki.stts_pulang,
                    ki.lama,
                    CASE
                        WHEN ki.tgl_keluar <> '0000-00-00' AND CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar) > CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                            THEN CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar)
                        ELSE CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                    END AS watermark
                FROM kamar_inap ki
                WHERE ki.tgl_keluar = '0000-00-00' OR ki.tgl_masuk >= ? OR ki.tgl_keluar >= ?
                ORDER BY watermark ASC, ki.no_rawat ASC
            SQL,
            'initial_binding_repeats' => 2,
            'delta_sql' => <<<'SQL'
                SELECT
                    CONCAT(ki.no_rawat, '|', ki.kd_kamar, '|', ki.tgl_masuk, '|', ki.jam_masuk) AS record_key,
                    ki.no_rawat,
                    ki.kd_kamar,
                    ki.tgl_masuk,
                    ki.jam_masuk,
                    ki.tgl_keluar,
                    ki.jam_keluar,
                    ki.stts_pulang,
                    ki.lama,
                    CASE
                        WHEN ki.tgl_keluar <> '0000-00-00' AND CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar) > CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                            THEN CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar)
                        ELSE CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                    END AS watermark
                FROM kamar_inap ki
                WHERE (
                    CASE
                        WHEN ki.tgl_keluar <> '0000-00-00' AND CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar) > CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                            THEN CONCAT(ki.tgl_keluar, ' ', ki.jam_keluar)
                        ELSE CONCAT(ki.tgl_masuk, ' ', ki.jam_masuk)
                    END
                ) > ?
                ORDER BY watermark ASC, ki.no_rawat ASC
            SQL,
        ],

        'pendapatan_harian' => [
            'label' => 'Pendapatan Harian (Nota Ralan, Ranap, Farmasi, Deposit)',
            'primary_key' => 'tanggal',
            'watermark_column' => 'watermark',
            'affected_modules' => ['dashboard', 'kasir', 'keuangan'],
            'date_watermark' => true,
            'initial_sql' => <<<'SQL'
                SELECT x.tanggal,
                    SUM(x.rawat_jalan) AS rawat_jalan,
                    SUM(x.rawat_inap) AS rawat_inap,
                    SUM(x.farmasi) AS farmasi,
                    SUM(x.lainnya) AS lainnya,
                    SUM(x.total) AS total,
                    x.tanggal AS watermark
                FROM (
                    SELECT DATE(n.tanggal) AS tanggal, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, 0 AS farmasi, 0 AS lainnya, SUM(d.besar_bayar) AS total
                    FROM detail_nota_jalan d INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat
                    WHERE n.tanggal >= ? GROUP BY DATE(n.tanggal)
                    UNION ALL
                    SELECT DATE(n.tanggal), 0, SUM(d.besar_bayar), 0, 0, SUM(d.besar_bayar)
                    FROM detail_nota_inap d INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat
                    WHERE n.tanggal >= ? GROUP BY DATE(n.tanggal)
                    UNION ALL
                    SELECT DATE(p.tgl_jual), 0, 0, SUM(d.total), 0, SUM(d.total)
                    FROM penjualan p INNER JOIN detailjual d ON d.nota_jual = p.nota_jual
                    WHERE p.tgl_jual >= ? AND p.status = 'Sudah Dibayar' GROUP BY DATE(p.tgl_jual)
                    UNION ALL
                    SELECT DATE(d.tgl_deposit), 0, 0, 0, SUM(d.besar_deposit), SUM(d.besar_deposit)
                    FROM deposit d
                    WHERE d.tgl_deposit >= ? GROUP BY DATE(d.tgl_deposit)
                ) x
                GROUP BY x.tanggal
                ORDER BY x.tanggal ASC
            SQL,
            'initial_binding_repeats' => 4,
            'delta_sql' => <<<'SQL'
                SELECT x.tanggal,
                    SUM(x.rawat_jalan) AS rawat_jalan,
                    SUM(x.rawat_inap) AS rawat_inap,
                    SUM(x.farmasi) AS farmasi,
                    SUM(x.lainnya) AS lainnya,
                    SUM(x.total) AS total,
                    x.tanggal AS watermark
                FROM (
                    SELECT DATE(n.tanggal) AS tanggal, SUM(d.besar_bayar) AS rawat_jalan, 0 AS rawat_inap, 0 AS farmasi, 0 AS lainnya, SUM(d.besar_bayar) AS total
                    FROM detail_nota_jalan d INNER JOIN nota_jalan n ON n.no_rawat = d.no_rawat
                    WHERE n.tanggal >= ? GROUP BY DATE(n.tanggal)
                    UNION ALL
                    SELECT DATE(n.tanggal), 0, SUM(d.besar_bayar), 0, 0, SUM(d.besar_bayar)
                    FROM detail_nota_inap d INNER JOIN nota_inap n ON n.no_rawat = d.no_rawat
                    WHERE n.tanggal >= ? GROUP BY DATE(n.tanggal)
                    UNION ALL
                    SELECT DATE(p.tgl_jual), 0, 0, SUM(d.total), 0, SUM(d.total)
                    FROM penjualan p INNER JOIN detailjual d ON d.nota_jual = p.nota_jual
                    WHERE p.tgl_jual >= ? AND p.status = 'Sudah Dibayar' GROUP BY DATE(p.tgl_jual)
                    UNION ALL
                    SELECT DATE(d.tgl_deposit), 0, 0, 0, SUM(d.besar_deposit), SUM(d.besar_deposit)
                    FROM deposit d
                    WHERE d.tgl_deposit >= ? GROUP BY DATE(d.tgl_deposit)
                ) x
                GROUP BY x.tanggal
                ORDER BY x.tanggal ASC
            SQL,
            'delta_binding_repeats' => 4,
        ],

        'pemberian_obat' => [
            'label' => 'Pemberian Obat, Alkes & BHP (Agregat Harian)',
            'primary_key' => 'record_key',
            'watermark_column' => 'watermark',
            'affected_modules' => ['farmasi'],
            'date_watermark' => true,
            'initial_sql' => <<<'SQL'
                SELECT
                    CONCAT(d.tgl_perawatan, '|', d.kode_brng) AS record_key,
                    d.tgl_perawatan,
                    d.kode_brng,
                    b.nama_brng,
                    SUM(d.jml) AS jumlah,
                    SUM(d.total) AS total,
                    d.tgl_perawatan AS watermark
                FROM detail_pemberian_obat d
                INNER JOIN databarang b ON b.kode_brng = d.kode_brng
                WHERE d.tgl_perawatan >= ?
                GROUP BY d.tgl_perawatan, d.kode_brng, b.nama_brng
                ORDER BY d.tgl_perawatan ASC, d.kode_brng ASC
            SQL,
            'delta_sql' => <<<'SQL'
                SELECT
                    CONCAT(d.tgl_perawatan, '|', d.kode_brng) AS record_key,
                    d.tgl_perawatan,
                    d.kode_brng,
                    b.nama_brng,
                    SUM(d.jml) AS jumlah,
                    SUM(d.total) AS total,
                    d.tgl_perawatan AS watermark
                FROM detail_pemberian_obat d
                INNER JOIN databarang b ON b.kode_brng = d.kode_brng
                WHERE d.tgl_perawatan >= ?
                GROUP BY d.tgl_perawatan, d.kode_brng, b.nama_brng
                ORDER BY d.tgl_perawatan ASC, d.kode_brng ASC
            SQL,
        ],

        'mobile_jkn' => [
            'label' => 'Bridging BPJS Mobile JKN',
            'primary_key' => 'nobooking',
            'watermark_column' => 'watermark',
            'affected_modules' => ['dashboard', 'pelayanan'],
            'date_watermark' => true,
            'initial_sql' => <<<'SQL'
                SELECT
                    m.nobooking,
                    m.no_rawat,
                    m.tanggalperiksa,
                    m.kodepoli,
                    m.status,
                    m.jeniskunjungan,
                    m.tanggalperiksa AS watermark
                FROM referensi_mobilejkn_bpjs m
                WHERE m.tanggalperiksa >= ?
                ORDER BY m.tanggalperiksa ASC, m.nobooking ASC
            SQL,
            'delta_sql' => <<<'SQL'
                SELECT
                    m.nobooking,
                    m.no_rawat,
                    m.tanggalperiksa,
                    m.kodepoli,
                    m.status,
                    m.jeniskunjungan,
                    m.tanggalperiksa AS watermark
                FROM referensi_mobilejkn_bpjs m
                WHERE m.tanggalperiksa >= ?
                ORDER BY m.tanggalperiksa ASC, m.nobooking ASC
            SQL,
        ],

        'satu_sehat' => [
            'label' => 'Pengiriman Encounter Satu Sehat',
            'primary_key' => 'no_rawat',
            'watermark_column' => 'watermark',
            'affected_modules' => ['dashboard'],
            'initial_sql' => <<<'SQL'
                SELECT
                    sse.no_rawat,
                    sse.id_encounter,
                    r.tgl_registrasi,
                    r.jam_reg,
                    r.kd_poli,
                    r.status_lanjut,
                    CONCAT(r.tgl_registrasi, ' ', r.jam_reg) AS watermark
                FROM satu_sehat_encounter sse
                INNER JOIN reg_periksa r ON r.no_rawat = sse.no_rawat
                WHERE r.tgl_registrasi >= ? AND r.stts <> 'Batal'
                ORDER BY watermark ASC, sse.no_rawat ASC
            SQL,
            'delta_sql' => <<<'SQL'
                SELECT
                    sse.no_rawat,
                    sse.id_encounter,
                    r.tgl_registrasi,
                    r.jam_reg,
                    r.kd_poli,
                    r.status_lanjut,
                    CONCAT(r.tgl_registrasi, ' ', r.jam_reg) AS watermark
                FROM satu_sehat_encounter sse
                INNER JOIN reg_periksa r ON r.no_rawat = sse.no_rawat
                WHERE CONCAT(r.tgl_registrasi, ' ', r.jam_reg) > ? AND r.stts <> 'Batal'
                ORDER BY watermark ASC, sse.no_rawat ASC
            SQL,
        ],

        'lab_radiologi' => [
            'label' => 'Penunjang Laboratorium & Radiologi',
            'primary_key' => 'record_key',
            'watermark_column' => 'watermark',
            'affected_modules' => ['pelayanan', 'mutu'],
            'initial_sql' => <<<'SQL'
                SELECT
                    CONCAT('LAB|', l.no_rawat, '|', l.tgl_periksa, '|', l.jam, '|', l.kd_jenis_prw) AS record_key,
                    'LAB' AS jenis,
                    l.no_rawat,
                    l.kd_jenis_prw,
                    l.tgl_periksa,
                    l.jam,
                    CONCAT(l.tgl_periksa, ' ', l.jam) AS watermark
                FROM periksa_lab l
                WHERE l.tgl_periksa >= ?
                UNION ALL
                SELECT
                    CONCAT('RAD|', rad.no_rawat, '|', rad.tgl_periksa, '|', rad.jam, '|', rad.kd_jenis_prw) AS record_key,
                    'RAD' AS jenis,
                    rad.no_rawat,
                    rad.kd_jenis_prw,
                    rad.tgl_periksa,
                    rad.jam,
                    CONCAT(rad.tgl_periksa, ' ', rad.jam) AS watermark
                FROM periksa_radiologi rad
                WHERE rad.tgl_periksa >= ?
                ORDER BY watermark ASC
            SQL,
            'initial_binding_repeats' => 2,
            'delta_sql' => <<<'SQL'
                SELECT
                    CONCAT('LAB|', l.no_rawat, '|', l.tgl_periksa, '|', l.jam, '|', l.kd_jenis_prw) AS record_key,
                    'LAB' AS jenis,
                    l.no_rawat,
                    l.kd_jenis_prw,
                    l.tgl_periksa,
                    l.jam,
                    CONCAT(l.tgl_periksa, ' ', l.jam) AS watermark
                FROM periksa_lab l
                WHERE CONCAT(l.tgl_periksa, ' ', l.jam) > ?
                UNION ALL
                SELECT
                    CONCAT('RAD|', rad.no_rawat, '|', rad.tgl_periksa, '|', rad.jam, '|', rad.kd_jenis_prw) AS record_key,
                    'RAD' AS jenis,
                    rad.no_rawat,
                    rad.kd_jenis_prw,
                    rad.tgl_periksa,
                    rad.jam,
                    CONCAT(rad.tgl_periksa, ' ', rad.jam) AS watermark
                FROM periksa_radiologi rad
                WHERE CONCAT(rad.tgl_periksa, ' ', rad.jam) > ?
                ORDER BY watermark ASC
            SQL,
            'delta_binding_repeats' => 2,
        ],
    ],
];
