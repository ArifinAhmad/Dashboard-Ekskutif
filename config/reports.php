<?php

return [
    'pelayanan' => [
        'label' => 'Pelayanan',
        'permission' => 'service.view',
        'reports' => [
            'rawat-jalan' => ['label' => 'Rawat Jalan', 'implemented' => true, 'presentation' => 'chart', 'hide_heading' => true],
            'igd' => ['label' => 'Gawat Darurat', 'implemented' => true, 'presentation' => 'chart', 'hide_heading' => true],
            'rawat-inap' => ['label' => 'Rawat Inap', 'implemented' => true, 'presentation' => 'chart', 'hide_heading' => true],
            'laboratorium' => ['label' => 'Laboratorium', 'implemented' => true],
            'radiologi' => ['label' => 'Radiologi', 'implemented' => true],
        ],
    ],
    'farmasi' => [
        'label' => 'Inventori Farmasi',
        'permission' => 'pharmacy.view',
        'reports' => [
            'sisa-stok' => ['label' => 'Sisa Stok & Nilai Aset', 'implemented' => true],
            'darurat-stok' => ['label' => 'Defecta / Darurat Stok', 'implemented' => true],
            'kedaluwarsa' => ['label' => 'Kedaluwarsa 3 Bulan', 'implemented' => true],
            'hibah' => ['label' => 'Ringkasan Hibah', 'implemented' => true],
            'penjualan' => ['label' => 'Penjualan Bebas', 'implemented' => true],
            'pemberian-obat' => ['label' => 'Pemberian Obat, Alkes & BHP', 'implemented' => true],
            'stok-keluar' => ['label' => 'Stok Keluar', 'implemented' => true],
            'retur-pasien' => ['label' => 'Retur Pasien', 'implemented' => true],
            'obat-per-poli' => ['label' => 'Obat per Poliklinik', 'implemented' => true],
            'obat-per-dokter' => ['label' => 'Obat per Dokter', 'implemented' => true],
            'vendor-bulanan' => ['label' => 'Penerimaan Vendor Bulanan', 'implemented' => true],
        ],
    ],
    'nonmedis' => [
        'label' => 'Inventori Nonmedis',
        'permission' => 'logistics.view',
        'reports' => [
            'sisa-stok' => ['label' => 'Sisa Stok & Nilai Aset', 'implemented' => true],
            'hibah' => ['label' => 'Hibah', 'implemented' => true],
            'stok-keluar' => ['label' => 'Stok Keluar', 'implemented' => true],
            'vendor-bulanan' => ['label' => 'Penerimaan Vendor Bulanan', 'implemented' => true],
        ],
    ],
    'dapur' => [
        'label' => 'Inventori Dapur',
        'permission' => 'logistics.view',
        'reports' => [
            'sisa-stok' => ['label' => 'Sisa Stok & Nilai Aset', 'implemented' => true],
            'hibah' => ['label' => 'Hibah', 'implemented' => true],
            'stok-keluar' => ['label' => 'Stok Keluar', 'implemented' => true],
            'vendor-bulanan' => ['label' => 'Penerimaan Vendor Bulanan', 'implemented' => true],
        ],
    ],
    'mutu' => [
        'label' => 'Kendali Mutu & Biaya',
        'permission' => 'quality.view',
        'reports' => [
            'pelayanan-poli' => ['label' => 'Lama Pelayanan Poli', 'implemented' => true],
            'pelayanan-ralan' => ['label' => 'Lama Pelayanan Rawat Jalan', 'implemented' => true],
            'pelayanan-apotek' => ['label' => 'Lama Pelayanan Apotek', 'implemented' => true],
            'lab-pa' => ['label' => 'Lama Pelayanan Lab PA', 'implemented' => true],
            'lab-pk' => ['label' => 'Lama Pelayanan Lab PK', 'implemented' => true],
            'lab-mb' => ['label' => 'Lama Pelayanan Lab MB', 'implemented' => true],
            'radiologi' => ['label' => 'Lama Pelayanan Radiologi', 'implemented' => true],
            'perkiraan-biaya-ranap' => ['label' => 'Perkiraan Biaya Rawat Inap', 'implemented' => true],
        ],
    ],
    'kasir' => [
        'label' => 'Kasir & Pendapatan',
        'permission' => 'cashier.view',
        'reports' => [
            'pembayaran-cara-bayar' => ['label' => 'Pembayaran Per Cara Bayar', 'implemented' => true, 'presentation' => 'chart', 'export' => false],
            'pendapatan-cara-bayar' => ['label' => 'Pendapatan Per Cara Bayar', 'implemented' => true, 'presentation' => 'chart', 'export' => false],
        ],
    ],
    'keuangan' => [
        'label' => 'Keuangan & Akuntansi',
        'permission' => 'finance.view',
        'reports' => [
            'rekening-tahun' => ['label' => 'Rekening Tahun', 'implemented' => true],
            'saldo-bulanan' => ['label' => 'Saldo Akun per Bulan', 'implemented' => true],
            'laporan-keuangan' => ['label' => 'Laporan Keuangan', 'implemented' => true],
        ],
    ],
];
