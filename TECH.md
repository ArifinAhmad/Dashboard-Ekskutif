# Arsitektur Teknis

- `SimrsCache` memusatkan Redis-first cache, distributed lock anti-stampede, kompresi payload besar, cooldown saat Redis gagal, dan fallback file sementara.
- Redis DB dipisahkan: default/lock DB 0, cache DB 1, session DB 2, queue DB 3.
- `SupportDashboardController` merangkum menu prioritas Penunjang melalui `ReportManager`; cache Redis yang sama mencegah query ulang saat laporan detail sudah hangat.
- Stok farmasi memakai grain barang-lokasi untuk baris non-batch/faktur kosong, hanya bangsal aktif selain sentinel `-`; defecta memakai minimum global `databarang.stokminimal` terhadap total stok seluruh bangsal aktif.
- Estimasi pendapatan pasien umum memakai allow-list `SIMRS_GENERAL_PAYER_CODES`, tanggal layanan tiap fact, UNION ALL tindakan/lab/radiologi, dan tidak memakai tabel snapshot `billing`.
- Dashboard Penunjang memuat seluruh laporan Farmasi aktif serta Laboratorium/Radiologi sesuai permission. Setiap kartu mengambil data lewat `ReportManager`, sehingga cache Redis dan failure isolation tetap berlaku.
- Stok farmasi dilaporkan pada grain barang-lokasi; defecta memakai total stok lokasi aktif terhadap minimum global; kedaluwarsa menghubungkan batch ke lokasi dengan `kode_brng + no_batch + no_faktur`.
- Nama lokasi/depo stok dinormalisasi dengan `LOWER(TRIM(nm_bangsal))` agar kode bangsal berbeda dengan nama sama tidak menghasilkan baris visual duplikat.
- Demografi Rawat Jalan memakai grain `DISTINCT no_rawat`, status lanjut Ralan, non-batal, dan umur pada tanggal registrasi. Demografi Rawat Inap memakai admission pertama per `no_rawat` dan daftar kode bangsal IGD terkonfigurasi (`SIMRS_IGD_WARD_CODES`).
- Dashboard dan laporan populer dihangatkan scheduler dengan `withoutOverlapping` dan `onOneServer`.

- `SimrsCache` memusatkan Redis-first cache, lock anti-stampede, kompresi payload besar, cooldown ketika Redis gagal, dan fallback file sementara.
- Redis DB dipisahkan: default/lock DB 0, cache DB 1, session DB 2, queue DB 3.
- Dashboard dan laporan populer dihangatkan scheduler dengan `withoutOverlapping` dan `onOneServer`.

## Status Dokumen

Dokumen ini menerjemahkan PRD menjadi arah arsitektur dan keputusan awal. Bagian berlabel target belum menyatakan implementasi tersedia. Kondisi source tree aktual dicatat di `MEMORY.md` dan harus diverifikasi saat perubahan dibuat.

## Konteks Sistem

E-Eksekutif adalah aplikasi analitik dan pelaporan. Pengguna berinteraksi dengan Laravel untuk melihat KPI, tabel, chart, drill-down, serta ekspor. Laravel membaca data operasional dari Khanza SIMRS dan menyimpan state internal pada database aplikasi yang terpisah.

```mermaid
flowchart LR
    U[Pengguna] --> W[Laravel Web]
    W --> A[Autentikasi dan RBAC]
    W --> R[Report Query dan Domain Service]
    R --> C[(Cache)]
    R --> S[(Khanza SIMRS read-only)]
    W --> D[(Database aplikasi read-write)]
    W --> Q[Queue ekspor]
    Q --> S
    Q --> F[Storage privat sementara]
    W --> O[Log, metric, audit, alert]
```

## Stack

### Terverifikasi Saat Bootstrap

- PHP 8.2 atau kompatibel sesuai constraint `^8.2`.
- Laravel 12.
- PHPUnit 11, Laravel Pint, Vite 6, dan Tailwind CSS 4.
- Koneksi `simrs` telah ditambahkan dan akses query aplikasi dibungkus service read-only.

### Target yang Memerlukan Keputusan/Implementasi

- Blade dengan UI server-driven; Livewire dan Alpine dapat dipilih setelah evaluasi kebutuhan interaksi.
- ApexCharts untuk grafik interaktif dashboard pelayanan, dimuat sebagai dynamic chunk Vite.
- Vue 3 Composition API (`<script setup>`) untuk modul UPP reaktif; komponen dimount dinamis dari `resources/js/app.js` dan memakai Axios untuk lookup serta CRUD JSON tanpa reload.
- Shell autentikasi memakai Vue Teleport ke target sidebar/topbar Blade agar halaman laporan dan administrasi tetap server-rendered. Navigasi diserialisasi Laravel setelah filter permission melalui `FrontendContext`; dashboard merupakan Vue island terpisah dengan Tailwind 4, Heroicons, dan vue3-apexcharts.
- Komponen Vue dimuat dinamis hanya ketika mount point tersedia. Shell, dashboard, dan UPP adalah aplikasi Vue independen sehingga kegagalan atau lifecycle satu island tidak mengganti DOM Blade milik island lain.
- Tiga laporan pelayanan utama memakai `ServiceReportDashboard.vue`. `ReportController` memetakan hasil query/cache mentah ke DTO view-only; query, cache, Excel, dan PDF tetap memakai kontrak laporan asli. Renderer SVG native pelayanan lama dihapus, sedangkan renderer generic tetap dipakai laporan chart nonpelayanan.
- Laporan Penunjang aktif memakai `SupportReportDashboard.vue`: Laravel mengirim summary, section, column/format metadata, category key, chart keys, serta rows. Vue membatasi grafik ke kategori teratas namun tabel tetap menampilkan seluruh data.
- Laboratorium dan Radiologi Pelayanan berbagi `SupportReportDashboard.vue`; keduanya memakai hasil `ReportManager` yang sudah direkonsiliasi dan tidak melakukan request/query kedua saat mount. Dynamic import hanya terjadi pada halaman yang memiliki mount point penunjang.
- Seluruh laporan modul `mutu` berbagi `SupportReportDashboard.vue`; Laravel tetap menyediakan summary/section/format/rows dan Vue hanya menangani KPI, tab, grafik, ranking, filter, serta ekspor. Query `QualityReport` dan cache `ReportManager` tidak diduplikasi.
- `QualityManagementApp.vue` dipakai bersama oleh Indikator Mutu Nasional, IKM, SPKP, dan SPAK. `QualityManagementPresenter` menormalisasi model/route menjadi payload Vue, sedangkan submit tetap memakai endpoint Laravel ber-CSRF dan Form Request yang sama. UPP tetap memakai `FormUpp.vue` karena struktur datanya multidimensi dan memiliki endpoint JSON khusus.
- `LoginApp.vue` dimuat dinamis hanya pada route login. Blade hanya mengirim CSRF, URL login, branding, old email/remember, dan error; password tidak pernah diserialisasi ke payload Vue.
- `PharmacyReport::medicineBy()` mengagregasi per unit-barang-status dengan alias tetap, lalu membangun section Semua/Ralan/Ranap secara immutable. Cache schema laporan dinaikkan agar payload query lama tidak digunakan.
- Vite memisahkan chunk `vue`, `icons`, dan `charts`; ApexCharts tetap dimuat hanya pada Vue island yang membutuhkan grafik.
- Empat halaman Administrasi memakai Vue island terpisah (`AdminAccessApp`, `AdminBrandingApp`, `AdminDashboardSettingsApp`, `AdminActivityLogsApp`). Laravel tetap menyiapkan payload terotorisasi dan menerima mutasi melalui endpoint Form Request/CSRF yang sama; Vue hanya menangani presentasi serta interaksi.
- Redis untuk cache, rate limit, session, dan queue bila infrastruktur mendukung.
- Horizon bila queue Redis dipakai.
- Library XLSX berbasis PhpSpreadsheet dan renderer PDF terpelihara.
- RBAC, audit, static analysis, dan monitoring melalui komponen yang dipilih serta dikunci versinya.

## Batas Komponen

- `routes` dan middleware menetapkan perimeter HTTP, autentikasi, izin, throttle, dan binding.
- Form Request memvalidasi tanggal, tahun, enum, pagination, sorting allowlist, dan scope filter.
- Controller/komponen UI hanya mengorkestrasi authorization, query, cache, dan response.
- Query Object mengenkapsulasi SQL setiap keluarga laporan serta selalu memilih koneksi `simrs` secara eksplisit.
- Domain Service mengenkapsulasi formula dan rule bisnis yang tidak tepat disimpan di SQL/view.
- DTO/View Model membatasi kolom dan tipe data yang keluar dari lapisan laporan.
- Policy/Gate mengotorisasi kemampuan dan scope data pada server.
- Export Job memakai filter ternormalisasi dan definisi laporan yang sama dengan UI.
- Blade hanya merender; SQL dan keputusan bisnis tidak diletakkan di view.

## Data dan Koneksi

### Database Aplikasi

Read-write untuk akun, role/permission, audit, setting, session/cache bila berbasis database, queue/failed job, metadata ekspor, dan state internal lain. Semua migration Laravel diarahkan ke koneksi ini.

Target bulanan pelayanan disimpan pada tabel lokal `dashboard_monthly_targets`. Ralan adalah seluruh registrasi non-IGD yang tidak batal, termasuk kunjungan yang kemudian dilanjutkan ke Ranap; IGD adalah registrasi pada kode poli IGD terkonfigurasi. Ranap dihitung dari admisi kamar pertama per `no_rawat`, mensyaratkan setidaknya satu segmen non-`Pindah Kamar`, agar perpindahan kamar tidak menggandakan atau menggeser tanggal admisi.

Indikator Mutu Nasional merupakan data input lokal pada `national_quality_indicators`, unik per kode dan bulan. Capaian dihitung `numerator / denominator × 100` dengan target arah minimum atau maksimum. Hanya permission `quality-indicator.manage` yang dapat mengubah data; pengguna `dashboard.view` dapat melihat hasilnya.

Survei Kepuasan Masyarakat disimpan pada `community_satisfaction_surveys`, unik per tahun dan triwulan. Nilai skala 4 tidak disimpan dari input pengguna; model menghitung `achievement_100 / 25` sebagai atribut turunan.

Survei Persepsi Kualitas Pelayanan disimpan terpisah pada `service_quality_perception_surveys`, unik per tahun dan triwulan. Nilai skala 4 juga dihitung server-side dari `achievement_100 / 25`.

Survei Persepsi Anti Korupsi disimpan terpisah pada `anti_corruption_perception_surveys`, unik per tahun dan triwulan, dengan skala 4 sebagai atribut turunan `achievement_100 / 25`.

Laporan Unit Pengelolaan Pengaduan disimpan pada `complaint_management_reports`, unik per tahun dan triwulan. Total jenis aduan, tujuan, media, dan tindak lanjut merupakan atribut turunan dari 19 kolom rincian dan tidak dipercaya dari request pengguna.

Cache aplikasi dan hasil query SIMRS menggunakan store Redis dengan Predis. Redis DB 0 dipakai koneksi default/distributed lock dan DB 1 untuk nilai cache. Test wajib memakai store `array`. Tidak ada silent runtime failover di production karena fallback per-node dapat menghilangkan distributed lock dan memicu query stampede ke SIMRS.

### Database SIMRS

Read-only dan hanya menggunakan user database dengan privilege `SELECT` minimum. Larangan berlaku pada aplikasi, CLI, queue, test, migration, dan tool operasional. Nama schema historis dapat berupa `sik`, tetapi harus berasal dari konfigurasi environment dan tidak diasumsikan sama pada semua instalasi.

Defense in depth target:

- Akun database secara nyata tidak memiliki hak tulis/DDL.
- Koneksi bernama eksplisit dan tidak menjadi default untuk migration.
- Query object read-only, timeout terpisah, serta opsi TLS sesuai environment.
- Integration test menguji privilege dan memastikan operasi tulis gagal.
- Monitoring mendeteksi query lambat, kegagalan koneksi, dan pola tidak wajar.

## Strategi Laporan

- `ServiceVolumeReport`: laboratorium/radiologi dengan scope seluruh pasien/rawat jalan/rawat inap.
- Rawat Jalan memperkaya hasil dengan Top 10 diagnosis utama `diagnosa_pasien.prioritas = 1` dan Top 10 prosedur ICD-9 dari `prosedur_pasien`; keduanya menghitung `no_rawat` unik, status Ralan, dan periode registrasi yang sama dengan laporan.
- Pelayanan Per Perujuk memakai CASE berprioritas `Rumah Sakit → Klinik → Puskesmas → Lainnya`. Regex Rumah Sakit mengenali `rumah sakit`, `rumkit`, dan singkatan RS; Klinik mengenali `klinik`, `praktik/praktek`, `dokter/dr`; Puskesmas mengenali istilah fasilitas primer serta alias wilayah NTB seperti Mataram, Lobar/Loteng/Lotim/KLU, Sumbawa/KSB, Dompu, dan Bima. Jumlah menggunakan `COUNT(DISTINCT no_rawat)`.
- Top 10 Tindakan Billing Rawat Jalan menggabungkan frekuensi baris `rawat_jl_dr`, `rawat_jl_pr`, dan `rawat_jl_drpr` berdasarkan `kd_jenis_prw`, lalu mengelompokkan kembali hasil UNION ALL agar tindakan dokter, petugas, dan kolaborasi tampil dalam satu ranking tanpa menyamakan frekuensi baris billing dengan kunjungan unik.
- `ServiceReportDashboard.vue` mengecualikan tiga section Top 10 dari pagination kartu umum, menampilkannya dalam satu panel daftar bertab, dan menunda render ApexCharts detail hingga modal Lihat Detail dibuka.
- `ServiceReportDashboard.vue` memakai `selectedSection` dan satu panel aktif untuk Rawat Jalan, Rawat Inap, serta IGD; tab period group hanya memfilter daftar tab, bukan merender semua chart sekaligus.
- Payload `serviceReportPayload` menandai seluruh section pelayanan sebagai `area`; komponen memakai smooth stroke, gradient fill, marker, shared tooltip, kategori X, dan skala Y mulai nol. Tab section menggunakan `flex-wrap` agar seluruh pilihan terlihat tanpa horizontal scrolling.
- `SupportReportDashboard.vue` menampilkan satu section aktif dengan layout grafik-daftar dua kolom. Radiologi menggunakan komponen ini sehingga seluruh kelompok pemeriksaan/dokter/cara bayar tetap tersedia melalui tab tanpa tabel panjang terpisah.
- `InventoryTransactionReport`: transaksi farmasi/nonmedis/dapur.
- `VendorMonthlyReport`: penerimaan vendor lintas domain inventori.
- `SupplierDebtReport`: hutang farmasi/nonmedis/dapur/inventaris.
- `TurnaroundTimeReport`: titik waktu mutu layanan.
- `RevenueReport`: akun bayar, closing, akun piutang, dan COA.

Setiap adapter memiliki mapping sumber dan test sendiri. Abstraksi hanya diterapkan setelah kesamaan stabil diketahui, bukan untuk memaksakan satu rule bagi domain berbeda.

## Query, Cache, dan Kinerja

- Bind seluruh nilai input; allowlist nama kolom sorting dan dimensi grouping.
- Gunakan rentang tanggal sargable dan hindari fungsi pada kolom terindeks di klausa `WHERE`.
- Hindari N+1 melalui conditional aggregation, subquery/CTE kompatibel, join teragregasi, atau batch query.
- Gunakan `EXPLAIN` dan dataset representatif sebelum menerima query prioritas.
- Pagination selalu server-side; rentang besar dialihkan ke queue atau ditolak dengan instruksi yang jelas.
- Cache key memuat nama laporan, filter kanonik, versi formula KPI, dan scope izin pengguna.
- Dashboard dapat memakai TTL singkat; laporan historis memakai TTL lebih lama berdasarkan freshness contract.
- Tampilkan timestamp data/cache agar pengguna memahami freshness.
- Retry hanya untuk operasi baca/job idempotent dan menggunakan backoff terbatas.

Target PRD: dashboard P95 <= 3 detik setelah cache hangat, laporan sinkron <= 5 detik untuk periode sampai 31 hari, dan ekspor besar <= 5 menit.

## Konsistensi dan Rekonsiliasi

Setiap KPI memiliki ID/versi, formula, owner, tabel/kolom sumber, join, pengecualian, timezone, aturan null/tanggal nol, pembulatan, freshness, dan data classification. Perubahan formula memerlukan persetujuan owner bisnis.

Harness rekonsiliasi merekam laporan, periode/filter, baseline legacy, hasil baru, selisih, versi formula, klasifikasi perbedaan, reviewer, dan keputusan. Dataset tidak boleh memaparkan data pasien di repository.

## Keamanan Teknis

- Autentikasi modern dengan hashing adaptif; jangan migrasikan password reversible legacy.
- Session dirotasi setelah login; cookie aman; logout POST ber-CSRF; login di-rate-limit.
- Permission granular diterapkan pada route, query scope, drill-down, dan ekspor.
- Blade escaping tetap aktif; raw HTML dan CSP exception memerlukan review.
- Ekspor disimpan privat, diotorisasi saat pembuatan dan pengunduhan, diaudit, dinetralisasi dari formula injection, serta kedaluwarsa.
- Log aplikasi dipisahkan dari audit event. Keduanya meminimalkan data pasien dan tidak menyimpan secret.
- Error production menggunakan correlation ID dan pesan aman tanpa SQL/stack trace.

Rincian tata kelola berada di `SECURITY.md`.

## Strategi Pengujian

- Unit test untuk formula, normalisasi, klasifikasi, pembulatan, dan adapter.
- Feature test untuk auth, authorization, filter, pagination, audit, ekspor, serta response gagal/empty.
- Integration test menggunakan fixture schema Khanza disposable dan koneksi aplikasi disposable.
- Contract test untuk variasi schema yang didukung.
- Rekonsiliasi terhadap legacy dan UAT owner domain.
- Load test, accessibility test, dependency scan, SAST, dan DAST sesuai risiko.

Production SIMRS tidak boleh dipakai sebagai target test otomatis.

## Observability dan Operasi

- Structured log dengan timestamp, environment, service, severity, event, correlation ID, dan identifier ter-pseudonim bila diperlukan.
- Metrics minimum: latency, request/error rate, query latency, pool saturation, cache hit, queue depth/age, failed job, export duration, dan storage capacity.
- Audit minimum: login/logout, login gagal, perubahan akun/role/permission, akses/ekspor sensitif, perubahan setting, dan tindakan administrator.
- Alert harus mempunyai owner, severity, runbook, threshold, dan prosedur eskalasi.

## Catatan Keputusan Arsitektur

### ADR-001 - Dua Database dengan Batas Kepercayaan Terpisah

- Status: diterima sebagai baseline PRD.
- Keputusan: state aplikasi berada pada database aplikasi; SIMRS hanya dibaca melalui koneksi khusus.
- Alasan: mengurangi risiko integritas operasional dan memungkinkan evolusi aplikasi tanpa mengubah schema Khanza.
- Konsekuensi: deployment, test, health check, backup, dan observability harus memahami dua koneksi.

### ADR-002 - SIMRS Read-only Secara Teknis dan Prosedural

- Status: diterima.
- Keputusan: gunakan privilege database `SELECT` saja ditambah guardrail aplikasi dan CI.
- Alasan: larangan pada kode saja tidak cukup sebagai kontrol keamanan.
- Konsekuensi: kebutuhan indeks/view harus melalui DBA dan change management di luar migration aplikasi.

### ADR-003 - Query Object dan Domain Service

- Status: diterima.
- Keputusan: pisahkan akses data laporan dari HTTP/view dan pisahkan formula lintas tabel ke service.
- Alasan: meningkatkan testability, reuse, rekonsiliasi, dan review SQL.
- Konsekuensi: setiap laporan memerlukan kontrak input/output dan test yang eksplisit.

### ADR-004 - UI Server-driven sebagai Default

- Status: diusulkan, konsisten dengan PRD.
- Keputusan: prioritaskan Blade dan interaksi server-driven daripada SPA penuh.
- Alasan: dominasi tabel/filter/report tidak memerlukan kompleksitas state client besar.
- Konsekuensi: pilihan Livewire/Alpine tetap harus dibuktikan melalui vertical slice sebelum menjadi standar final.

### ADR-005 - Ekspor Besar Asinkron

- Status: diterima sebagai kebutuhan produk.
- Keputusan: ekspor besar berjalan sebagai job dan menghasilkan artifact privat berumur terbatas.
- Alasan: melindungi latency request dan database dari pekerjaan panjang.
- Konsekuensi: dibutuhkan queue, idempotency, monitoring, notification, authorization unduh, expiry, dan housekeeping.

### ADR-006 - Versi Definisi KPI dalam Cache dan Rekonsiliasi

- Status: diterima.
- Keputusan: formula KPI memiliki versi yang menjadi bagian cache key dan bukti rekonsiliasi.
- Alasan: mencegah hasil lama dipakai setelah perubahan formula dan menjaga auditabilitas angka.
- Konsekuensi: perubahan bisnis wajib memperbarui versi dan dokumentasi KPI.
