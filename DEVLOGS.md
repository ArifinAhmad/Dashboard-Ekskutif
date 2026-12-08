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
