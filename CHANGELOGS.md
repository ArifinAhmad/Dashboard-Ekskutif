# Changelog

Semua perubahan penting pada proyek ini dicatat dalam dokumen ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan versi rilis mengikuti [Semantic Versioning](https://semver.org/lang/id/). Perubahan yang belum dirilis ditempatkan pada `Unreleased`, lalu dipindahkan ke versi bernomor beserta tanggal `YYYY-MM-DD` saat rilis.

## [Unreleased]

### Added

- Komponen **`LoadingAlertBanner`** (`resources/js/components/shared/LoadingAlertBanner.vue`) menyediakan **alert inline + notifikasi melayang (floating toast) "Memuat Data"** otomatis setiap kali pengguna memilih periode (`Hari Ini`, `Mingguan`, `Bulan Ini`, `3/6/9 Bulan`, `Rentang Tanggal`) atau memicu aksi tampilkan/muat ulang data pada seluruh dashboard & laporan (`Dashboard Utama`, `Panel Satu Sehat`, `Dashboard Penunjang`, `Pelayanan: Rawat Jalan/Rawat Inap/IGD`, `Farmasi/Lab/Radiologi/Mutu`, dan `Tata Usaha/Pendapatan`).
- Panel **Satu Sehat** pada Dashboard Utama (`SatusehatSummaryPanel`) dilengkapi kontrol **Periode Satu Sehat** khusus langsung di dalam panel (`Hari Ini`, `Mingguan (7 Hari)`, `Bulan Ini`, `Minggu 1-4`, `3/6/9 Bulan`, `12 Bulan`, dan `Rentang Tanggal` custom dengan pemuatan AJAX `/dashboard/data`, toggle `Minggu 1-4` vs `Per Hari`, serta sinkronisasi otomatis ke periode Dashboard Utama) beserta pre-warming preset `7 Hari` & `Bulan Ini` pada `simrs:warm-all`.
- Panel **Satu Sehat** pada Dashboard Utama (`SatusehatSummaryPanel`) dilengkapi **Tren Pencapaian Keseluruhan Data Terkirim ke Satu Sehat** yang diselaraskan dengan standar Dashboard Aliran Data Satu Sehat Kemenkes (`https://satusehat.kemkes.go.id/data/dashboard/7afbe4cf-32df-4738-a833-2ab378271300`) untuk **Kode Satu Sehat `1000266238` (RS Mutiara Sukma)**: menampilkan tren per periode gabungan **Resource Dasar (`Encounter` + `Condition`)** dan **Resource Penunjang**, skor rata-rata capaian dasar terhadap target `>50%`, klasifikasi otomatis **Kategori 1–5 Kemenkes**, tombol pintasan portal Dashboard Kemenkes, **17 kategori pengiriman resource FHIR** (`Encounter`, `Condition (Diagnosis)`, `Observation TTV` [Respirasi/SpO2/Kesadaran/Nadi/Suhu/GCS/Tensi/TB/BB/LP], `Procedure`, `Clinical Impression`, `CarePlan`, `Medication Request`, `Medication Statement`, `Medication Dispense`, `Questionnaire Response`, `ServiceRequest`, `Specimen`, `Observation Penunjang`, `DiagnosticReport`, `Diet / Nutrisi`, `Allergy Intolerance`, dan `Immunization`) dengan filter kelas Resource (`Dasar` / `Penunjang`) & kelompok (`Kunjungan`/`Klinis`/`Farmasi`/`Penunjang`), pengurutan `DESC`/`ASC`, serta query CTE ber-bucket berbasis rentang primary key `no_rawat` yang ter-cache di Redis SWR (`simrs:dashboard:statistics:v9`).
- Arsitektur **Unified Dashboard Redis/Cache (Stale-While-Revalidate + Domain Versioning + Pre-Warming)** diterapkan seragam ke seluruh dashboard aplikasi (`Dashboard Utama`, `Pelayanan: Rawat Jalan/Rawat Inap/IGD/Lab/Radiologi`, `Dashboard Penunjang`, `Farmasi`, `Mutu`, `Tata Usaha`, `Keuangan`, `Input Mutu: IMN/IKM/SPKP/SPAK/UPP`, dan `Input Data Inovasi`) melalui `SimrsCache::rememberStaleWhileRevalidate()`, `DashboardCacheService`, serta command terjadwal `simrs:warm-all` setiap 10 menit.
- Dashboard Utama menambahkan 2 panel visualisasi interaktif baru dari data input lokal:
  - **Grafik & Ringkasan UPP (`UppDashboardPanel`)** dari Input Mutu (4 kartu KPI + grafik bar per Triwulan dengan tab *Tindak Lanjut & Jenis*, *Tujuan Unit*, dan *Media Pengaduan* serta tautan *Kelola UPP*).
  - **Grafik & Informasi Pemanfaatan Program Inovasi (`InnovationDashboardPanel`)** dari 5 submenu Input Data Inovasi (*Pojok Healing*, *PGTS*, *Aplikasi Mutiara Sukma*, *Fitur Lapor Budir*, dan *SI DOIREG*) lengkap dengan 5 kartu ringkasan interaktif dan grafik perkembangan per periode.
- Seluruh tampilan data (**Dashboard Utama**, **Pelayanan: Rawat Jalan/Rawat Inap/IGD**, **Dashboard Penunjang**, **Laporan Farmasi/Lab/Radiologi/Mutu**, dan **Tata Usaha/Pendapatan**) kini menyediakan periode **Harian**, **Mingguan (Per Hari · 7 Hari)**, dan **Bulanan (Minggu 1–4/5)** lengkap dengan toggle pengelompokan **Minggu 1–4** vs **Per Hari** serta tab *Pelayanan Per Minggu* di Pelayanan.
- Sistem **Incremental Caching (Delta Sync)** berbasis Redis Hash (`HSET`/`HGETALL`), Redis Pipeline (`Redis::pipeline()`), watermark timestamp/tanggal, dan Redis Atomic Lock (`Cache::lock()`) melalui `IncrementalCacheService`, koneksi Redis terpisah `incremental` (`REDIS_INCREMENTAL_DB=4`), command terjadwal 10 menitan `cache:sync-incremental`, endpoint fast retrieval `/cache-inkremental/{dataset}` & status, serta integrasi revisi delta pada `DashboardService` dan `ReportManager` (menjaga cache historis tetap immutable dan hanya menyegarkan modul yang benar-benar menerima baris delta).
- Menu sidebar **Input Data Inovasi** ditambahkan tepat setelah **Input Mutu** dengan 5 submenu sesuai PRD: **Inovasi Pojok Healing**, **Psikolog Goes To School (PGTS)**, **Aplikasi Mutiara Sukma**, **Fitur Lapor Budir Mutiara Sukma**, dan **SI DOIREG**, lengkap dengan 5 tabel database aplikasi, CRUD Vue 3 + masking pemisah ribuan otomatis, validasi matematis real-time & server-side pada Pojok Healing (`Jenis Kelamin` dan `Kelompok Usia` sama dengan `Jumlah Sasaran`, warning lunak skrining), dukungan `jumlah_sekolah` nullable pada PGTS, pencegahan duplikasi `(tahun, periode)`, audit log, grafik capaian, tabel rekap grouped header, serta ekspor Excel (`.xlsx`) dan CSV (`.csv`).
- Dashboard utama menambahkan panel **Tren Pengiriman Satu Sehat** (`SatusehatSummaryPanel`) berbasis tabel `satu_sehat_encounter` yang menampilkan grafik tren jumlah data terkirim dan persentasenya, 4 kartu ringkasan KPI, capaian per instalasi (`Rawat Jalan`, `Rawat Inap`, `IGD`), serta daftar unit/instalasi yang sudah mengirimkan data lengkap dengan tombol pengurutan `DESC`/`ASC`.
- Dashboard utama menyamakan panel **Bridging BPJS · Mobile JKN & Antrian Online** (`MjknSummaryPanel`) dengan Dashboard Rawat Jalan, lengkap dengan 4 kartu KPI, progres Task ID 1–7 & 99, rekap MJKN per poliklinik, jenis kunjungan MJKN, serta tab grafik **Tren Pemanfaatan MJKN** yang mengikuti filter periode dan auto-refresh.
- Dashboard Rawat Jalan dan Rawat Inap menambahkan kelompok umur, pendidikan, pekerjaan, geografis, serta peta sederhana kabupaten/kota berbasis kunjungan unik.

- Dashboard Ringkasan Penunjang menggabungkan kartu farmasi, laboratorium, radiologi, distribusi obat, dan akses detail dalam satu Vue island.
- Dashboard Penunjang disederhanakan menjadi satu panel Visualisasi Penunjang bertab dan satu panel daftar 10 obat terbanyak diberikan ke pasien; grid kartu submenu di bawah dihapus.
- Sisa stok/nilai aset menampilkan lokasi/depo, stok, harga dasar, dan nilai aset per item-lokasi; darurat stok dan expiry juga menampilkan lokasi terkait.
- Rawat Jalan menambahkan Estimasi Pendapatan Pasien Umum per komponen pemeriksaan berdasarkan kode penjamin terkonfigurasi.
- Pelayanan Per Perujuk menambahkan kategori Datang Sendiri untuk kunjungan tanpa record `rujuk_masuk`.

- Seluruh delapan laporan submenu Kendali Mutu & Biaya memakai dashboard Vue interaktif dengan KPI, preset periode, tab section, grafik, daftar ranking, empty/loading state, dan ekspor permission-aware.
- Empat submenu input mutu (Indikator Mutu Nasional, IKM, SPKP, SPAK) memakai komponen Vue reusable untuk filter, KPI, tabel, form modal, hitung skala, status target, dan CRUD; UPP tetap menggunakan Vue khususnya.

- Pelayanan Per Perujuk mengelompokkan asal rujukan menjadi Puskesmas, Klinik, Rumah Sakit, dan Lainnya dengan normalisasi alias wilayah NTB serta hitungan `no_rawat` unik.

- Redis cache coordinator untuk dashboard/laporan dengan distributed lock, kompresi payload, fallback store, warmup menu populer, serta koneksi session/queue terpisah.

- Redis cache coordinator untuk dashboard/laporan dengan distributed lock, kompresi payload, fallback store, warmup menu populer, serta koneksi session/queue terpisah.

- Dokumentasi fondasi proyek untuk agen pengembang, memori fakta, changelog, devlog, release runbook, arsitektur, kemampuan tim, template kerja, panduan pengguna, dan keamanan.
- Guardrail dokumenter untuk memisahkan database aplikasi read-write dari koneksi Khanza SIMRS read-only.
- Baseline tata kelola keamanan yang memetakan tema ISO/IEC 27001:2022, panduan ISO/IEC 27002:2022, dan OWASP Top 10 2021 ke kontrol aplikasi.
- Aplikasi Laravel 12 dengan autentikasi session, rate limit login, RBAC internal, audit log, dan security headers.
- Koneksi `simrs` terpisah serta service read-only yang menolak statement mutasi.
- Dashboard eksekutif dan laporan rawat jalan, IGD, laboratorium, serta radiologi berbasis data SIMRS.
- Katalog navigasi seluruh domain PRD dengan status roadmap eksplisit untuk laporan yang belum direkonsiliasi.
- Ekspor CSV berizin dengan netralisasi formula spreadsheet.
- Antarmuka Blade responsif untuk login, dashboard, filter, tabel, dan status koneksi sumber.
- Bypass permission eksplisit untuk role `super-admin` agar selalu memiliki akses penuh.
- Halaman administrasi `/administrasi/akses` untuk membuat pengguna, membuat role, menetapkan permission, dan memperbarui akses pengguna.
- Proteksi agar admin tidak menonaktifkan akun sendiri dan hanya super-admin yang dapat memberikan role super-admin.

### Changed

- Penyesuaian hak akses RBAC untuk peran **Direktur**, **Penunjang**, dan **Pelayanan**:
  - Menambahkan permission `support.view` (*Lihat penunjang*) serta dukungan override `permission` per-laporan di `config/reports.php`, `ReportController`, `FrontendContext`, dan `SupportDashboardController` sehingga akses **Dashboard Penunjang** (`/penunjang`) dan **Laboratorium** (`/laporan/pelayanan/laboratorium`) terpisah bersih dari `service.view`.
  - Role **`direktur`** (serta `direksi`) kini memiliki akses penuh seluruh modul dan administrasi (`dashboard.view`, `service.view`, `support.view`, `pharmacy.view`, `logistics.view`, `quality.view`, `cashier.view`, `finance.view`, `report.export`, `admin.manage`) **kecuali** **Input Mutu** (`quality-indicator.manage`) dan **Input Data Inovasi** (`innovation.manage`).
  - Role **`penunjang`** kini dapat mengakses **Dashboard Utama** dan seluruh menu **Penunjang** (`Dashboard Penunjang`, `Laboratorium`, dan `Inventori Farmasi` beserta ekspor), tanpa akses ke menu Pelayanan, Tata Usaha, Mutu, Input Mutu/Inovasi, atau Administrasi.
  - Role **`pelayanan`** kini hanya dapat mengakses **Dashboard Utama** dan menu **Pelayanan** (`Rawat Jalan`, `Gawat Darurat`, `Rawat Inap`, `Radiologi` beserta ekspor), tanpa terbawa menu Penunjang maupun Mutu.
- Optimasi lanjutan **Dashboard Rawat Jalan** (`/laporan/pelayanan/rawat-jalan`) agar kecepatan muat setara **Dashboard Utama** (termasuk pemuatan AJAX tanpa reload halaman):
  - Konsolidasi query `reg_periksa` & demografi pasien di `ServiceVolumeReport` sehingga jumlah query per request turun hampir setengah (**17 → 9 query**) dengan menurunkan rekap status, poliklinik, dokter, cara bayar, pasien baru/lama, harian, dan bulanan dalam 1 scan terpadu (`outpatientRegistration`), serta menggabungkan 5 query demografi (`genderClinic`, kelompok usia, pendidikan, pekerjaan, kabupaten) menjadi 1 query (`outpatientDemographicsConsolidated`).
  - Menambahkan filter range primary key `r.no_rawat` (`±30 hari` prefix `YYYY/MM/DD/`) pada seluruh query `reg_periksa` di `ServiceVolumeReport` serta memperbaiki join TaskID Bridging `referensi_mobilejkn_bpjs_taskid` (di `ServiceVolumeReport` & `DashboardService`) memakai subquery distinct `referensi_mobilejkn_bpjs` terfilter tanggal — memangkas waktu TaskID **104,7 detik → 402,9 ms** (3 bulan) dan **37,8 detik → 158,5 ms** (1 bulan), serta total muat dingin `/laporan/pelayanan/rawat-jalan` **15,15 dtk → 2,11 dtk** (1 hari), **49,68 dtk → 4,15 dtk** (1 bulan), **118,55 dtk → 4,77 dtk** (3 bulan), dan **7,37 dtk** (6 bulan); `< 10 ms` saat hangat di cache.
  - Mengubah perpindahan periode di `ServiceReportDashboard.vue` & `ReportController::show()` dari full-page reload menjadi **AJAX JSON** (`/laporan/pelayanan/rawat-jalan` dengan `Accept: application/json`), dilengkapi `LoadingAlertBanner`, status cache `Redis` / `Cache Lokal`, TTL multi-bulan (`1800s` fresh / `7200s` stale), pre-warming preset `7 Hari` & `Bulan Ini` di `simrs:warm-all --long-ranges`, serta pembaruan `schema-v17` pada `ReportManager`.
- Optimasi berat **Dashboard Penunjang** (`/penunjang`) beserta integrasi Redis SWR & pemuatan AJAX tanpa reload halaman:
  - Memperbaiki bottleneck full-table scan `detail_pemberian_obat` pada `PharmacyReport::medicineBy()` (`farmasi/obat-per-poli` dan `farmasi/obat-per-dokter`) dengan mendorong join dari primary key `reg_periksa.no_rawat` (`r.no_rawat >= YYYY/MM/DD/ AND r.no_rawat < YYYY/MM/DD/`), memangkas waktu muat dingin `/penunjang` dari **21,5 detik → 0,45 detik** (**47× lebih cepat**; `obat-per-poli` **10,2 dtk → 25 ms**, `obat-per-dokter` **10,7 dtk → 80 ms**, dan `< 10 ms` dari cache).
  - Menormalkan kunci cache snapshot di `ReportManager` (`schema-v16`) untuk `farmasi/sisa-stok`, `farmasi/darurat-stok` (`snapshot`), dan `farmasi/vendor-bulanan` (`year-YYYY`) agar perpindahan filter tanggal tidak memicu query ulang ke MySQL.
  - Menambahkan respons JSON pada `SupportDashboardController` (`/penunjang`) + pemuatan AJAX tanpa full-reload di `SupportOverviewDashboard.vue` lengkap dengan indikator status cache (`Redis` / `Cache Lokal`), animasi grafik instan, serta memperluas `simrs:warm-all` agar menghangatkan seluruh preset `/penunjang` (`Hari Ini`, `Mingguan 7 Hari`, `Bulan Ini`, dan `3/6/9 Bulan`).
- Default periode pembukaan **Dashboard Penunjang** (`/penunjang`) dan **Dashboard Pendapatan** (`/laporan/kasir/dashboard-pendapatan`) menggunakan **Hari Ini** (`today` s/d `today`) agar pemuatan awal instan, disertai penyesuaian Redis & optimasi query:
  - Ekstraksi `SupportOverviewService` agar `/penunjang` dan `simrs:warm-all` berbagi kunci Redis Stale-While-Revalidate (SWR) yang sama (`simrs:support-overview:v3:rev-*:p*:s*:{from}:{to}`) lengkap dengan TTL multi-bulan, revisi delta `farmasi` + `pelayanan`, serta tombol **Perbarui** (`?refresh=1`) di `SupportOverviewDashboard.vue`.
  - Optimasi `CashierReport::revenueDashboard()` untuk rentang 1 hari (`Hari Ini`) agar menurunkan baris tren harian langsung dari hasil agregasi cara bayar (memangkas 2 query `UNION ALL` → 1 query) serta pre-warming **Dashboard Pendapatan** untuk **Hari Ini** dan preset **3, 6, 9 Bulan** pada `simrs:warm-all --long-ranges`.
- Default periode pembukaan **Dashboard Rawat Jalan** (`/laporan/pelayanan/rawat-jalan`) diubah dari 30 hari terakhir menjadi **Hari Ini** (`today` s/d `today`) agar pemuatan awal jauh lebih ringan dan cepat, selaras dengan pre-warming `simrs:warm-all`.
- Optimasi berat **Dashboard Rawat Jalan** khususnya untuk rentang **3 Bulan, 6 Bulan, dan 9 Bulan**:
  - Memangkas 4 scan ulang penuh `reg_periksa` (21 → 17 query) dengan menurunkan agregat Cara Bayar, Dokter, Poliklinik, dan Bulanan di memori dari hasil cross-tab & harian, serta menghapus fungsi `DATE()` pada `GROUP BY r.tgl_registrasi`.
  - Menambahkan filter tanggal `x.tgl_perawatan` pada `rawat_jl_dr`, `rawat_jl_pr`, dan `rawat_jl_drpr` di *10 Tindakan Billing Terbanyak*, serta membalik urutan join *Estimasi Pendapatan Pasien Umum* agar diawali filter `reg_periksa.kd_pj` (melewati ~85–95% baris BPJS pada `detail_periksa_lab` & tindakan).
  - Mengubah urutan join & menghapus `COUNT(DISTINCT)` redundan pada `diagnosa_pasien`, `prosedur_pasien`, `outpatientDemographics`, dan `referensi_mobilejkn_bpjs_taskid` (PK sudah unik per `no_rawat`/`taskid`).
  - Memperpanjang TTL segar multi-bulan (`>= 60 hari`) di `ReportManager` menjadi 30 menit (stale SWR 4 jam) dan menambahkan pre-warming preset **3, 6, dan 9 Bulan** pada `simrs:warm-all --long-ranges`.
- Perbaikan kegagalan pemuatan periode **6 Bulan** dan **9 Bulan** (yang sebelumnya terkena timeout / O(N²) query): mengganti correlated subquery `NOT EXISTS + EXISTS` pada `kamar_inap` di `DashboardService::statistics()` menjadi agregasi `MIN(ki.tgl_masuk) GROUP BY ki.no_rawat`, melewati scan `referensi_mobilejkn_bpjs_taskid` di Dashboard Utama, menyederhanakan `COUNT(*)` pada Satu Sehat, mengoptimalkan `inpatientDemographics` & `generalOutpatientRevenue` di `ServiceVolumeReport`, memastikan batas minimum `date_range_max_days = 366` dan `PDO::ATTR_TIMEOUT >= 15s`, serta mengisolasi penanganan error pendapatan agar tidak memutus grafik pelayanan.
- Optimasi performa pemuatan seluruh dashboard & laporan:
  - Auto-fallback `REDIS_CLIENT=phpredis` ke `predis` saat ekstensi `redis` tidak terpasang, timeout TCP Redis cepat (`0.8s`/`1.5s`), dan cooldown kegagalan Redis yang persisten lintas-request pada `SimrsCache` & `IncrementalCacheService` sehingga request tidak lagi menunggu timeout berulang saat Redis belum menyala.
  - **Dashboard Utama** tidak lagi menjalankan 13–14 query demografi/tempat tidur/dokter yang tidak terpakai pada `DashboardService::get()` (mode `$revenueOnly = true` menjadi 0–1 query), mempersempit scan ringkasan `DashboardService::statistics()` dari 2 tahun penuh ke jendela bulan aktif, menyederhanakan subquery `kamar_inap`, dan mengarahkan join `referensi_mobilejkn_bpjs_taskid` lewat indeks `reg_periksa.tgl_registrasi`.
  - **Dashboard Rawat Jalan, Rawat Inap, & IGD** menghilangkan eksekusi ganda `ReportManager::get()` untuk periode pembanding yang tidak ditampilkan di Vue (memotong jumlah query MySQL hingga **50%**).
  - **Dashboard Penunjang** (`/penunjang`) menyimpan seluruh katalog kartu terkompilasi di `SimrsCache` berbasis revisi delta, dan TTL default cache harian dinaikkan ke 600 detik (10 menit) selaras dengan siklus Delta Sync.
- **Tren Pendapatan** pada Dashboard Utama diperbaiki agar mengambil data langsung dari tabel penutupan nota (`nota_jalan`, `nota_inap`, `penjualan` status `Sudah Dibayar`, dan `deposit`) menggantikan `tagihan_sadewa`, dilengkapi grafik stacked bar berformat Rupiah dan ringkasan per sumber pendapatan.
- Submenu **Pelayanan Per Perujuk** (Dashboard Rawat Jalan) memisahkan asal rujukan dengan unsur `dokter`, `dr`, `drg`, `praktek`/`praktik`, atau `klinik pribadi` ke kategori khusus **`Dokter Praktek`** sebelum kategori `Klinik`.
- Tombol periode **Hari Ini** pada Dashboard Utama diubah dari radio input ke tombol klik eksplisit agar selalu merespon dan memuat ulang data hari ini saat diklik.
- Panel **Bridging BPJS · Mobile JKN & Antrian Online** pada Dashboard Utama kini hanya menampilkan tab **Tren Pemanfaatan MJKN** dan **Jenis Kunjungan MJKN** (menghapus tab Task ID Bridging dan MJKN Per Poliklinik di Dashboard Utama, sementara Dashboard Rawat Jalan tetap menampilkan seluruh tab).
- Tab-tab pada **Dashboard Penunjang** (`/penunjang`) disesuaikan dengan konsep masing-masing submenunya, termasuk **Darurat Stok** yang menampilkan nama obat, perbandingan grafik stok saat ini vs batas minimal, kekurangan, lokasi depo, dan badge status (`Stok Habis`, `Di Bawah Minimal`, `Tepat Batas Minimal`), serta penyesuaian label nama obat/depo/vendor untuk tab lainnya.
- Panel pada submenu administrasi **Branding Aplikasi**, **Pengaturan Dashboard**, dan **Log Aktivitas & Error** menghilangkan border panel agar seragam dengan tampilan bersih aplikasi.
- Submenu **Unit Pengelolaan Pengaduan (UPP)** disesuaikan sepenuhnya ke desain Vue 3 + Tailwind 4 Input Mutu (hero ungu-fuchsia, panel tanpa border, grafik reaktif, tabel modern, serta modal input Vue tanpa header Blade lama).
- Submenu **Kedaluwarsa 3 Bulan** kini menampilkan **Kode dan Nama Obat** (menggantikan tampilan nomor batch saja) pada grafik dan daftar ranking, serta dilengkapi tabel detail obat kedaluwarsa dengan filter depo dan pencarian.
- Submenu **Obat per Dokter - Rawat Inap** kini mengambil data penggunaan obat langsung dari tabel `stok_obat_pasien` SIMRS Khanza.
- **Dashboard Rawat Jalan** menambahkan laporan **Penggunaan Mobile JKN (MJKN)** (`referensi_mobilejkn_bpjs`) dan **Task ID Bridging Antrian Online BPJS** (`referensi_mobilejkn_bpjs_taskid`, Task ID 1–7 & 99 dengan pemisahan MJKN vs Non-MJKN), lengkap dengan panel ringkasan interaktif serta tab visualisasi dan ekspor.
- Submenu **Obat per Poliklinik** dan **Obat per Dokter** kini menampilkan detail lengkap nama obat, kode obat, satuan, jumlah obat keluar, dan rincian biaya dengan filter poliklinik/dokter serta pencarian.
- Submenu **Sisa Stok & Nilai Aset** memperbaiki query stok aktif dan konsolidasi nama depo agar tidak ada duplikasi depo, menyajikan rekap per Depo/Jenis/Kategori/Golongan beserta rincian barang per depo dengan total stok dan nilai aset yang akurat.
- Submenu **Darurat Stok** kini menampilkan grafik perbandingan **Stok Saat Ini vs Batas Minimal** serta tabel detail lengkap (stok saat ini, batas minimal, kekurangan, status stok, dan lokasi depo) dengan filter status dan pencarian.
- Seluruh tampilan data rekapan berbentuk grafik (`SupportReportDashboard`, `ServiceReportDashboard`, `AdministrativeReportDashboard`, dan `SupportOverviewDashboard`) kini dilengkapi tombol pengurutan **DESC / ASC**.
- Seluruh grafik pada submenu **Pemberian Obat** (termasuk per jenis, golongan, kategori, dan top 10 nilai) kini turut menampilkan **jumlah obat yang keluar**.
- Submenu Tata Usaha `Pembayaran Per Cara Bayar` dan `Pendapatan Per Cara Bayar` digabung menjadi satu **Dashboard Pendapatan** (`kasir/dashboard-pendapatan`) khusus sumber pembayaran selain BPJS, lengkap dengan KPI ringkas, tren harian/bulanan, donat komposisi cara bayar, perbandingan Rawat Jalan vs Rawat Inap, ranking, serta tabel rincian.
- Seluruh 8 submenu **Mutu** kini menampilkan rekap **Jumlah Antrian** dan **Rata-rata Waktu Dilayani (Menit)** melalui kartu ringkasan KPI serta grafik perbandingan terpisah per kategori/tahapan/bangsal.
- Seluruh panel pada menu **Input Mutu** (IMN, IKM, SPKP, SPAK, dan UPP) menghilangkan border panel agar seragam dengan tampilan menu lainnya.
- Performa pemuatan ditingkatkan melalui agregasi SQL langsung pada laporan Mutu (mengurangi scan berulang dan full-table scan riwayat billing), memo cache per-request pada `ReportManager`, penghapusan eksekusi ganda view composer dashboard, serta pemuatan asinkron `vue3-apexcharts` dan `PatientGeographyMap` pada komponen Vue.
- Data geografis pasien pada Dashboard Rawat Jalan, Rawat Inap, serta layanan dashboard SIMRS kini menormalkan dan menggabungkan variasi nama/singkatan wilayah (seperti `Mataram`/`Kota Mataram` menjadi `Kota Mataram`, `lotim`/`Kab. Lombok Timur`/`Lombok Timur` menjadi `Lombok Timur`, `lobar`, `loteng`, `klu`, `ksb`, dan prefiks kabupaten/kota lain) sebelum diagregasi, serta divisualisasikan dengan peta choropleth interaktif NTB berbasis GeoJSON lokal (`PatientGeographyMap`).
- Locale aplikasi menggunakan Bahasa Indonesia dan zona waktu `Asia/Jakarta`.
- Cache dashboard SIMRS memakai TTL lima menit, default Redis, dan warming terjadwal setiap lima menit untuk mengurangi query sinkron berulang.
- Agregasi pergerakan rawat inap dashboard menggunakan satu query terikat, bukan empat subquery terpisah.
- Navigasi laporan sidebar diringkas menjadi Pelayanan, Penunjang, Tata Usaha, dan Mutu di bawah menu Dashboard tanpa mengubah URL maupun permission laporan yang sudah ada.
- Dashboard eksekutif didesain ulang dengan shell ERES, KPI operasional, grafik pasien dan pendapatan interaktif, top dokter, kapasitas tempat tidur, pasien terbaru, pencarian menu, dark mode, serta layout responsif desktop dan mobile.
- Dashboard pelayanan menampilkan lima KPI Ralan, Ranap, dan IGD, grafik multi-line ApexCharts untuk periode mingguan/bulanan/tahunan, serta segmented gauge capaian target bulanan yang dapat diatur administrator.
- Seluruh halaman laporan dan administrasi menggunakan bahasa visual yang konsisten dengan dashboard: aksen per kelompok menu, panel lembut, filter modern, tabel bersih, form, tab, dan modal responsif dengan dukungan dark mode.
- Dashboard awal menyediakan pilihan tampilan Hari Ini, rentang tanggal inklusif, atau satu bulan penuh; KPI dan grafik awal mengikuti cakupan yang dipilih.
- Tata Usaha mengganti laporan Pembayaran/Pendapatan per Akun dan COA menjadi grafik-only Pembayaran Per Cara Bayar dan Pendapatan Per Cara Bayar berdasarkan penjamin pasien, tanpa tabel maupun endpoint ekspor.
- Redis menjadi default cache aplikasi dan cache SIMRS melalui client Predis lintas platform, dengan database cache terpisah, health-check set/get/forget/lock, serta warming dashboard umum, finansial, dan statistik.
- Teks persentase tren serta keterangan perbandingan periode pada kartu KPI diperbesar agar lebih mudah dibaca.
- Grafik Pendapatan Per Cara Bayar memakai tanggal nota Rawat Jalan/Rawat Inap sesuai sumber legacy, menginvalidasi cache hasil kosong lama, dan menampilkan pesan jelas bila library grafik gagal dimuat.
- Laporan Rawat Jalan, Rawat Inap, dan IGD menjadi visualisasi chart-only untuk seluruh section, tanpa panel judul, tabel/list, atau ringkasan Terlayani; tren memakai line, komposisi memakai donut, dan dimensi jamak memakai grouped bar.
- Payload chart pelayanan dipindahkan ke JSON script yang aman terhadap apostrof/HTML; visualisasi Rawat Jalan, Rawat Inap, dan IGD menggunakan line atau bar SVG native serta menyediakan detail angka dan filter Semua/Harian/Bulanan.
- Renderer grafik mencoba ulang sebagai horizontal bar yang kompatibel ketika tipe visualisasi utama gagal, sehingga panel tidak lagi langsung berpindah ke mode Angka.
- Panel grafik Rawat Jalan, Rawat Inap, dan IGD dipadatkan menjadi grafik ringkas dengan tombol Lihat Detail; judul, metadata, dan rincian angka dipindahkan ke modal responsif.
- Konfigurasi ApexCharts selalu menyediakan objek marker yang valid agar bar, pie, donut, radar, dan polar area tidak gagal saat membaca `markers.size`.
- Konfigurasi ApexCharts selalu menyediakan array label yang valid agar seluruh tipe grafik tidak gagal saat membaca `labels.length`.
- Kartu grafik pelayanan diperbesar menjadi dua kolom desktop dengan area visual 360px dan label sumbu yang lebih mudah dibaca.
- Titik dan batang grafik pelayanan menampilkan tooltip instan saat hover atau fokus keyboard, berisi kategori, nama seri, nilai, dan kontribusi persentase tanpa klik.
- Rawat Jalan, Rawat Inap, dan IGD mengikuti PRD kartu KPI + sparkline: default 30 hari, delta terhadap periode sebelumnya, ikon modul, KPI besar, badge perubahan, dan sparkline area tanpa sumbu.
- Setiap sparkline pelayanan memakai warna berbeda dari palet deterministik; warna garis, gradient, tooltip, dan fokus titik tetap konsisten setelah reload.
- Tipografi kartu grafik pelayanan diperbesar dan daftar grafik dipaginasi tiga baris per halaman: enam kartu desktop atau tiga kartu mobile, terintegrasi dengan filter periode.
- Role Sub Admin Mutu dapat mengelola Indikator Mutu Nasional bulanan dengan capaian otomatis dan audit; hasil input langsung tampil pada dashboard utama tanpa memberi akses administrasi sistem.
- Form tambah dan edit IMN disusun vertikal sesuai urutan kolom, dengan lebar field, jarak, helper text, dan tombol aksi yang presisi pada desktop maupun mobile.
- Form kedua Survei Kepuasan Masyarakat menyimpan data unik per tahun/triwulan, menghitung skala 4 dari capaian 100 dibagi 25, mendukung CRUD dan audit, serta langsung tampil pada dashboard utama.
- Input Mutu dipisahkan menjadi lima submenu: IMN, IKM, SPKP, SPAK, dan UPP; IMN serta IKM memiliki halaman CRUD masing-masing, sedangkan tiga modul lainnya memiliki halaman terpisah untuk definisi input berikutnya.
- Submenu SPKP memiliki CRUD sendiri per tahun/triwulan, kalkulasi otomatis skala 4 dari capaian 100, validasi unik, audit, dan form vertikal dengan tombol Simpan, Edit, serta Hapus.
- Submenu SPAK memiliki CRUD terpisah per tahun/triwulan, kalkulasi skala 4 server-side, validasi unik, audit, dan form vertikal dengan tombol Simpan, Edit, serta Hapus.
- Daftar data tersimpan pada IMN, IKM, SPKP, dan SPAK ditampilkan sebagai tabel; form edit dipindahkan ke modal agar daftar tidak lagi menyerupai kumpulan form.
- Form tambah IMN, IKM, SPKP, dan SPAK dipindahkan ke popup; saat menu dibuka, tabel hasil input menjadi tampilan default dan popup otomatis terbuka kembali jika validasi gagal.
- Semua flash sukses ditampilkan sebagai popup global berikon centang dengan animasi, progress auto-dismiss lima detik, tombol tutup, pause saat hover/fokus, mobile, dan dark mode.
- Filter dashboard utama menambahkan cakupan 3, 6, dan 9 bulan kalender termasuk bulan berjalan; KPI, statistik, serta pembanding periode mengikuti rentang yang dipilih.
- Dashboard utama menampilkan hasil input SPKP dan SPAK per triwulan untuk tahun aktif, termasuk capaian 100, skala 4, jumlah responden, progress, dan tombol kelola berbasis permission.
- Submenu UPP memiliki form laporan per tahun/triwulan untuk jenis aduan, tujuan, media, dan tindak lanjut; total kelompok dihitung otomatis, data tampil sebagai tabel, serta tersedia CRUD dan audit.
- Tipografi popup Tambah/Edit Data pada seluruh menu Input Mutu diperbesar, mencakup judul, label, field, helper text, kelompok UPP, total, dan tombol aksi.
- UPP memakai komponen Vue 3 Composition API dengan `v-model.number`, computed total/keseimbangan, watch tahun-triwulan, Axios CRUD tanpa reload, error validasi per-field, loading state, dan notifikasi reaktif; jQuery dihapus.
- Shell aplikasi dan dashboard utama direstrukturisasi menjadi komponen Vue 3 modular (`AppLayout`, `Sidebar`, `Topbar`, `DashboardApp`, `StatCard`, `Sparkline`) dengan navigasi permission-filtered dari Laravel, Heroicons, Tailwind 4, dan vue3-apexcharts; halaman laporan/admin Blade tetap kompatibel.
- Dashboard Vue menambahkan KPI modular, sparkline, tren pelayanan dan pendapatan, skeleton loading, error/retry state, filter periode, target bulanan capability-aware, sidebar collapse/drawer, serta dark mode reaktif.
- FormUpp Vue menambahkan header periode auto-load, badge mode edit, kartu kategori beraksen, sanitasi integer saat blur, computed total tiga kategori utama, panel konsistensi, dan sticky action bar dengan Reset/Simpan.
- Halaman UPP Vue diperkaya dengan hero teal, KPI berwarna, grafik area tren triwulan, donut komposisi media, skeleton loading, empty state, tabel badge modern, tipografi kuat, responsif, dan dark mode.
- Rawat Jalan, Gawat Darurat, dan Rawat Inap dimigrasikan menjadi dashboard Vue 3 penuh dengan DTO Laravel aman, KPI, filter tanggal, ApexCharts beragam, pagination responsif, modal detail angka, loading/empty/disconnected state, dan ekspor server-side tetap utuh.
- KPI pelayanan dashboard utama menjadi tautan ke dashboard detail; label Rawat Jalan dibuat eksplisit, titik/legend grafik dapat diklik, dan shortcut Rawat Jalan/Rawat Inap/IGD membawa periode aktif ke halaman tujuan.
- Renderer grafik pelayanan menormalisasi label/seri, menyediakan empty fallback, dan menyesuaikan tinggi/scroll untuk kategori besar. Tata Usaha dipangkas menjadi tepat lima submenu: dua cara bayar serta tiga laporan keuangan inti.
- Lima laporan Tata Usaha dimigrasikan ke dashboard Vue 3 reusable dengan KPI, grafik sesuai bentuk data, tabel pencarian/pagination, filter periode, ekspor permission-aware, loading, empty state, responsif, dan dark mode.
- Seluruh submenu Penunjang yang tersisa dimigrasikan ke dashboard Vue 3; Radiologi dipindahkan ke Pelayanan, sementara Pengadaan, Penerimaan, Retur Supplier, Barang Tidak Bergerak, dan Ringkasan Piutang dihapus dari katalog aktif serta route lamanya menjadi 404.
- Sidebar Penunjang menampilkan subheading per modul agar label serupa tidak ambigu. Payload Penunjang hanya memuat baris dengan nilai numerik lebih dari nol, dan vendor bulanan tanpa transaksi disaring langsung oleh query.
- Section pelayanan tanpa kategori/seri tidak lagi dihitung sebagai grafik atau halaman; section bernilai nol tetap dianggap data valid dan tetap divisualisasikan.
- Popup form tidak lagi tertutup saat pengguna membuka atau memilih opsi dropdown; klik backdrop hanya diproses bila target klik benar-benar elemen dialog.
- Filter dashboard dan seluruh keluarga laporan menyediakan preset 3, 6, dan 9 bulan yang langsung menerapkan periode tanpa tombol konfirmasi tambahan; rentang manual tetap tersedia.
- Rawat Jalan menambahkan visualisasi Top 10 diagnosis utama ICD-10 dan Top 10 tindakan/prosedur ICD-9 berdasarkan kunjungan unik pada periode terpilih.
- Radiologi menggunakan dashboard Vue penunjang interaktif yang sama dengan laboratorium, termasuk KPI, pemilihan section, grafik, pencarian, pagination, empty/loading state, dan ekspor permission-aware tanpa query tambahan.
- Grafik pelayanan kategori diskrit selalu memakai bar atau donut, sedangkan tren tanggal/bulan memakai area; dashboard utama menampilkan empty-state eksplisit ketika periode tidak memiliki data.
- Bundle frontend memisahkan Vue, Heroicons, dan ApexCharts menjadi chunk vendor stabil agar cache browser lebih efektif.
- Laravel dan Symfony diperbarui ke patch keamanan terbaru setelah advisory Desember 2026.
- Rawat Jalan menampilkan data garis besar sebagai kartu ringkas; grafik dan seluruh rincian baru dirender di modal setelah pengguna memilih Lihat Detail.
- Analitik Top 10 Rawat Jalan digabung menjadi satu daftar bertab: Penyakit Utama, Prosedur ICD-9, dan Tindakan Billing dokter/petugas/kolaborasi.
- Rawat Jalan, Rawat Inap, dan IGD memakai satu panel analitik bertab; hanya tab aktif yang menampilkan grafik dan daftar ranking sehingga halaman lebih ringkas.
- Radiologi dan laporan penunjang lain memakai pola tab yang sama: tab section di atas, grafik di kiri, serta daftar data/ranking di kanan.
- Tab visualisasi Rawat Jalan, Rawat Inap, dan IGD memakai layout wrap biasa tanpa scroll horizontal; seluruh grafik pelayanan distandarkan menjadi area-line chart.
- Seluruh menu Administrasi (`Pengguna & Role`, `Branding Aplikasi`, `Pengaturan Dashboard`, dan `Log Aktivitas & Error`) dimigrasikan ke Vue island yang responsif dengan tabel, filter, form, modal, preview, dan detail interaktif.

### Deprecated

- Belum ada.

### Removed

- Radiologi dihapus dari grup Penunjang dan tetap tersedia pada grup Pelayanan.

- Submenu Inventori Nonmedis dan Inventori Dapur dihapus dari katalog Penunjang.

- Belum ada.

### Fixed

- Login dimigrasikan ke Vue.js dengan layout responsif, toggle password, loading state, remember-me, dan payload aman tanpa password.
- Grafik dashboard utama dan Penunjang menampilkan angka langsung melalui data labels; grafik Penunjang distandarkan menjadi line chart.
- Laporan Obat per Poli/Dokter memakai SQL alias valid, agregasi status Ralan/Ranap yang null-safe, dan object section yang tidak saling termutasi.
- Laporan Obat per Poli/Dokter tidak lagi membuat alias SQL dari ekspresi status; agregasi Ralan/Ranap kini valid, null-safe, dan tidak memutasi object antar-section.
- Login memakai Vue island responsif; grafik dashboard dan Penunjang menampilkan angka langsung, dan grafik Penunjang distandarkan menjadi line chart.

- Menu laporan kini tetap menampilkan seluruh katalog untuk super-admin; laporan yang belum memiliki query diberi label `Roadmap` dan tidak disamarkan sebagai data tersedia.
- Database pengujian dipisahkan ke SQLite in-memory agar `RefreshDatabase` tidak lagi menghapus role atau akun pada database development.
- Ekspor XLSX tidak lagi gagal karena penggunaan method header yang tidak tersedia pada `StreamedResponse`.

### Security

- Larangan eksplisit migration dan operasi tulis pada database SIMRS didokumentasikan.
- Persyaratan least privilege, audit, privasi, secure SDLC, pengelolaan kerentanan, backup, logging, dan pelaporan insiden didokumentasikan.
- Session diregenerasi setelah login, logout memakai POST/CSRF, dan respons memakai CSP, HSTS saat HTTPS, anti-framing, nosniff, serta referrer policy.
- Login dilindungi middleware rate limiter bernama dan formula XLSX yang diawali tab atau carriage return dinetralkan.
- Data pendapatan dashboard hanya dimuat untuk pengguna dengan izin `cashier.view`, sedangkan identitas pasien terbaru hanya ditampilkan untuk pengguna dengan izin `service.view`; cache dashboard dipisahkan berdasarkan cakupan izin.
- Registrasi berstatus batal dikecualikan dari statistik pelayanan; admisi Ranap dihitung satu kali dari baris kamar pertama per `no_rawat` agar perpindahan kamar tidak menggandakan angka.

## Pedoman Entri

- Tulis dampak bagi pengguna atau operator, bukan daftar commit mentah.
- Gunakan kategori `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, dan `Security`.
- Kaitkan issue atau keputusan bila tersedia, tanpa memasukkan data pasien atau informasi sensitif.
- Jangan menyatakan fitur tersedia hanya karena direncanakan dalam PRD.
- Perubahan formula KPI harus menyebut versi definisi dan status persetujuan owner bisnis.
- Perubahan schema database aplikasi, konfigurasi wajib, langkah deploy, dan incompatibility harus dinyatakan dengan jelas.

Contoh format rilis:

```markdown
## [0.1.0] - 2026-10-15

### Added

- Autentikasi akun lokal dan izin `dashboard.view`.

### Security

- Rotasi session setelah login dan rate limiting percobaan login.
```

[Unreleased]: https://example.invalid/eeksekutif/compare/HEAD
