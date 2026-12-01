# SIBUKER

Bursa kerja berbasis keahlian terverifikasi. Tugas UTS Basis Data, Kelompok F SD-A2, S1 Teknologi Sains Data, Universitas Airlangga.

Laravel 13 + Blade + Eloquent, MySQL 8.4. Skema mengikuti `SIBUKER_PT.sql`: 15 tabel dan view `v_status_keahlian` untuk centang biru.

## Menjalankan

Butuh PHP 8.3+, Composer, dan MySQL (Laragon cukup).

### Cara cepat di Windows (Laragon)

| Skrip | Isi | Alamat |
|---|---|---|
| `start-web.bat` | aplikasi SIBUKER untuk semua peran | http://127.0.0.1:8000 |
| `start-web.bat reset` | sama, tetapi database aplikasi dikosongkan dan diisi ulang data demo | |
| `start-dashboard.bat` | dashboard Analitik dari data warehouse `sibuker_dw` (login admin) | http://127.0.0.1:8001/admin/analitik |
| `start-dashboard.bat muat-ulang` | sama, tetapi `sibuker_dw` ditimpa ulang dari `database/dw/sibuker_dw.sql` | |

Keduanya menyalakan MySQL Laragon kalau belum jalan, menjalankan `composer install`, membuat
`.env`, dan menyiapkan database `sibuker_pt` lewat `scripts/siapkan.bat`. `start-dashboard.bat`
juga mengimpor `sibuker_dw` dari dump kalau database itu belum ada. Portnya beda, jadi
keduanya bisa dijalankan bersamaan.

Kalau port 3306 sedang dipakai MySQL XAMPP (misalnya untuk Pentaho), skrip berhenti dengan
pesan karena SIBUKER butuh MySQL 8.4, bukan MariaDB. Matikan MySQL XAMPP, atau jalankan
MySQL Laragon di port lain dari jendela cmd yang sama:

```bat
set MYSQL_PORT=3307
start-web.bat
```

### Cara manual

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database `sibuker_pt` (utf8mb4), sesuaikan `DB_*` di `.env`, lalu:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Buka http://127.0.0.1:8000.

## Akun demo

Kata sandi semua akun: `password`.

| Peran | Email |
|---|---|
| Pencari kerja | dimas@mail.test |
| Perusahaan | hr@nusantaradata.test |
| Verifikator | hendra@lsp-inf.test |
| Administrator | admin@sibuker.test |
| Pencari kerja + verifikator | maya@praktisi.test |

Data demo fiktif. Seeder juga membuat PDF sertifikat contoh di `storage/app/private/bukti`.

## Struktur

| Bagian | Lokasi |
|---|---|
| Migration (satu file per modul + view) | `database/migrations` |
| Skema fisik lengkap dalam satu berkas SQL | `database/SIBUKER_PT.sql` |
| Uji kelayakan basis data | `database/uji_kelayakan.php` |
| Benchmark query pada data volume besar | `database/benchmark` |
| Model Eloquent, satu per tabel | `app/Models` |
| Skor kecocokan | `app/Support/Kecocokan.php` |
| Middleware peran (`peran:pencari`, dst.) | `app/Http/Middleware/CekPeran.php` |
| Controller per peran | `app/Http/Controllers/{Pencari,Perusahaan,Verifikator,Admin}` |
| Tampilan dan CSS | `resources/views`, `public/css/sibuker.css` |

Status centang biru tidak disimpan di tabel. Aturan "verifikasi terbaru yang masih sah"
ditulis sekali saja di view `v_verifikasi_terbaru`. Baik `v_status_keahlian` maupun
`Bukti::denganStatus()` membacanya dari sana, jadi aplikasi dan database tidak mungkin
berbeda pendapat soal apakah sebuah keahlian masih terverifikasi.

Tiga aturan yang tidak bisa ditulis sebagai foreign key atau CHECK dijaga trigger. Sebuah
sertifikat cuma boleh membuktikan keahlian milik pemiliknya sendiri, cuma verifikasi yang
sudah disetujui yang boleh menautkan keahlian, dan verifikator tidak boleh memeriksa
sertifikat miliknya sendiri.

## Analitik data warehouse (UAS)

Menu **Analitik** di panel admin (`/admin/analitik`) membaca database `sibuker_dw`, yaitu data
warehouse hasil ETL Pentaho, lewat koneksi `dw` di `config/database.php`. Database aplikasi
`sibuker_pt` tidak disentuh. Koneksi `dw` memakai server yang sama dengan aplikasi; nama
databasenya diatur lewat `DW_DATABASE` (default `sibuker_dw`).

Operasi OLAP lewat klik dan query string:

| Operasi | Cara di halaman | Parameter |
|---|---|---|
| Drill-down / roll-up | klik batang tren, atau tombol Tahun / Kuartal / Bulan dan jejak di atas grafik | `tingkat`, `kuartal` |
| Slice | pilih kuartal | `kuartal=Q2` |
| Dice | pilih wilayah dan bidang, atau klik sel heatmap | `wilayah`, `bidang` |

Kalau `sibuker_dw` belum ada, halaman menampilkan pesan dan test `AnalitikTest` dilewati.
`database/dw/sibuker_dw.sql` adalah dump warehouse setelah dua batch ETL (Januari sampai Juni 2026),
dipakai `start-dashboard.bat` untuk mengisi `sibuker_dw` di laptop yang belum menjalankan Pentaho.

### Menyamakan data aplikasi dengan warehouse

Warehouse diisi dari `sibuker_pt_sim` (simulasi UAS), bukan dari seed demo, jadi angka Ringkasan
sistem dan Analitik baru cocok setelah `sibuker_pt` diisi dari sumber yang sama:

```
php database/sinkron/muat_data_operasional.php
```

Skrip ini menyalin `sibuker_pt_sim` (keadaan 30 Juni 2026) ke `sibuker_pt`, memasang akun demo,
lalu menambah aktivitas Juli sampai November 2026 yang belum di-ETL. Hasilnya Q1 dan Q2 sama persis
dengan warehouse, sedangkan Q3 dan Q4 hanya ada di aplikasi sampai job ETL periode itu dijalankan.
Tabel "Sinkron dengan data warehouse" di Ringkasan sistem menampilkan perbandingan per kuartal.
Butuh `sibuker_pt_sim` (`php UAS/03_simulasi/simulasi.php 2`). Semua sesi login dihapus.

## Test

Test memakai database MySQL terpisah, `sibuker_pt_test`, karena skema punya view, CHECK
constraint, dan trigger yang tidak didukung SQLite.

```bash
php artisan test
```

## Uji kelayakan basis data

Memeriksa struktur skema, integritas referensial, penegakan seluruh constraint dan
trigger, konsistensi data, pemakaian indeks, dan bentuk normal. Pengujian yang menulis
dibungkus transaksi dan dibatalkan kembali, jadi aman dijalankan pada database berisi.

```bash
php database/uji_kelayakan.php
```

## Benchmark

Mengukur pengaruh indeks dan bentuk view pada volume data besar (25.000 lowongan,
75.000 lamaran, 45.000 verifikasi). Buat database `sibuker_pt_bench` lebih dulu, jalankan
migration ke sana, lalu:

```bash
php database/benchmark/isi_data_uji.php
```

```bash
php database/benchmark/ukur_query.php baru
```
