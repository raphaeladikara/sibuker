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
pesan, karena database `sibuker_pt` dan `sibuker_dw` yang dibaca aplikasi ada di MySQL Laragon,
bukan di MariaDB XAMPP. Matikan MySQL XAMPP, atau jalankan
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
| Pengisi data operasional Juli sampai November | `database/sinkron/muat_data_operasional.php` |
| Dump data warehouse untuk dashboard | `database/dw/sibuker_dw.sql` |
| Job dan transformasi ETL Pentaho | `database/dw/pentaho/` |
| Penjelasan ETL (PDF) | `docs/penjelasan-etl-pentaho.pdf` |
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
`database/dw/sibuker_dw.sql` adalah dump warehouse setelah ETL Januari sampai 30 November 2026,
dipakai `start-dashboard.bat` untuk mengisi `sibuker_dw` di laptop yang belum menjalankan Pentaho.

### Alur data warehouse

```
aplikasi -> sibuker_pt -> job ETL Pentaho -> sibuker_dw -> halaman Analitik
```

Job Pentaho ada di `database/dw/pentaho/`: `job_etl_sibuker.kjb` dan 11 transformasi `trf_*.ktr`
(8 dimensi, 3 fakta). Job hanya mengatur urutan; setiap kotaknya menjalankan satu file `.ktr`, dan
transformasi itulah yang membaca `sibuker_pt` lalu menulis satu tabel di `sibuker_dw`. Job dijalankan
per periode dengan parameter `TGL_AWAL` dan `TGL_AKHIR`; dimensi diisi lebih dulu, lalu tiga tabel
fakta. Penjelasan lengkap per step, dengan tangkapan layar Spoon dan contoh data sebelum dan sesudah
ETL, ada di [`docs/penjelasan-etl-pentaho.pdf`](docs/penjelasan-etl-pentaho.pdf).

Warehouse tidak diperbarui otomatis. Ada tiga cara menjalankan job yang sama:

| Cara | Keterangan |
|---|---|
| Tombol **Jalankan ETL** di Ringkasan sistem (admin) | memanggil Kitchen untuk periode sesudah batch terakhir sampai hari ini, lalu menampilkan jumlah baris fakta baru (sekitar 10 detik) |
| Spoon | buka `job_etl_sibuker.kjb`, Run, isi `TGL_AWAL`/`TGL_AKHIR` |
| Kitchen | `Kitchen.bat /file:database\dw\pentaho\job_etl_sibuker.kjb "/param:TGL_AWAL=2026-12-01" "/param:TGL_AKHIR=2026-12-16"` |

Tombol butuh Pentaho Data Integration 5.0.1 dan JDK 8; lokasinya diatur `PENTAHO_KITCHEN` dan
`PENTAHO_JAVA_HOME` di `.env` (default `C:\pentaho\data-integration\Kitchen.bat` dan `C:\dev\jdk-8`).
Kalau salah satunya tidak ada, tombol nonaktif dan alasannya ditampilkan. Tanggal akhir batch dari
tombol disimpan di `storage/app/private/etl_terakhir.txt` dan log Kitchen di `storage/app/private/etl/`;
`start-dashboard.bat muat-ulang` menghapus catatan itu karena isi warehouse kembali ke dump. Tabel
"Sinkron dengan data warehouse" di Ringkasan sistem menunjukkan kuartal mana yang belum di-ETL.

Lowongan berkode `RIW-` dibuat `RiwayatLamaranDemoSeeder` hanya untuk halaman Performa pelamar.
Table input ETL mengecualikannya (`kode NOT LIKE 'RIW-%'`), jadi data demo ini tidak ikut ke warehouse.

### Keputusan akhir dijaga aplikasi

Supaya data sumber cocok dengan desain warehouse, tiga hal ditolak aplikasi:

- status lamaran yang sudah Diterima atau Ditolak tidak bisa diubah lagi (`fakta_lamaran` adalah accumulating snapshot);
- sertifikat yang sudah disetujui atau ditolak tidak bisa diputus ulang, kecuali berkasnya diganti (grain `fakta_verifikasi` adalah satu keputusan final);
- bobot syarat keahlian dibatasi 0,5 sampai 10.

## Test

Test memakai database MySQL terpisah, `sibuker_pt_test`, karena skema punya view, CHECK
constraint, dan trigger yang tidak didukung SQLite.

```bash
php artisan test
```
