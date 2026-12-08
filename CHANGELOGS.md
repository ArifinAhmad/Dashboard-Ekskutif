# Changelog

Semua perubahan penting pada proyek ini dicatat dalam dokumen ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan versi rilis mengikuti [Semantic Versioning](https://semver.org/lang/id/). Perubahan yang belum dirilis ditempatkan pada `Unreleased`, lalu dipindahkan ke versi bernomor beserta tanggal `YYYY-MM-DD` saat rilis.

## [Unreleased]

### Added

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
