# Log Pengembangan

## 2026-09-23 - Bootstrap Dokumentasi

### Konteks

Repository diperiksa sebagai proyek skeleton Laravel 12 dengan PHP 8.2. PRD menetapkan migrasi aplikasi E-Eksekutif legacy ke aplikasi analitik modern yang membaca data operasional Khanza dan menyimpan data internalnya pada database terpisah.

### Keputusan Bootstrap

- Pertahankan database SIMRS sebagai source of truth data operasional dan gunakan koneksi read-only.
- Pisahkan database aplikasi untuk akun, RBAC, audit, pengaturan, job, cache/session bila relevan, dan metadata ekspor.
- Perlakukan nama koneksi `simrs`, stack UI server-driven, Redis/Horizon, library ekspor, Chart.js, dan library RBAC sebagai target implementasi sampai benar-benar dipasang dan diuji.
- Gunakan Query Object per keluarga laporan agar SQL tidak berada di controller atau Blade.
- Gunakan Domain Service untuk rule lintas tabel dan DTO/View Model untuk kontrak hasil.
- Gunakan satu definisi query/filter bagi layar dan ekspor untuk mencegah perbedaan angka.
- Jadikan permission, audit, klasifikasi sensitivitas, rekonsiliasi, serta performa bagian dari Definition of Done setiap laporan.
- Terapkan migration bertahap: fondasi, MVP pelayanan, inventori, kasir/keuangan, lalu cutover.

### Kondisi Awal yang Ditemukan

- Route web hanya membuka halaman `welcome`.
- Konfigurasi koneksi database masih bawaan Laravel dan belum memiliki koneksi `simrs`.
- `.env.example` masih menggunakan SQLite dan locale Inggris.
- Model domain, report query, policy, audit, dan job ekspor belum ditemukan.
- Test yang tersedia masih test contoh bawaan.
- Dependensi frontend awal adalah Vite dan Tailwind; pilihan Livewire, Alpine, Chart.js, XLSX, dan PDF dari PRD belum terpasang.

### Prinsip Implementasi Berikutnya

- Mulai dari threat model, model izin, kontrak KPI, dan discovery schema sebelum membangun banyak layar.
- Buat mekanisme teknis yang gagal aman jika koneksi `simrs` memiliki privilege tulis atau dipakai untuk migration.
- Gunakan fixture schema dan data sintetis/tersamarkan untuk integration test.
- Verifikasi query dengan `EXPLAIN`, target performa, dan rekonsiliasi terhadap legacy sebelum UAT.
- Catat keputusan arsitektur tahan lama di `TECH.md`; catat perubahan pengguna di `CHANGELOGS.md`.

### Risiko Bootstrap

- Schema Khanza dapat berbeda antar versi atau instalasi.
- Definisi KPI legacy dapat ambigu atau mengandung bug.
- Query analitik dapat membebani database operasional.
- Ekspor dapat memperbesar dampak kebocoran data.
- Dokumentasi target dapat keliru dianggap sebagai fitur yang sudah tersedia; karena itu setiap dokumen membedakan kondisi aktual dan target.

### Langkah Teknis yang Direkomendasikan

1. Tetapkan owner produk, owner keamanan, owner tiap KPI, DBA, dan operator rilis.
2. Selesaikan discovery schema dan katalog data tanpa menyalin data sensitif ke repository.
3. Konfigurasikan database aplikasi dan `simrs` dengan secret manager serta privilege minimum.
4. Tambahkan test yang membuktikan pemisahan koneksi dan penolakan operasi tulis ke SIMRS.
5. Implementasikan autentikasi, RBAC, audit, header keamanan, dan observability.
6. Bangun satu vertical slice laporan prioritas beserta rekonsiliasi dan ekspor.
7. Uji performa, keamanan, aksesibilitas, backup/restore, deploy, dan rollback sebelum memperluas modul.

## Format Entri Berikutnya

Setiap entri sebaiknya berisi tanggal, konteks, keputusan, alternatif yang ditolak, konsekuensi, bukti uji, dan tindak lanjut. Jangan mencatat secret, data pasien, atau detail insiden yang harus tetap privat.

## 2026-12-05 - Preset Periode dan Analitik Pelayanan

### Implementasi

- Preset 3/6/9 bulan pada dashboard dan seluruh dashboard laporan langsung menavigasi ke periode kalender terkait; konversi tanggal memakai waktu lokal browser agar tidak bergeser pada zona waktu Asia/Jakarta.
- Rawat Jalan memperoleh dua section analitik Top 10: diagnosis utama ICD-10 dan prosedur ICD-9, dengan query read-only terikat dan periode registrasi half-open.
- Radiologi dipindahkan dari fallback Blade ke Vue `SupportReportDashboard` yang sudah dipakai laboratorium, tanpa menambah query atau endpoint data baru.
- Grafik kategori pelayanan dipaksa ke bar/donut; hanya data tren tanggal/bulan memakai area. Dashboard menampilkan empty-state bila seluruh seri bernilai nol.
- Chunk Vue, ikon, dan ApexCharts dipisahkan melalui `manualChunks` untuk caching browser yang stabil.

### Verifikasi

- Build Vite berhasil; Vue island dashboard/laporan tetap lazy melalui mount point.
- Seluruh 137 test dan 1.008 assertion lulus.
- Composer dan NPM audit tidak menemukan vulnerability setelah Laravel diperbarui ke 12.75.0 dan Symfony ke patch aman terbaru.

### Catatan Definisi Volume

- Statistik dashboard pelayanan mengecualikan registrasi berstatus `Batal` untuk menggambarkan volume operasional non-batal.
- Laporan Rawat Jalan mempertahankan total legacy yang mencakup seluruh registrasi dan menyediakan section status terpisah termasuk `Batal`. Perbedaan ini disengaja untuk menjaga rekonsiliasi legacy; label/owner KPI perlu disepakati sebelum menyatukan rule bisnis.

## 2026-12-05 - Ringkasan dan Drill-down Rawat Jalan

### Keputusan

- Halaman awal Rawat Jalan menampilkan kartu garis besar agar informasi eksekutif cepat dibaca. Grafik ApexCharts dipindahkan ke modal detail dan baru dirender saat pengguna memilih Lihat Detail.
- Tiga Top 10 disajikan sebagai satu daftar bertab, bukan tiga kartu grafik: diagnosis utama ICD-10, prosedur ICD-9, dan tindakan billing.
- Tindakan billing memakai frekuensi baris dari tiga tabel billing rawat jalan. Metrik ini berbeda dari prosedur ICD-9 dan berbeda dari jumlah kunjungan unik; label UI dipisahkan agar tidak disalahartikan.

### Bukti

- Kontrak Rawat Jalan memiliki 14 query/section tambahan yang teruji, termasuk tiga Top 10.
- Build Vue berhasil; `ServiceReportDashboard` bertambah menjadi sekitar 15 KB dan chunk ApexCharts tetap terpisah/lazy.

### Penyederhanaan UI Bertab

- Kumpulan kartu/pagination grafik pada Rawat Jalan, Rawat Inap, dan IGD diganti menjadi tab section dengan satu panel grafik-daftar aktif.
- Radiologi memakai tab section dari `SupportReportDashboard`; chart dan ranking tampil berdampingan, sementara tab mengganti dataset tanpa reload atau query ulang.
- Perubahan mengurangi jumlah instance ApexCharts aktif pada satu layar dan mempertahankan payload/cache laporan yang sama.

## 2026-12-06 - Migrasi Menu Administrasi ke Vue

- Pengguna & Role, Branding, Pengaturan Dashboard, serta Log Aktivitas/Error menggunakan mount point dan payload JSON Laravel yang di-escape.
- Komponen dimuat dinamis per halaman; bundle administrasi berkisar 3–9 KB dan tidak dimuat pada dashboard/laporan biasa.
- Mutasi tetap memakai form native dengan CSRF, `_method`, Form Request, transaksi, audit, dan proteksi backend yang sudah ada. Tidak dibuat API paralel yang dapat menduplikasi rule keamanan.

## 2026-12-07 - Seluruh Submenu Mutu Berbasis Vue

- Delapan laporan Kendali Mutu & Biaya menggunakan `SupportReportDashboard` dengan tema violet, KPI, preset periode, tab, chart, dan ranking.
- Indikator Mutu Nasional, IKM, SPKP, dan SPAK menggunakan satu `QualityManagementApp` reusable. Payload disiapkan `QualityManagementPresenter`; CRUD backend, validasi, audit, dan permission tidak berubah.
- UPP tetap pada `FormUpp.vue` karena membutuhkan grup input serta perhitungan keseimbangan yang berbeda.

## 2026-12-07 - Konsolidasi Penunjang

- Inventori Nonmedis dan Dapur dihapus dari katalog Penunjang.
- Dashboard Penunjang Vue merangkum seluruh menu Farmasi aktif, Laboratorium, dan Radiologi melalui cache laporan yang sama.
- Stok/aset menampilkan lokasi aktif; defecta menghitung stok global aktif; expiry menampilkan batch, sisa hari, dan lokasi fisik.
- Rawat Jalan menambahkan Datang Sendiri dan estimasi pendapatan pasien umum berbasis payer code terkonfigurasi serta tanggal layanan masing-masing fact.

## 2026-12-08 - Tren Pemanfaatan MJKN pada Dashboard Utama

- Menambahkan agregasi seri `mjkn_booking`, `mjkn_checkin`, dan `mjkn_batal` serta objek lengkap `mjkn` (per poliklinik, jenis kunjungan, dan Task ID 1–7 & 99 dari `referensi_mobilejkn_bpjs_taskid`) pada `DashboardService::statistics()` (`v4`) dengan degradasi aman apabila tabel belum tersedia.
- Mengekstrak komponen reusable `resources/js/components/shared/MjknSummaryPanel.vue` agar tampilan panel **Bridging BPJS · Mobile JKN & Antrian Online** pada Dashboard Utama (`DashboardApp.vue`) dan Dashboard Rawat Jalan (`ServiceReportDashboard.vue`) seragam, ditambah tab grafik **Tren Pemanfaatan MJKN** di Dashboard Utama.

## 2026-12-08 - Borderless Admin, Desain Vue UPP, Detail Kedaluwarsa, Stok Obat Pasien Ranap, dan Laporan MJKN + Task ID

- Menghilangkan border panel pada `AdminBrandingApp.vue`, `AdminDashboardSettingsApp.vue`, dan `AdminActivityLogsApp.vue`, serta merapikan kontrol input dengan border halus `border-slate-200`.
- Menyelaraskan tampilan `FormUpp.vue` dan `resources/views/quality-indicators/upp.blade.php` dengan sistem desain Vue 3 + Tailwind Input Mutu (hero gradasi ungu, panel tanpa border, modal Vue reaktif) sambil mempertahankan seluruh kontrak API/validasi/test UPP.
- Memperbarui `PharmacyReport::expired()` dan `SupportReportDashboard.vue` agar menampilkan `Kode Obat - Nama Obat` pada grafik/ranking serta tabel detail obat kedaluwarsa 3 bulan dengan filter depo dan badge sisa hari.
- Memperbarui `PharmacyReport::medicineBy('dokter')` agar tab `Obat per dokter - Rawat Inap` membaca penggunaan obat dari tabel `stok_obat_pasien` (`sop.tanggal`, `sop.jumlah`, `b.dasar`) dan digabungkan dengan `detail_pemberian_obat` Ralan pada tab `Semua`.
- Menambahkan laporan **Penggunaan Mobile JKN (MJKN)** dan **Task ID Bridging Antrian Online (1–7 & 99)** pada `ServiceVolumeReport::outpatientMobileJkn()` (dengan degradasi aman bila tabel MJKN belum tersedia) dan panel interaktif pada `ServiceReportDashboard.vue` (`schema-v13`).

## 2026-12-08 - Perbaikan Sisa Stok per Depo, Detail Obat & Darurat Stok, Jumlah Keluar Pemberian Obat, dan Urutan Grafik DESC/ASC

- Memperbaiki query `PharmacyReport::stock()` (berbasis `gudangbarang` aktif + `bangsal` aktif + `databarang` aktif dengan `LEFT JOIN` master dan `HAVING SUM(st.stok) > 0`), menggabungkan depo bernama sama secara case-insensitive/trim, dan menampilkan rekap teragregasi per Depo/Jenis/Kategori/Golongan serta tabel detail per barang-depo; memperbaiki bug penjumlahan `stok + nilai_aset` dan format KPI pada `SupportReportDashboard.vue`.
- Memperkaya `PharmacyReport::defecta()` dengan `saat_ini`, `minimal`, `kekurangan`, `status_stok`, dan stok per depo aktif, ditampilkan sebagai grafik perbandingan plus tabel detail dengan filter status di `SupportReportDashboard.vue`.
- Menambahkan tabel detail lengkap nama obat & jumlah keluar (dengan filter poliklinik/dokter dan pencarian) pada submenu `obat-per-poli` dan `obat-per-dokter`, serta menyertakan `jumlah` obat keluar pada seluruh 6 section grafik `pemberian-obat`.
- Menambahkan tombol urutan **DESC / ASC** pada seluruh tampilan data rekapan berbasis grafik (`SupportReportDashboard`, `ServiceReportDashboard`, `AdministrativeReportDashboard`, `SupportOverviewDashboard`); cache key laporan dinaikkan ke `schema-v12`.

## 2026-12-08 - Dashboard Pendapatan Non-BPJS, Rekap Antrian Mutu, Input Mutu Tanpa Border, dan Optimasi Performa

- Menggabungkan submenu `pembayaran-cara-bayar` dan `pendapatan-cara-bayar` pada Tata Usaha menjadi satu submenu `dashboard-pendapatan` (`CashierReport`) dengan filter Non-BPJS (`NOT LIKE '%BPJS%'`, `NOT LIKE '%JKN%'`, `NOT LIKE 'BPJ%'`), ringkasan KPI, grafik tren, donat komposisi, perbandingan Ralan vs Ranap, ranking, serta tabel rincian pada `AdministrativeReportDashboard.vue`.
- Menambahkan rekap **Jumlah Antrian** dan **Rata-rata Waktu Dilayani (Menit)** pada seluruh 8 submenu `QualityReport` (termasuk `perkiraan-biaya-ranap` per bangsal) serta grafik terpisah pada `SupportReportDashboard.vue` agar satuan antrian dan menit tidak tercampur.
- Menghilangkan border panel pada seluruh halaman Input Mutu (`QualityManagementApp.vue` dan gaya `.upp-*` / `.quality-data-table-panel` di `app.css`) agar konsisten dengan gaya panel bersih menu lainnya.
- Optimasi performa tanpa mengubah konsep sistem: menggabung 3 scan `durationReport` menjadi 1 query terkelompok, memindahkan agregasi `pharmacyDuration`/`requestDuration` ke SQL (1 baris hasil alih-alih memuat seluruh baris transaksi ke PHP), mengganti 6 subquery full-table scan pada `inpatientCost` menjadi correlated lookup per `no_rawat` aktif, memo cache per-request pada `ReportManager` (`schema-v11`), menghapus duplikasi view composer `dashboard`, serta memuat `vue3-apexcharts` secara asinkron dengan animasi ringan di seluruh dashboard Vue.

## 2026-12-08 - Normalisasi Geografis Pasien dan Peta Choropleth NTB

- Menambahkan `App\Services\Simrs\GeographyNormalizer` untuk menormalkan dan menggabungkan nama kabupaten/kota yang memiliki kata/singkatan sama (`Mataram`/`Kota Mataram`, `lotim`/`Lombok Timur`, `lobar`/`Lombok Barat`, `loteng`/`Lombok Tengah`, `klu`/`Lotara`/`Lombok Utara`, `ksb`/`Sumbawa Barat`, `Sumbawa Besar`/`Sumbawa`, `Kab.`/`Kabupaten`, serta konsolidasi nama kota/kabupaten umum lainnya) di `ServiceVolumeReport` dan `DashboardService`.
- Menghapus `LIMIT` dini pada query SQL geografis agar seluruh variasi nama digabung lebih dulu di PHP tanpa kehilangan data; cache key laporan dan dashboard dinaikkan (`schema-v10`, `v10`).
- Mengganti tampilan grid `Peta Sederhana` pada `ServiceReportDashboard` (termasuk modal detail) dengan komponen peta choropleth interaktif `PatientGeographyMap.vue` menggunakan Leaflet + `ntb-adm2.geojson` lokal (tanpa tile server eksternal), lengkap dengan badge jumlah pasien per wilayah, tooltip persentase, legenda kepadatan, fokus klik dua arah dengan daftar ranking, serta chip wilayah luar NTB/lainnya.

## 2026-12-07 - Demografi Pelayanan dan Penyaringan IGD

- Rawat Jalan dan Rawat Inap menambahkan kelompok umur, pendidikan, pekerjaan, dan kabupaten/kota berbasis `DISTINCT no_rawat`.
- Umur dihitung pada tanggal event; Rawat Inap memakai admission pertama per episode, bukan setiap perpindahan kamar.
- Bangsal IGD dikeluarkan memakai allow-list kode `SIMRS_IGD_WARD_CODES`, bukan pencarian nama bebas.
- Section geografis ditampilkan sebagai peta sederhana grid/bubble tanpa tile atau geocoding eksternal.
- Row numerik nol disaring dari payload visualisasi Rawat Inap, sedangkan bed aktif kosong tetap valid dan tidak dibuang.

## 2026-09-23 - Vertical Slice Aplikasi

### Implementasi

- Laravel dipasang pada PHP 8.2 dengan aplikasi internal SQLite untuk development.
- Koneksi `simrs` ditambahkan terpisah dan dibungkus `ReadOnlySimrs` yang hanya menerima SELECT/CTE read-only.
- Autentikasi session, rate limit, status akun, RBAC internal, audit, dan security headers diterapkan.
- Dashboard serta empat laporan pelayanan menggunakan query berparameter; seluruh domain lain tersedia dalam katalog dengan status belum diimplementasikan.
- Ekspor CSV memakai query yang sama dengan layar, permission `report.export`, audit, dan formula neutralization.
- UI Blade responsif dibangun tanpa menambah SPA atau paket UI eksternal.

### Bukti Verifikasi Awal

- Migration dan seeder hanya dijalankan pada koneksi aplikasi SQLite.
- `npm install` melaporkan nol vulnerability dan build Vite berhasil.
- Composer audit melaporkan tidak ada advisory.
- Test read-only, autentikasi, akun nonaktif, RBAC, dan security header ditambahkan.

### Batasan

- Belum ada environment SIMRS representatif untuk rekonsiliasi angka dan `EXPLAIN` query.
- Laporan di luar dashboard/rawat jalan/IGD/lab/radiologi belum memiliki query aktif.

## 2026-09-23 - Administrasi Akses

### Masalah

Beberapa pengguna super-admin melihat menu atau akses laporan tidak lengkap ketika pivot permission tidak tersinkron atau role belum diperbarui. Selain itu pembuatan pengguna dan role masih harus dilakukan melalui CLI.

### Keputusan

- Role `super-admin` memiliki akses penuh melalui pemeriksaan role eksplisit, tidak bergantung pada setiap baris pivot permission.
- Halaman `/administrasi/akses` menjadi pusat pembuatan user, pembuatan role, assignment permission, dan aktivasi akun.
- `super-admin` adalah role sistem yang tidak boleh diedit; pemberiannya hanya boleh dilakukan oleh super-admin.
- Akun administrator yang sedang login tidak dapat menonaktifkan dirinya sendiri.
- Menu roadmap tetap terlihat untuk super-admin agar cakupan implementasi dapat dibedakan dari masalah permission.

### Bukti

- Test suite: 16 test dan 37 assertion lulus.
- Route administrasi terdaftar: daftar akses, buat user, update akses user, buat role, dan update role.
- Build Vite berhasil setelah perubahan UI administrasi.

### Koreksi Isolasi Test

- PHPUnit sebelumnya mewarisi database SQLite development karena konfigurasi in-memory masih dikomentari.
- `RefreshDatabase` dapat mengosongkan role dan akun lokal setelah test, sehingga menu super-admin hilang pada sesi berikutnya.
- PHPUnit sekarang memaksa `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:` agar test tidak pernah menyentuh database aplikasi lokal.
- Ekspor asinkron, Horizon, dan MFA belum diimplementasikan. XLSX, PDF, administrasi pengguna, serta dukungan Redis untuk cache SIMRS sudah tersedia; deployment wajib menyediakan layanan Redis bila `SIMRS_CACHE_STORE=redis` digunakan.

## 2026-11-21 - Remediasi Audit Performa Loading

### Keputusan

- Naikkan TTL cache dashboard dari 120 menjadi 300 detik dan gunakan Redis sebagai default konfigurasi deployment.
- Hangatkan cache dashboard hari berjalan setiap lima menit melalui command read-only `simrs:warm-dashboard`.
- Gabungkan empat agregasi `kamar_inap` dashboard menjadi satu query dan hilangkan `COALESCE` dari predicate stok positif.
- Pertahankan pagination laporan saat ini; migrasi ke `LIMIT/OFFSET` SQL memerlukan kontrak summary/detail baru per query object agar layar dan ekspor tidak berbeda.
- Pertahankan rendering dashboard sinkron pada tahap ini; endpoint widget asinkron memerlukan perubahan arsitektur, observability, dan fallback UI terpisah.

### Bukti

- Seluruh 53 test dengan 315 assertion lulus.
- Scheduler mendaftarkan `simrs:warm-dashboard` setiap lima menit.
- Pint dan build Vite lulus; audit npm tidak menemukan kerentanan.

## 2026-12-08 - Perbaikan Dashboard Utama, Satu Sehat, Rujukan Dokter Praktek, dan Penyelarasan Penunjang

### Konteks

Pengguna melaporkan enam penyempurnaan: (1) grafik Tren Pendapatan di Dashboard Utama kosong, (2) kategori rujukan `Dokter Praktek` pada Pelayanan Per Perujuk Rawat Jalan, (3) panel Tren Pengiriman Satu Sehat di Dashboard Utama beserta jumlah terkirim, persentase, dan unit/instalasi pengirim, (4) tombol periode `Hari Ini` tidak merespon saat diklik, (5) penyederhanaan tab MJKN di Dashboard Utama hanya untuk `Tren Pemanfaatan MJKN` dan `Jenis Kunjungan MJKN`, serta (6) penyelarasan tab Dashboard Penunjang dengan konsep masing-masing submenunya (misalnya Darurat Stok memakai nama obat, jumlah stok/minimal, dan status stok).

### Keputusan

- **Tren Pendapatan (`DashboardService::get`)**: mengganti join `tagihan_sadewa` yang sering kosong di instalasi Khanza dengan agregasi langsung dari `detail_nota_jalan` + `nota_jalan`, `detail_nota_inap` + `nota_inap`, `penjualan` + `detailjual` (`status = 'Sudah Dibayar'`), dan `deposit` (otomatis bulanan untuk rentang > 62 hari), serta memisahkan konfigurasi grafik `revenueChartOptions` agar tidak mewarisi handler klik pelayanan. Cache key dinaikkan ke `v11`.
- **Kategori Rujukan `Dokter Praktek` (`ServiceVolumeReport::referrerCategories`)**: menambahkan cabang `CASE` sebelum `Klinik` yang mendeteksi kata kunci `dokter`, `drg`, `dr`, `praktek`, `praktik`, dan `klinik pribadi` (tetap setelah `Rumah Sakit` agar nama RS yang memuat gelar `dr.` tetap dikelompokkan sebagai `Rumah Sakit`). Cache report dinaikkan ke `schema-v14`.
- **Tren Pengiriman Satu Sehat (`DashboardService::statistics` & `SatusehatSummaryPanel.vue`)**: menambahkan satu query teragregasi `reg_periksa` + `poliklinik` + `satu_sehat_encounter` (terproteksi `try/catch` bila tabel belum ada, dengan filter `r.stts <> 'Batal'`), menghasilkan tren jumlah terkirim dan persentase per bucket serta rincian unit dan instalasi (`Rawat Jalan`, `Rawat Inap`, `IGD`). Cache statistik dinaikkan ke `v5`.
- **Tombol `Hari Ini` & Tab MJKN Dashboard Utama (`DashboardApp.vue`, `MjknSummaryPanel.vue`)**: mengganti radio input periode menjadi `<button type="button">` sehingga klik pada `Hari Ini` selalu memicu reload data hari ini; menambahkan prop `visibleTabs` dan `defaultTab` pada `MjknSummaryPanel` sehingga Dashboard Utama hanya menampilkan `trend` dan `jenis` sementara Dashboard Rawat Jalan tetap utuh.
- **Penyelarasan Tab Dashboard Penunjang (`SupportDashboardController.php`, `SupportOverviewDashboard.vue`)**: membangun formatter khusus per jenis submenu (`darurat-stok`, `sisa-stok`, `kedaluwarsa`, `obat-per-poli`, `obat-per-dokter`, `pemberian-obat`, transaksi farmasi, dan `vendor-bulanan`) dengan fallback aman untuk skema generik, lengkap dengan KPI ringkas tab aktif, grafik grouped bar `Stok Saat Ini vs Batas Minimal` untuk `darurat-stok`, dan badge status stok/kedaluwarsa.

### Bukti Verifikasi

- `npm run build` lulus (`vite build` bersih).
- `php vendor/bin/pint --test` pada seluruh file PHP yang diubah lulus (`passed`).
- `php artisan test --compact` lulus penuh: **162 passed (1263 assertions)**.

## 2026-12-08 - Modul Input Data Inovasi (5 Submenu Sesuai PRD)

### Konteks

Menambahkan menu baru **Input Data Inovasi** tepat setelah **Input Mutu** berisi 5 modul form terstruktur sesuai PRD (`Inovasi Pojok Healing`, `Psikolog Goes To School (PGTS)`, `Aplikasi Mutiara Sukma`, `Fitur Lapor Budir Mutiara Sukma`, dan `SI DOIREG`) pada database aplikasi internal (tanpa menyentuh koneksi read-only `simrs`).

### Keputusan

- **Skema Database Aplikasi**: menambahkan migration `2026_12_08_000010_create_innovation_tables.php` untuk 5 tabel (`inovasi_pojok_healing`, `inovasi_pgts`, `inovasi_mutiara_sukma`, `inovasi_lapor_budir`, `inovasi_si_doireg`) dengan unique index `['tahun', 'periode']`, kolom `jumlah_sekolah` nullable pada `inovasi_pgts`, tipe integer/bigint murni untuk seluruh metrik numerik, serta `created_by`/`updated_by`.
- **RBAC & Navigasi**: menambahkan permission `innovation.manage` di `RbacSeeder` (tersedia penuh untuk `super-admin` dan dapat ditetapkan pada role lain via `/administrasi/akses`), serta memperluas middleware `EnsurePermission` agar mendukung multi-permission OR (`innovation.manage,quality-indicator.manage`) sehingga `sub-admin-mutu` juga langsung dapat mengakses tanpa mengubah definisi role existing.
- **Validasi & UX**: `InnovationRecordRequest` menormalkan periode kosong ke `'Tahunan'`, mengonversi string pemisah ribuan (`1.583.701`, `17,136`) ke integer murni, memblokir duplikasi `(tahun, periode)` case-insensitive, dan menegakkan relasi matematis Pojok Healing (`jk_perempuan + jk_laki_laki === jumlah_sasaran` dan jumlah 7 kelompok usia `=== jumlah_sasaran`). Komponen `InnovationManagementApp.vue` menerapkan masking ribuan otomatis, indikator real-time, warning lunak skrining, tabel grouped header, grafik ApexCharts, modal konfirmasi hapus, serta ekspor Excel (`.xlsx`) dan CSV (`.csv`).

### Bukti Verifikasi

- Migration `2026_12_08_000010_create_innovation_tables` dan `RbacSeeder` berhasil dijalankan pada database aplikasi.
- `npm run build` (`vite build`) lulus.
- `php vendor/bin/pint --test` pada seluruh 14 file PHP baru/diubah lulus (`passed`).
- `php artisan test --compact tests/Feature/InnovationDataTest.php tests/Feature/NationalQualityIndicatorTest.php tests/Feature/VueFrontendContractTest.php tests/Feature/AccessManagementTest.php` lulus: **29 passed (166 assertions)**.

## 2026-12-08 - Arsitektur Incremental Caching (Delta Sync) Berbasis Redis

### Konteks

Untuk meminimalkan beban query ke database operasional SIMRS Khanza (`simrs` read-only) dan menyajikan data dashboard/laporan dengan latensi sub-milidetik, sistem ditingkatkan ke pola **Cache-Aside + Incremental Delta Sync** terjadwal setiap 10 menit.

### Keputusan

- **Isolasi Koneksi & Prefix Redis**: menambahkan koneksi `incremental` pada `config/database.php` (`REDIS_INCREMENTAL_DB=4`, prefix `eeksekutif_inc_`) terpisah dari DB cache umum (`1`), session (`2`), dan queue (`3`).
- **Katalog Dataset Read-Only (`config/incremental_cache.php`)**: memetakan 7 dataset utama SIMRS Khanza (`reg_periksa`, `kamar_inap`, `pendapatan_harian`, `pemberian_obat`, `mobile_jkn`, `satu_sehat`, `lab_radiologi`), masing-masing dengan Primary Key unik, kolom watermark, `initial_sql`, dan `delta_sql` (`WHERE watermark > ?` / tanggal mutakhir).
- **Engine `IncrementalCacheService`**:
  - `getAllData()`: membaca langsung dari Redis Hash (`HGETALL`), memicu `initial_load` aman bila cache kosong/ter-flush, dengan fallback cache otomatis bila Redis tidak tersedia.
  - `syncDeltaData()`: dilindungi `Cache::lock()`, men-query hanya delta berdasarkan `last_watermark`, menggabungkan baris ke Hash via `Redis::pipeline()` dalam chunk 500 baris, menjaga seluruh baris lama tetap utuh, memperbarui metadata watermark, dan menaikkan revisi dataset hanya bila `synced_rows > 0`.
  - `forceRefresh()`: menghapus Hash & watermark dataset lalu memuat ulang data awal.
- **Integrasi Menyeluruh**: `DashboardService` dan `ReportManager` menyematkan revisi delta per modul pada cache key untuk periode aktif (`rev-N`), sementara periode historis yang sudah tutup (`to < today - recent_days`) memakai tag `rev-hist` yang immutable. Command `cache:sync-incremental` dijadwalkan setiap 10 menit di `routes/console.php` dan hanya menyegarkan dashboard/laporan terdampak ketika baris delta > 0.

### Bukti Verifikasi

- `php vendor/bin/pint --test` pada seluruh 11 file PHP terkait lulus (`passed`).
- `php artisan test --compact tests/Feature/IncrementalCacheTest.php tests/Unit/ReportCacheTest.php tests/Unit/SimrsCacheTest.php tests/Unit/DashboardStatisticsTest.php tests/Unit/DashboardDemographicsTest.php tests/Feature/RedisCacheCommandTest.php` lulus: **16 passed (152 assertions)**.

## 2026-12-09 - Remediasi Bottleneck Loading Dashboard, Pelayanan, Penunjang, & Redis Fallback

### Akar Masalah yang Ditemukan

1. **Redis tidak aktif (`127.0.0.1:6379` tertutup) + `REDIS_CLIENT=phpredis` tanpa ekstensi `redis`**: cooldown kegagalan sebelumnya hanya berupa variabel `static` per proses PHP sehingga setiap HTTP request kembali mencoba konek ke Redis dan menunggu timeout sebelum fallback ke cache `file`.
2. **Dashboard Utama menjalankan 14–15 query tidak terpakai**: `DashboardController::__invoke()` memanggil `DashboardService::get()` penuh padahal `DashboardApp.vue` hanya memakai `dailyRevenue`; selain itu `DashboardService::statistics()` memindai 2 tahun penuh `reg_periksa` & `kamar_inap` dengan correlated `EXISTS` subquery.
3. **Pelayanan (Rawat Jalan, Ranap, IGD) menjalankan laporan 2 kali**: `ReportController::show()` memanggil `ReportManager::get()` kedua kali untuk `$previousResult` (44 query pada Rawat Jalan) padahal `ServiceReportDashboard.vue` tidak merender delta tersebut.
4. **Dashboard Penunjang menjalankan 12 laporan berurutan tanpa cache wrapper** dan TTL cache hari berjalan terlalu singkat (120 detik).

### Perbaikan

- `config/database.php`, `config/simrs.php`, `SimrsCache.php`, `IncrementalCacheService.php`: auto-fallback ke `predis` bila `ext-redis` tidak tersedia, timeout koneksi Redis cepat (`0.8s`/`1.5s`), cooldown kegagalan Redis disimpan persisten lintas-request di fallback store selama 60 detik, dan TTL default cache dinaikkan ke 600 detik.
- `DashboardController.php` & `DashboardService.php`: mode `$revenueOnly = true` (0 query tanpa `cashier.view`, 1 query dengan `cashier.view`), scan `statistics()` dipersempit ke bulan aktif, subquery `kamar_inap` disederhanakan, dan query `referensi_mobilejkn_bpjs_taskid` didorong dari indeks `reg_periksa.tgl_registrasi`.
- `ReportController.php` & `ServiceVolumeReport.php`: menghapus eksekusi ganda `$previousResult` (pengurangan query 50%) dan mengoptimalkan urutan join `referensi_mobilejkn_bpjs_taskid`.
- `SupportDashboardController.php`: membungkus katalog 12 tab Dashboard Penunjang dalam `SimrsCache::remember()` berbasis revisi delta.

### Bukti Verifikasi

- `php vendor/bin/pint --test` pada seluruh 10 file PHP yang dioptimasi lulus (`passed`).
- `php artisan test --compact` pada 11 suite terkait lulus penuh: **32 passed (326 assertions)**.

## 2026-12-09 - Periode Harian/Mingguan (Minggu 1–4), Perbaikan 6 & 9 Bulan, Grafik UPP, dan Panel Inovasi Dashboard Utama

### Konteks

Menindaklanjuti 4 permintaan lanjutan: (1) penambahan periode Harian dan Mingguan (Mingguan = per hari; Bulanan = Minggu 1–4/5) di seluruh tampilan data, (2) perbaikan kegagalan muat saat memilih 6 Bulan dan 9 Bulan, (3) tampilan grafik & informasi pemanfaatan Input Data Inovasi di Dashboard Utama, dan (4) tambahan grafik UPP dari Input Mutu di Dashboard Utama.

### Keputusan

- **Perbaikan 6 Bulan & 9 Bulan**: hasil inspeksi log (`Maximum execution time of 1200 seconds exceeded`) menunjukkan query `kamar_inap` dengan correlated `NOT EXISTS + EXISTS` serta scan penuh `inpatientDemographics` dan `referensi_mobilejkn_bpjs_taskid` menyebabkan timeout pada rentang 6–9 bulan. Seluruh query tersebut ditulis ulang berbasis agregasi `MIN(tgl_masuk) GROUP BY no_rawat`, `INNER JOIN` langsung untuk lab, penghapusan query Task ID yang tidak dipakai di Dashboard Utama (`$includeTaskIds = false`), batas minimal `date_range_max_days = 366`, dan `PDO::ATTR_TIMEOUT` minimal 15 detik.
- **Periode Harian & Mingguan**: menambahkan `display_mode=week` (7 hari terakhir per hari), `period=daily` & `period=monthly_weeks` (`Minggu 1`–`Minggu 4/5`) di `DashboardService`/`DashboardFilterRequest`/`DashboardApp.vue`, toggle `Minggu 1-4` vs `Per Hari` pada Dashboard Utama & Dashboard Pendapatan, section `Pelayanan Per Minggu` (diturunkan dari `$daily` tanpa query tambahan) di `ServiceVolumeReport` + tab `Mingguan` di `ServiceReportDashboard.vue`, serta tombol preset `Hari Ini`, `Mingguan (7 Hari)`, `Bulan Ini`, `3/6/9 Bulan` di seluruh dashboard.
- **Grafik UPP & Input Data Inovasi di Dashboard Utama**: `DashboardController::__invoke()` menyertakan payload lokal `upp` (`ComplaintManagementReport`) dan `innovations` (5 tabel inovasi) yang dirender oleh komponen Vue `UppDashboardPanel.vue` dan `InnovationDashboardPanel.vue` tanpa membebani database `simrs`.

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `5.83s`.
- `php vendor/bin/pint --test` pada seluruh 9 file PHP terkait lulus (`passed`).
- `php artisan test --compact` pada 8 suite terkait (`DashboardStatisticsTest`, `DashboardDisplayModeTest`, `DashboardDataTest`, `VueFrontendContractTest`, `ServiceChartOnlyReportsTest`, `ReferrerCategoryReportTest`, `InnovationDataTest`, `IncrementalCacheTest`) lulus penuh: **31 passed (330 assertions)**.

## 2026-12-09 - Penyeragaman Arsitektur Redis/Cache (Stale-While-Revalidate) di Seluruh Dashboard

### Konteks

Menyeragamkan pola caching cepat seperti pada Dashboard Utama ke seluruh dashboard lainnya (Pelayanan, Penunjang, Farmasi, Mutu, Tata Usaha, Keuangan, Input Mutu, dan Input Data Inovasi) agar seluruh halaman memuat cepat dan tidak memblokir pengguna saat TTL segar berakhir.

### Keputusan

- **Stale-While-Revalidate (`SimrsCache::rememberStaleWhileRevalidate`)**: memisahkan `freshTtl` (default 600 detik) dan `staleTtl` (default 3600 detik). Bila cache melewati `freshTtl` tetapi masih dalam `staleTtl`, sistem tetap merespons instan dari Redis/fallback dan menjadwalkan penyegaran senyap pasca-response melalui `app()->terminating()` dengan atomic lock `:swr`.
- **Unified `DashboardCacheService`**: menyediakan namespace cache per domain (`quality`, `innovation`, `report_payload`) dengan invalidasi O(1) berbasis nomor revisi (`invalidate($domain)`) tanpa scan key Redis, memanfaatkan helper `getScalar()` / `putScalarForever()` di `SimrsCache` agar tetap aman terhadap cooldown Redis.
- **Cakupan Menyeluruh**:
  - `DashboardService`, `ReportManager`, `ReportController` (payload Vue terkompilasi), dan `SupportDashboardController` memakai SWR + revisi delta.
  - Seluruh 5 controller Input Mutu (IMN, IKM, SPKP, SPAK, UPP), `InnovationDataController`, dan panel lokal `DashboardController` memakai `DashboardCacheService` dengan invalidasi otomatis pada `store`/`update`/`destroy`.
- **Pre-Warming Terjadwal (`simrs:warm-all`)**: menghangatkan Dashboard Utama (hari ini, revenue-only, mingguan, minggu 1–4, bulanan) beserta 13 dashboard laporan prioritas (`pelayanan`, `farmasi`, `kasir`, `mutu`) setiap 10 menit di `routes/console.php`.

### Bukti Verifikasi

- `php vendor/bin/pint --test` pada seluruh 17 file PHP terkait lulus (`passed`).
- `php artisan test --compact` pada 11 suite terkait (termasuk `UnifiedDashboardCacheTest`) lulus penuh: **51 passed (408 assertions)**.

## 2026-12-09 - Optimasi Query & Pre-Warming Dashboard Rawat Jalan (3, 6, dan 9 Bulan)

### Akar Masalah

Pada rentang 3, 6, dan 9 bulan di Dashboard Rawat Jalan (`ServiceVolumeReport`), terdapat 5 bottleneck SQL utama: (1) 4 full-scan duplikat `reg_periksa` untuk Cara Bayar, Dokter, Poliklinik, dan Bulanan; (2) `topBillingActions` menggabungkan `rawat_jl_dr/pr/drpr` tanpa filter tanggal `x.tgl_perawatan`; (3) `generalOutpatientRevenue` memindai seluruh baris `detail_periksa_lab` sebelum menyaring pasien umum (`kd_pj`); (4) `COUNT(DISTINCT)` berulang pada PK unik di demografi, diagnosa, prosedur, dan `referensi_mobilejkn_bpjs_taskid`; serta (5) preset 3/6/9 bulan belum ikut dihangatkan oleh `simrs:warm-all`.

### Perbaikan

- `ServiceVolumeReport.php`: menurunkan Cara Bayar, Dokter, Poliklinik, dan Bulanan di memori (21 → 17 query), memperbaiki `GROUP BY r.tgl_registrasi`, menambahkan filter `x.tgl_perawatan` pada `rawat_jl_*`, mendorong join dari `reg_periksa` pada `generalOutpatientRevenue` / `diagnosa_pasien` / `prosedur_pasien`, dan mengganti `COUNT(DISTINCT)` pada PK unik menjadi `COUNT(*)` / `SUM(CASE ...)`.
- `ReportManager.php`: menaikkan cache schema ke `schema-v15` dan TTL multi-bulan (`>= 60 hari`) menjadi 1800 detik (SWR stale 7200 detik).
- `WarmAllDashboards.php` & `routes/console.php`: menambahkan flag `--long-ranges` untuk menghangatkan preset 3, 6, dan 9 bulan pada Dashboard Utama & Pelayanan setiap 10 menit.

### Bukti Verifikasi

- `php vendor/bin/pint --test` pada seluruh 10 file PHP terkait lulus (`passed`).
- `php artisan test --compact` pada 8 suite terkait lulus penuh: **17 passed (190 assertions)** dalam `3.60s`.

## 2026-12-09 - Default Hari Ini & Penyesuaian Redis Dashboard Penunjang dan Dashboard Pendapatan

### Konteks

Dashboard Penunjang (`/penunjang`) sebelumnya memuat default 30 hari terakhir (12 tab laporan sekaligus) dan kunci Redis terkompilasinya belum ikut dihangatkan oleh `simrs:warm-all`, sedangkan Dashboard Pendapatan (`/laporan/kasir/dashboard-pendapatan`) masih menjalankan 2 query `UNION ALL` besar meski hanya membuka 1 hari (`Hari Ini`) serta belum ikut dihangatkan untuk rentang 3/6/9 bulan.

### Perbaikan

- **`SupportOverviewService` & `SupportDashboardController`**: mengubah default `$from` pada `/penunjang` dari `subDays(29)` menjadi `CarbonImmutable::today()`, memindahkan builder 12-tab + Redis SWR (`simrs:support-overview:v3:rev-*:p*:s*:{from}:{to}`, revisi delta `farmasi` + `pelayanan`, TTL multi-bulan `>= 60 hari`) ke `SupportOverviewService` agar berbagi kunci cache identik dengan `simrs:warm-all`, serta menambahkan tombol **Perbarui** (`?refresh=1`) di `SupportOverviewDashboard.vue`.
- **`CashierReport` & `ReportController`**: mempertahankan default **Hari Ini** (`today` s/d `today`) pada `kasir/dashboard-pendapatan` dan memangkas query kedua pada rentang 1 hari (`$from->isSameDay($to)`) dengan menurunkan titik tren harian langsung di PHP dari hasil `$methods` (2 query → 1 query).
- **`WarmAllDashboards` (`simrs:warm-all`)**: menambahkan sesi pre-warming khusus **Dashboard Penunjang** (`Hari Ini` untuk kombinasi izin `farmasi+pelayanan` dan `farmasi`) serta menambahkan `kasir:dashboard-pendapatan` ke pre-warming `--long-ranges` (3, 6, 9 bulan) selain **Hari Ini**.

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `5.78s`.
- `php vendor/bin/pint --test` pada seluruh 6 file PHP terkait lulus (`passed`).
- `php artisan test --compact` pada 5 suite terkait (`SupportDashboardTest`, `ReportDateFilterTest`, `CashierPaymentMethodReportTest`, `CashierPaymentMethodChartTest`, `UnifiedDashboardCacheTest`) lulus penuh: **13 passed (112 assertions)** dalam `18.32s`.

## 2026-12-09 - Penambahan Kategori Pengiriman Resource FHIR Satu Sehat di Dashboard Utama

### Konteks

Panel Satu Sehat pada Dashboard Utama sebelumnya hanya menampilkan metrik `satu_sehat_encounter` (tren pengiriman, persentase, dan unit pengirim). Pengguna meminta kelengkapan kategori pengiriman data Satu Sehat (Encounter dan resource FHIR lainnya) langsung pada panel Satu Sehat di Dashboard Utama.

### Implementasi & Optimasi

- **Audit Schema & Optimasi Query (`DashboardService::satusehatCategoryRows`)**:
  - Memetakan 33 tabel transaksi `satu_sehat_*` SIMRS Khanza ke **17 kategori resource FHIR** standar dalam 4 kelompok (`Kunjungan`, `Klinis`, `Farmasi`, `Penunjang`) beserta sub-rincian (10 jenis TTV, non-racikan/racikan obat, klinis/telaah farmasi, serta lab/radiologi).
  - Karena `reg_periksa` pada SIMRS Khanza hanya memiliki `PRIMARY (no_rawat)` tanpa indeks `tgl_registrasi`, CTE `WITH v AS (...)` memanfaatkan filter rentang primary key `r.no_rawat >= YYYY/MM/DD/ AND r.no_rawat < YYYY/MM/DD/` (±1 hari) bersama filter eksak `r.tgl_registrasi`, memangkas waktu eksekusi 33 tabel dari `~3,5 detik` menjadi **`~41 ms`** (1 hari), **`~147 ms`** (1 bulan), dan **`~260 ms`** (3 bulan), serta menyediakan fallback aman jika ada tabel opsional yang belum tersedia.
  - Versi cache Redis SWR `DashboardService::statistics()` dinaikkan ke `v8` agar seluruh payload baru langsung ter-cache dan ikut dihangatkan oleh `simrs:warm-all --long-ranges`.
- **UI Panel Satu Sehat (`SatusehatSummaryPanel.vue`)**:
  - Menambahkan KPI **Total Data Resource FHIR** (`activeCategoriesCount / totalCategoriesCount`), ringkasan kartu kategori utama langsung di tab *Tren Pengiriman*, serta tab baru **Kategori Pengiriman** lengkap dengan kartu ringkasan kelompok, filter kelompok, toggle *Hanya yang aktif*, pengurutan `DESC`/`ASC`, grafik bar horizontal ApexCharts, dan daftar progres per kategori beserta chip sub-rincian.

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `18.42s`.
- `php vendor/bin/pint --test` pada `DashboardService.php` dan `DashboardStatisticsTest.php` lulus (`passed`).
- `php artisan test --compact` pada 5 suite terkait (`DashboardStatisticsTest`, `DashboardDataTest`, `DashboardDisplayModeTest`, `VueFrontendContractTest`, `UnifiedDashboardCacheTest`) lulus penuh: **21 passed (182 assertions)** dalam `33.66s`.

## 2026-12-09 - Optimasi Performa & Redis Dashboard Penunjang (21,5 Detik → 0,45 Detik)

### Akar Masalah

Benchmark langsung terhadap 12 laporan yang dimuat oleh Dashboard Penunjang (`/penunjang`) menunjukkan 97,7% waktu muat awal (`21.527,6 ms`) berasal dari 2 query pada `PharmacyReport::medicineBy()`:
- `farmasi/obat-per-poli`: **10.257,5 ms**
- `farmasi/obat-per-dokter`: **10.771,4 ms**
Kedua query tersebut memfilter `reg_periksa.tgl_registrasi` tanpa indeks sehingga MariaDB melakukan full-table scan jutaan baris `detail_pemberian_obat`. Selain itu, perpindahan filter periode di `SupportOverviewDashboard.vue` masih melakukan full-page reload, laporan snapshot (`sisa-stok`, `darurat-stok`, `vendor-bulanan`) di-cache terpisah per tanggal, dan `simrs:warm-all` baru menghangatkan preset `Hari Ini` saja untuk `/penunjang`.

### Perbaikan

- **`PharmacyReport::medicineBy()`**: membalik urutan join agar diawali `reg_periksa r` dengan filter rentang primary key `r.no_rawat >= YYYY/MM/DD/ AND r.no_rawat < YYYY/MM/DD/` (±1–2 hari) + `r.tgl_registrasi`. Hasil benchmark live: `obat-per-poli` turun ke **24,8 ms** (413× lebih cepat), `obat-per-dokter` turun ke **79,6 ms** (135× lebih cepat), total 12 laporan uncached turun dari **21,5 detik → 450,7 ms**, dan akses dari cache **9,0 ms**.
- **`ReportManager` (`schema-v16`)**: kunci cache `farmasi/sisa-stok` & `farmasi/darurat-stok` dinormalkan ke `snapshot` dan `farmasi/vendor-bulanan` ke `year-YYYY` sehingga tidak di-query ulang saat filter tanggal berubah.
- **`SupportOverviewService` (`v4`) & `SupportDashboardController` & `SupportOverviewDashboard.vue`**: mendukung respons JSON AJAX (`Accept: application/json`) dengan `AbortController`, `history.replaceState`, indikator status cache (`SimrsCache::activeStoreName()`), dan render grafik instan tanpa animasi blokir.
- **`WarmAllDashboards` & `config/simrs.php`**: memperluas pre-warming `/penunjang` untuk `Hari Ini`, `Mingguan (7 Hari)`, `Bulan Ini`, serta `3/6/9 Bulan` (`--long-ranges`), dan menambahkan `farmasi:obat-per-poli` & `farmasi:obat-per-dokter` ke `warm_reports`.

### Bukti Verifikasi

- Benchmark live `/penunjang` Hari Ini: **21.527,6 ms → 450,7 ms** (uncached), **9,0 ms** (cached).
- `npm run build` (`vite build`) lulus dalam `7.57s`.
- `php vendor/bin/pint --test` pada seluruh 10 file PHP terkait lulus (`passed`).
- `php artisan test --compact` pada 6 suite terkait (`SupportDashboardTest`, `SupportReportCatalogTest`, `PharmacyMedicineReportTest`, `PharmacyStockDetailTest`, `ReportCacheTest`, `UnifiedDashboardCacheTest`) lulus penuh: **23 passed (234 assertions)** dalam `31.49s`.

## 2026-12-09 - Tren Pencapaian Keseluruhan Satu Sehat & Klasifikasi Kategori Kemenkes (Kode `1000266238`)

### Konteks

Menindaklanjuti permintaan untuk melengkapi Dashboard Utama dengan **tren pencapaian keseluruhan data terkirim ke Satu Sehat** yang disesuaikan dengan standar Dashboard Aliran Data SATUSEHAT Kemenkes (`https://satusehat.kemkes.go.id/data/dashboard/7afbe4cf-32df-4738-a833-2ab378271300`) untuk **Kode Satu Sehat `1000266238` (RS Mutiara Sukma)**.

### Implementasi

- **Identitas Organisasi & Konfigurasi (`config/simrs.php`)**: menambahkan `satusehat_org_code` (`1000266238`), `satusehat_facility_name` (`RS Mutiara Sukma`), dan `satusehat_dashboard_url`.
- **Agregasi Tren Keseluruhan & Kepatuhan Kemenkes (`DashboardService::statistics`, `v9`)**:
  - Memperluas `satusehatCategoryRows()` agar mengelompokkan hasil seluruh 32 tabel non-Encounter sekaligus per `bucket` waktu (`DATE_FORMAT(r.tgl_registrasi, ?)`), dengan benchmark live **100 ms** (1 bulan) dan **247 ms** (3 bulan) berkat CTE rentang primary key `r.no_rawat`.
  - Setiap titik `series` kini memuat `satusehat_condition_sent`, `satusehat_condition_visits`, `satusehat_condition_percentage`, `satusehat_basic_sent` (`Encounter + Condition`), `satusehat_supporting_sent` (15 kategori penunjang), `satusehat_all_sent` (total keseluruhan resource FHIR), dan `satusehat_overall_score` (`(% Encounter + % Condition) / 2`).
  - Menambahkan perhitungan otomatis **Klasifikasi Kategori Kemenkes (`compliance`)** (`Kategori 1`–`5` berdasarkan ambang `Encounter > 50%`, `Condition > 50%`, dan ketersediaan Resource Penunjang) serta pembagian **Resource Dasar vs Resource Penunjang** di payload `satusehat` & `summary`.
- **Dashboard Utama UI (`SatusehatSummaryPanel.vue` & `DashboardApp.vue`)**:
  - Menampilkan badge **Kode Satu Sehat: `1000266238`**, badge aktif **Kategori Kemenkes**, tautan langsung ke Dashboard Kemenkes, 5 kartu KPI (*Total Keseluruhan Data*, *Dasar · Encounter*, *Dasar · Condition*, *Resource Penunjang*, *Capaian Kemenkes*), serta 3 mode grafik pada tab **Tren Keseluruhan** (`Keseluruhan + %`, `Dasar vs Penunjang`, dan `Persentase Dasar (%)` lengkap dengan garis target `>50%`).
  - Menambahkan blok **Pembagian Resource Kemenkes** dan matriks **Kategori 1–5 Kemenkes**, serta filter `Resource Dasar` / `Resource Penunjang` di tab **Kategori (17)**.

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `17.29s`.
- `php vendor/bin/pint --test` pada `config/simrs.php`, `DashboardService.php`, dan `DashboardStatisticsTest.php` lulus (`passed`).
- `php artisan test --compact` pada 5 suite terkait (`DashboardStatisticsTest`, `DashboardDataTest`, `DashboardDisplayModeTest`, `VueFrontendContractTest`, `UnifiedDashboardCacheTest`) lulus penuh: **21 passed (207 assertions)** dalam `30.86s`.

## 2026-12-09 - Kontrol Periode Pengiriman Satu Sehat pada Dashboard Utama

### Konteks

Menambahkan pemilih periode khusus di dalam panel Satu Sehat pada Dashboard Utama agar pengguna dapat melihat hasil capaian, tren keseluruhan, 17 kategori FHIR, serta unit pengirim Satu Sehat berdasarkan periode tertentu (`Hari Ini`, `Mingguan (7 Hari)`, `Bulan Ini`, `Minggu 1-4`, `3/6/9 Bulan`, `12 Bulan`, atau `Rentang Tanggal`) secara instan tanpa memuat ulang seluruh halaman dashboard.

### Implementasi

- **`DashboardApp.vue` & `SatusehatSummaryPanel.vue`**: menambahkan toolbar **Periode Satu Sehat** di dalam panel Satu Sehat lengkap dengan tampilan rentang tanggal aktif (`activeFrom s/d activeTo`), tombol preset (`Hari Ini`, `Mingguan (7 Hari)`, `Bulan Ini`, `Minggu 1-4`, `3/6/9 Bulan`, `12 Bulan`, `Rentang Tanggal`), pemilih bulan/tahun/tanggal, toggle `Minggu 1-4` vs `Per Hari`, serta tombol `Ikuti Dashboard` dan `Perbarui` yang memanggil endpoint `/dashboard/data` dengan `AbortController` dan tetap tersinkronisasi bila filter global Dashboard Utama diubah.
- **`WarmAllDashboards.php`**: memperluas pre-warming Dashboard Utama agar turut menghangatkan preset `7 Hari` dan `Bulan Ini` (`range`) di cache Redis SWR sehingga seluruh tombol preset periode di panel Satu Sehat memiliki cache hit instan.

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `7.92s`.
- `php vendor/bin/pint --test` pada `WarmAllDashboards.php`, `DashboardDataTest.php`, dan `UnifiedDashboardCacheTest.php` lulus (`passed`).
- `php artisan test --compact` pada 5 suite terkait (`DashboardStatisticsTest`, `DashboardDataTest`, `DashboardDisplayModeTest`, `VueFrontendContractTest`, `UnifiedDashboardCacheTest`) lulus penuh: **22 passed (216 assertions)** dalam `5.43s`.

## 2026-12-10 - Alert "Memuat Data" Otomatis Saat Pilih Periode & Load Data

### Konteks

Pengguna meminta indikator/alert visual **Memuat Data** yang muncul langsung setiap kali pengguna memilih preset periode, menekan tombol `Tampilkan`/`Terapkan`/`Perbarui`, atau memuat ulang data di seluruh dashboard agar pengguna selalu mendapat umpan balik instan selama proses loading berlangsung.

### Implementasi

- **`LoadingAlertBanner.vue`**: komponen alert Vue 3 reusable yang merender baik banner inline maupun floating toast kanan atas (`role="alert"`) dengan ikon berputar serta keterangan aksi & rentang tanggal yang sedang dimuat (`teal`, `sky`, `purple`).
- **Integrasi Menyeluruh (dengan `nextTick()` sebelum navigasi penuh & indikator penuh selama AJAX)**:
  - `DashboardApp.vue` (Periode Data Dashboard Utama + dropdown & tombol `Perbarui` Statistik Pelayanan)
  - `SatusehatSummaryPanel.vue` (Periode Satu Sehat via AJAX `/dashboard/data`)
  - `SupportOverviewDashboard.vue` (`/penunjang` AJAX)
  - `ServiceReportDashboard.vue` (Pelayanan: Rawat Jalan, Rawat Inap, IGD)
  - `SupportReportDashboard.vue` (Farmasi, Lab, Radiologi, Mutu)
  - `AdministrativeReportDashboard.vue` (Tata Usaha / Dashboard Pendapatan & Keuangan)

### Bukti Verifikasi

- `npm run build` (`vite build`) lulus dalam `7.48s` (bundle `LoadingAlertBanner-VdrQyS0Y.js`).
- `php artisan test --compact` pada 5 suite terkait (`VueFrontendContractTest`, `DashboardDisplayModeTest`, `DashboardDataTest`, `SupportDashboardTest`, `ReportDateFilterTest`) lulus penuh: **20 passed (130 assertions)** dalam `28.61s`.

## 2026-12-10 - Optimasi Lanjutan & AJAX Period Switching Dashboard Rawat Jalan

### Akar Masalah (Benchmark Langsung DB SIMRS)

Pengukuran uncached `ReportManager::get('pelayanan', 'rawat-jalan', ...)` pada koneksi `simrs` (`reg_periksa` ~1,2 juta baris dengan hanya `PRIMARY (no_rawat)` dan tanpa indeks `tgl_registrasi`, serta `referensi_mobilejkn_bpjs.no_rawat` tanpa indeks) menunjukkan:

- **1 hari (`2026-12-08`)**: **15.148,6 ms** (17 query).
- **1 bulan (`2026-11`)**: **49.683,3 ms** (`#17` TaskID saja **37.782,0 ms**).
- **3 bulan (`2026-09..11`)**: **118.553,7 ms** (`#17` TaskID saja **104.724,0 ms** karena full scan pada `referensi_mobilejkn_bpjs.no_rawat`), ditambah full-page reload pada UI Vue setiap pergantian periode.

Verifikasi terhadap 197.315 baris `reg_periksa` (2025–2026) memastikan selisih tanggal antara prefix `no_rawat` (`YYYY/MM/DD/`) dan `tgl_registrasi` maksimal 18 hari (`over_30_days = 0`, `Non-YYYY/MM/DD rows = 0`), sehingga jendela `±30 hari` pada `no_rawat` menjamin cakupan 100% baris tanpa kehilangan data.

### Perubahan yang Diterapkan

- **`app/Services/Simrs/ServiceVolumeReport.php`**:
  - Mengkonsolidasikan 7 query `reg_periksa` menjadi 1 query terpadu (`outpatientRegistration`) dan 5 query demografi menjadi 1 query (`outpatientDemographicsConsolidated`), memangkas total query Rawat Jalan dari **17 → 9 query**.
  - Menerapkan filter primary key `r.no_rawat >= YYYY/MM/DD/ AND r.no_rawat < YYYY/MM/DD/` (`±30 hari`) pada query Rawat Jalan (`registration()`, `outpatientRegistration()`, `referrerCategories()`, `topDiseases`, `topProcedures`, `topBillingActions`, `outpatientDemographicsConsolidated()`, dan `outpatientMobileJkn()`).
  - Mengoptimalkan query TaskID Bridging (`referensi_mobilejkn_bpjs_taskid`) memakai batas `t.no_rawat` (`±30 hari`) + derived table `(SELECT DISTINCT no_rawat FROM referensi_mobilejkn_bpjs WHERE tanggalperiksa >= ? AND tanggalperiksa < ?)`.
- **`app/Services/Simrs/DashboardService.php`**: menerapkan optimasi subquery TaskID & batas `no_rawat` yang sama pada `$mjknTaskRows` ketika `$includeTaskIds = true`.
- **`app/Http/Controllers/ReportController.php` & `resources/js/components/reports/ServiceReportDashboard.vue`**:
  - Menambahkan `report_payload` cache (SWR `1800s` fresh / `7200s` stale untuk rentang `>= 60 hari`), menyertakan metadata `cache` (`store`, `hit`, `stale`), dan merespons JSON saat `$summaryCardReport && $request->wantsJson()`.
  - Mengganti navigasi `window.location.assign` di `ServiceReportDashboard.vue` dengan `fetch()` AJAX (`Accept: application/json`, `AbortController`, `history.replaceState`), indikator `LoadingAlertBanner`, badge status cache (`Redis` / `Cache Lokal`), dan grafik tanpa animasi lambat (`animations: { enabled: false }`).
- **`app/Services/Simrs/ReportManager.php` & `app/Console/Commands/WarmAllDashboards.php`**: menaikkan versi skema cache ke `schema-v17` dan menambahkan pre-warming `7 Hari` & `Bulan Ini` untuk `pelayanan:rawat-jalan` pada `--long-ranges`.

### Benchmark Setelah Optimasi & Bukti Verifikasi

- **Benchmark live DB SIMRS (uncached)**:
  - `1 hari (2026-12-08)`: **15.148,6 ms → 2.110,4 ms** (~7,2× lebih cepat; 9 query).
  - `1 bulan (2026-11)`: **49.683,3 ms → 4.149,8 ms** (~12× lebih cepat; TaskID **37.782 ms → 158,5 ms**).
  - `3 bulan (2026-09..11)`: **118.553,7 ms → 4.770,8 ms** (~25× lebih cepat; TaskID **104.724 ms → 402,9 ms**).
  - `6 bulan (2026-06..11)`: **7.373,9 ms** (9 query uncached; `< 10 ms` dari cache).
- **`npm run build` (`vite build`)**: lulus dalam `26.97s` (`ServiceReportDashboard-CavYIId7.js`).
- **`php vendor/bin/pint --test`** (11 file PHP terkait): lulus (`passed`).
- **`php artisan test --compact`** (10 suite terkait Rawat Jalan, Cache, & Endpoint JSON): **23 passed (306 assertions)** dalam `1.35s`.

## 2026-12-10 - Penyesuaian Hak Akses RBAC Role Direktur, Penunjang, dan Pelayanan

### Perubahan & Keputusan Desain

- **Pemisahan Hak Akses Pelayanan vs Penunjang**: sebelumnya `laboratorium` (`/laporan/pelayanan/laboratorium`) dan `/penunjang` bergantung pada `service.view`, sehingga user dengan role `pelayanan` ikut melihat grup **Penunjang** di sidebar (dan `pelayanan` juga membawa `quality.view`), sementara role `penunjang` belum tersedia di `RbacSeeder`.
- **`database/seeders/RbacSeeder.php`**:
  - Menambahkan permission `support.view` (`Lihat penunjang`) yang disinkronkan ke `super-admin`, `direktur`, `direksi`, `penunjang`, dan `auditor`.
  - Memperbarui role `direktur` & `direksi` agar memiliki semua permission kecuali `quality-indicator.manage` dan `innovation.manage`.
  - Menambahkan role `penunjang` (`dashboard.view`, `support.view`, `pharmacy.view`, `report.export`).
  - Memperbarui role `pelayanan` menjadi `['dashboard.view', 'service.view', 'report.export']`.
- **`config/reports.php`, `app/Services/FrontendContext.php`, `app/Http/Controllers/ReportController.php`, & `app/Http/Controllers/SupportDashboardController.php`**:
  - Menetapkan `'permission' => 'support.view'` pada laporan `pelayanan.reports.laboratorium`.
  - Memperbarui filter menu sidebar & otorisasi `ReportController` untuk membaca `$reportConfig['permission'] ?? $moduleConfig['permission']`.
  - Memperbarui akses **Dashboard Penunjang** (`/penunjang`) di `FrontendContext` dan `SupportDashboardController` agar memeriksa `pharmacy.view || support.view` (bukan lagi `service.view`).

### Bukti Verifikasi

- `php artisan db:seed --class=RbacSeeder --force`: menyinkronkan 10 role & 12 permission ke database lokal.
- `php vendor/bin/pint --test` pada seluruh file yang diubah: `passed`.
- `php artisan test --compact` (seluruh suite proyek termasuk 3 test RBAC baru di `AuthorizationTest`): **186 passed (1539 assertions)** dalam `52.57s`.
