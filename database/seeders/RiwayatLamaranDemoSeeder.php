<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat lamaran September-Desember 2026 milik akun demo Dimas supaya halaman Performa
 * berisi saat demo. Lowongannya sudah ditutup, jadi daftar publik tidak berubah. Semuanya
 * milik perusahaan akun hr@nusantaradata.test: perusahaan lain jadi tidak ikut mendapat
 * akses ke sertifikat Dimas.
 *
 * Dipanggil dari DatabaseSeeder, dan juga oleh scripts\siapkan.bat untuk database yang sudah
 * terisi (misalnya hasil muat_data_operasional.php). Di sana id Dimas, perusahaan, dan
 * keahlian berbeda dengan seed demo, jadi semuanya dicari lewat email dan nama.
 * Aman dijalankan berulang: kalau lowongan RIW-2026-001 sudah ada, tidak ada yang ditambah.
 */
class RiwayatLamaranDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('lowongan')->where('kode', 'RIW-2026-001')->exists()) {
            return;
        }

        $pencariId = DB::table('pencari_kerja as pk')->join('pengguna as u', 'u.id', '=', 'pk.pengguna_id')
            ->where('u.email', 'dimas@mail.test')->value('pk.id');
        $perusahaanId = DB::table('perusahaan as p')->join('pengguna as u', 'u.id', '=', 'p.pengguna_id')
            ->where('u.email', 'hr@nusantaradata.test')->value('p.id');
        if (! $pencariId || ! $perusahaanId) {
            return;
        }
        $keahlian = DB::table('keahlian')->pluck('id', 'nama');

        // [posisi, [keahlian yang diminta], status, skor, dilamar, diperbarui, [hasil tahap]]
        $riwayat = [
            ['Staf Pelaporan Data', ['SQL', 'Visualisasi Data'], 'ditolak', 66.67, '2026-09-17 10:05', '2026-09-24 14:00', ['tidak_lulus']],
            ['Junior Web Developer', ['Laravel', 'SQL'], 'ditolak', 40.00, '2026-09-25 19:40', '2026-09-29 09:00', []],
            ['Data Analyst Ritel', ['SQL', 'Python', 'Visualisasi Data'], 'diterima', 83.33, '2026-10-02 08:15', '2026-10-20 16:00', ['lulus', 'lulus', 'lulus']],
            ['UI Developer', ['Desain UI/UX', 'Laravel'], 'ditolak', 0.00, '2026-10-09 21:10', '2026-10-13 11:00', []],
            ['Analis Operasional', ['SQL', 'Visualisasi Data', 'K3 Industri'], 'ditolak', 55.00, '2026-10-16 13:30', '2026-10-30 10:00', ['lulus', 'tidak_lulus']],
            ['Business Intelligence Intern', ['SQL', 'Visualisasi Data'], 'diterima', 75.00, '2026-10-27 07:55', '2026-11-10 15:30', ['lulus', 'lulus']],
            ['Database Support', ['SQL', 'Laravel'], 'diproses', 50.00, '2026-11-04 17:20', '2026-11-12 09:30', ['lulus', 'berlangsung']],
            ['Dashboard Specialist', ['Visualisasi Data', 'SQL', 'Desain UI/UX'], 'ditinjau', 62.50, '2026-11-11 09:00', '2026-11-16 08:45', []],
            ['Backend Developer Junior', ['Laravel', 'SQL', 'Python'], 'ditarik', 45.00, '2026-11-18 11:25', '2026-11-20 10:00', []],
            ['Data Engineer Trainee', ['SQL', 'Python'], 'ditinjau', 100.00, '2026-11-26 14:10', '2026-12-01 09:15', ['menunggu']],
            ['Product Analyst', ['SQL', 'Visualisasi Data', 'Desain UI/UX'], 'dikirim', 57.14, '2026-12-02 20:05', '2026-12-02 20:05', []],
            ['Web Analyst', ['Python', 'Visualisasi Data', 'Laravel'], 'dikirim', 37.50, '2026-12-07 10:45', '2026-12-07 10:45', []],
        ];
        $namaTahap = ['Seleksi berkas', 'Tes studi kasus SQL', 'Wawancara user'];

        DB::transaction(function () use ($riwayat, $namaTahap, $pencariId, $perusahaanId, $keahlian) {
            foreach ($riwayat as $i => [$posisi, $syarat, $status, $skor, $dilamar, $diperbarui, $hasil]) {
                $waktu = Carbon::parse($dilamar);
                $lowonganId = DB::table('lowongan')->insertGetId([
                    'perusahaan_id' => $perusahaanId,
                    'kode' => sprintf('RIW-2026-%03d', $i + 1),
                    'posisi' => $posisi,
                    'deskripsi' => 'Lowongan contoh untuk riwayat lamaran demo.',
                    'lokasi' => 'Surabaya',
                    'tipe_pekerjaan' => 'penuh_waktu',
                    'status' => 'ditutup',
                    'dipublikasikan_pada' => $waktu->copy()->subDays(5),
                    'ditutup_pada' => $waktu->copy()->addDays(3),
                    'dibuat_pada' => $waktu->copy()->subDays(6),
                ]);

                // Keahlian yang tidak ada di database ini (misalnya K3 Industri di data operasional) dilewati.
                $ids = array_values(array_filter(array_map(fn ($nama) => $keahlian[$nama] ?? null, $syarat)));
                DB::table('syarat_keahlian')->insert(array_map(fn ($id) => [
                    'lowongan_id' => $lowonganId, 'keahlian_id' => $id, 'level_minimum' => 'menengah',
                    'sifat' => 'wajib', 'bobot' => 1.00, 'wajib_terverifikasi' => false,
                ], $ids));

                $lamaranId = DB::table('lamaran')->insertGetId([
                    'lowongan_id' => $lowonganId, 'pencari_kerja_id' => $pencariId, 'status' => $status,
                    'skor_kecocokan' => $skor, 'dilamar_pada' => $dilamar, 'diperbarui_pada' => $diperbarui,
                ]);

                foreach ($hasil as $urutan => $statusTahap) {
                    DB::table('tahap_seleksi')->insert([
                        'lamaran_id' => $lamaranId, 'nama_tahap' => $namaTahap[$urutan],
                        'urutan' => $urutan + 1, 'status' => $statusTahap,
                    ]);
                }
            }
        });
    }
}
