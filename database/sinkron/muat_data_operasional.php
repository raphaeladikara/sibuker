<?php

/**
 * Menyamakan database aplikasi (sibuker_pt) dengan sumber yang dipakai ETL data warehouse.
 *
 * Kenapa perlu: sibuker_dw diisi Pentaho dari sibuker_pt_sim (UAS/03_simulasi/simulasi.php),
 * sedangkan aplikasi membaca sibuker_pt yang hanya berisi seed demo (3 lamaran). Akibatnya
 * Ringkasan sistem dan Ringkasan analitik menghitung dari dua dunia yang berbeda.
 *
 * Yang dilakukan skrip ini:
 *  1. Menyalin seluruh isi sibuker_pt_sim ke sibuker_pt dengan id yang sama. Isi itu adalah
 *     keadaan 30 Juni 2026, persis sama dengan yang sudah dimuat ke warehouse (ETL Q1 dan Q2).
 *  2. Memasang akun demo (admin, dimas, hendra, maya, hr@nusantaradata) pada orang dan
 *     perusahaan yang ada di data itu. Kata sandi semua akun: password.
 *  3. Menambah aktivitas 1 Juli sampai 30 November 2026. Data ini BELUM ada di warehouse
 *     karena ETL dijalankan per periode dan job untuk Q3/Q4 belum dijalankan.
 *
 * Jalankan dari folder sibuker:  php database/sinkron/muat_data_operasional.php
 * Seed acak tetap, jadi hasilnya selalu sama.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const SUMBER = 'sibuker_pt_sim';
const BATAS_DW = '2026-06-30 23:59:59';  // akhir periode terakhir yang sudah di-ETL
const SEKARANG = '2026-12-01 08:00:00';  // "hari ini" untuk data operasional

$db = DB::connection();
$tujuan = $db->getDatabaseName();

$ada = $db->selectOne('SELECT COUNT(*) AS n FROM information_schema.schemata WHERE schema_name = ?', [SUMBER])->n;
if (! $ada) {
    fwrite(STDERR, SUMBER . " belum ada. Jalankan dulu: php UAS/03_simulasi/simulasi.php 2\n");
    exit(1);
}

// 1. salin keadaan 30 Juni dari sumber ETL ---------------------------------------------------
$tabel = ['pengguna', 'pencari_kerja', 'verifikator', 'perusahaan', 'keahlian', 'jenis_bukti',
    'kewenangan_verifikator', 'klaim_keahlian', 'bukti', 'verifikasi', 'bukti_keahlian',
    'lowongan', 'syarat_keahlian', 'lamaran', 'tahap_seleksi'];

echo "salin " . SUMBER . " -> $tujuan...\n";
$db->statement('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tabel as $t) {
    $db->table($t)->truncate();
}
foreach ($tabel as $t) {
    $kolom = collect($db->select(
        'SELECT column_name AS c FROM information_schema.columns WHERE table_schema = ? AND table_name = ? ORDER BY ordinal_position',
        [$tujuan, $t]
    ))->pluck('c')->map(fn ($c) => "`$c`")->implode(', ');
    $db->statement("INSERT INTO `$t` ($kolom) SELECT $kolom FROM `" . SUMBER . "`.`$t`");
}
$db->statement('SET FOREIGN_KEY_CHECKS = 1');

// 2. akun demo -------------------------------------------------------------------------------
echo "akun demo...\n";
$db->table('pengguna')->update(['password' => Hash::make('password'), 'diperbarui_pada' => DB::raw('diperbarui_pada')]);
$sandi = $db->table('pengguna')->value('password');

$db->table('pengguna')->insert([
    'nama' => 'Admin SIBUKER', 'email' => 'admin@sibuker.test', 'password' => $sandi,
    'nomor_telepon' => '081200000001', 'is_admin' => true, 'status_akun' => 'aktif',
    'dibuat_pada' => '2025-09-01 07:00:00', 'diperbarui_pada' => '2025-09-01 07:00:00',
]);

$akunVerifikator = ['Dr. Hendra Wijaya' => 'hendra@lsp-inf.test', 'Maya Anggraini' => 'maya@praktisi.test'];
foreach ($akunVerifikator as $nama => $email) {
    $db->table('pengguna')->where('nama', $nama)->whereIn('id', $db->table('verifikator')->select('pengguna_id'))
        ->update(['email' => $email, 'diperbarui_pada' => DB::raw('diperbarui_pada')]);
}

$akunPerusahaan = [
    'PT Nusantara Data Solusi' => ['hr@nusantaradata.test', 'Rizky Firmansyah'],
    'CV Arunika Digital' => ['rekrut@arunika.test', 'Clara Tanoto'],
    'PT Samudra Logistik Timur' => ['hrd@samudralog.test', 'Bagus Santoso'],
];
foreach ($akunPerusahaan as $pt => [$email, $nama]) {
    $uid = $db->table('perusahaan')->where('nama', $pt)->value('pengguna_id');
    $db->table('pengguna')->where('id', $uid)->update(['email' => $email, 'nama' => $nama, 'diperbarui_pada' => DB::raw('diperbarui_pada')]);
}

// Pencari kerja demo: orang pertama dengan nama depan itu yang punya lamaran (nama tidak diubah,
// supaya tetap sama dengan dim_pencari_kerja di warehouse).
foreach (['Dimas' => 'dimas@mail.test', 'Salsa' => 'salsa@mail.test'] as $depan => $email) {
    $uid = $db->table('pencari_kerja as pk')->join('pengguna as u', 'u.id', '=', 'pk.pengguna_id')
        ->where('u.nama', 'like', "$depan %")->whereExists(fn ($q) => $q->from('lamaran')->whereColumn('lamaran.pencari_kerja_id', 'pk.id'))
        ->orderBy('pk.id')->value('u.id');
    $db->table('pengguna')->where('id', $uid)->update(['email' => $email, 'diperbarui_pada' => DB::raw('diperbarui_pada')]);
}

$idKeahlian = $db->table('keahlian')->pluck('id', 'nama')->all();
$idJenis = $db->table('jenis_bukti')->pluck('id', 'nama')->all();

// Simulasi tidak mengisi kewenangan; tanpa ini antrean verifikator di aplikasi kosong.
$ti = ['SQL', 'Python', 'Laravel', 'Visualisasi Data', 'Java'];
$desain = ['Desain UI/UX', 'Figma', 'Riset Pengguna'];
$kewenangan = [
    'LSP Informatika Nusantara' => $ti,
    'BLK Surabaya' => array_merge($ti, $desain),
    'Senior Data Analyst' => ['SQL', 'Python', 'Visualisasi Data'],
    'Lead Product Designer' => $desain,
];
foreach ($db->table('verifikator')->get() as $v) {
    foreach ($kewenangan[$v->instansi] ?? $kewenangan[$v->jabatan] as $k) {
        $db->table('kewenangan_verifikator')->insert([
            'verifikator_id' => $v->id, 'keahlian_id' => $idKeahlian[$k], 'diberikan_pada' => '2025-09-01 09:00:00',
        ]);
    }
}

// 3. aktivitas sesudah periode ETL terakhir --------------------------------------------------
echo "aktivitas Juli - November 2026...\n";
mt_srand(20260701);

function acak(array $berbobot): string
{
    $r = mt_rand(1, (int) array_sum($berbobot));
    foreach ($berbobot as $k => $b) {
        if (($r -= $b) <= 0) {
            return (string) $k;
        }
    }

    return (string) array_key_first($berbobot);
}

function waktu(string $awal, string $akhir): string
{
    return date('Y-m-d H:i:s', mt_rand(strtotime($awal), strtotime($akhir)));
}

function paling(string $a, string $b): string
{
    return min($a, $b);
}

$db->beginTransaction();

// Lowongan semester 1 yang masih tayang tutup 30 hari setelah terbit (semuanya jatuh di Juli).
$db->update("UPDATE lowongan SET status = 'ditutup', ditutup_pada = dipublikasikan_pada + INTERVAL 30 DAY,
    diperbarui_pada = dipublikasikan_pada + INTERVAL 30 DAY WHERE status = 'dipublikasikan'");

// Pencari kerja yang ada: id => [pengguna, klaim[], dibuat].
$pencari = [];
foreach ($db->table('pencari_kerja as pk')->join('pengguna as u', 'u.id', '=', 'pk.pengguna_id')->get(['pk.id', 'u.id as uid', 'u.dibuat_pada']) as $r) {
    $pencari[$r->id] = ['pengguna' => $r->uid, 'klaim' => [], 'dibuat' => $r->dibuat_pada];
}
foreach ($db->table('klaim_keahlian')->get(['id', 'pencari_kerja_id']) as $k) {
    $pencari[$k->pencari_kerja_id]['klaim'][] = $k->id;
}

// Pendaftar baru.
$depan = ['Dimas', 'Ayu', 'Rizky', 'Nabila', 'Fajar', 'Putri', 'Bagus', 'Salsa', 'Reza', 'Intan',
    'Galih', 'Citra', 'Hafiz', 'Dewi', 'Yusuf', 'Anisa', 'Kevin', 'Laras', 'Arya', 'Tiara'];
$belakang = ['Saputra', 'Lestari', 'Pratama', 'Rahmawati', 'Nugroho', 'Wijayanti', 'Hidayat',
    'Permata', 'Setiawan', 'Kurniasari', 'Ramadhan', 'Anggraeni', 'Firmansyah', 'Maharani'];
$domisili = ['Surabaya' => 26, 'Sidoarjo' => 8, 'Gresik' => 4, 'Jakarta Selatan' => 14,
    'Jakarta Barat' => 10, 'Yogyakarta' => 14, 'Sleman' => 8, 'Malang' => 8, 'Bandung' => 8];
$nomor = (int) $db->table('pengguna')->max('id');
for ($i = 0; $i < 85; $i++) {
    $dibuat = waktu('2026-07-01 07:00', '2026-11-28 22:00');
    $uid = $db->table('pengguna')->insertGetId([
        'nama' => $depan[mt_rand(0, 19)] . ' ' . $belakang[mt_rand(0, 13)],
        'email' => 'pengguna' . (++$nomor) . '@sim.test', 'password' => $sandi,
        'dibuat_pada' => $dibuat, 'diperbarui_pada' => $dibuat,
    ]);
    $pid = $db->table('pencari_kerja')->insertGetId(['pengguna_id' => $uid, 'lokasi' => acak($domisili), 'headline' => 'Pencari kerja']);
    $pencari[$pid] = ['pengguna' => $uid, 'klaim' => [], 'dibuat' => $dibuat];
    foreach ((array) array_rand($idKeahlian, mt_rand(2, 4)) as $k) {
        $pencari[$pid]['klaim'][] = $db->table('klaim_keahlian')->insertGetId([
            'pencari_kerja_id' => $pid, 'keahlian_id' => $idKeahlian[$k],
            'level_klaim' => ['pemula', 'menengah', 'mahir', 'ahli'][mt_rand(0, 3)],
            'tanggal_ditambahkan' => date('Y-m-d H:i:s', strtotime($dibuat) + 3600),
        ]);
    }
}

// Lowongan baru per bulan.
$bidang = [
    'Data Analyst' => ['posisi' => ['Junior Data Analyst', 'Data Analyst', 'Data Analyst Intern'],
        'syarat' => ['SQL' => 3, 'Python' => 2, 'Visualisasi Data' => 2], 'pelamar' => 22],
    'Backend Developer' => ['posisi' => ['Backend Developer Laravel', 'Backend Engineer', 'Junior Backend Developer'],
        'syarat' => ['Laravel' => 3, 'SQL' => 2, 'Java' => 1], 'pelamar' => 15],
    'UI/UX Designer' => ['posisi' => ['UI/UX Designer', 'Magang UI/UX Designer', 'Product UI/UX Designer'],
        'syarat' => ['Desain UI/UX' => 3, 'Figma' => 2, 'Riset Pengguna' => 1], 'pelamar' => 12],
];
$variasiLokasi = [
    'Surabaya' => ['Surabaya' => 3, 'Surabaya (Hybrid)' => 1],
    'Jakarta' => ['Jakarta' => 2, 'Jakarta Selatan' => 2, 'Jakarta Selatan (Hybrid)' => 1],
    'Yogyakarta' => ['Yogyakarta' => 3, 'Sleman' => 1],
    'Remote' => ['Remote' => 3, 'Remote (WFA)' => 1],
];
$faktorWilayah = ['Surabaya' => 1.0, 'Jakarta' => 1.15, 'Yogyakarta' => 0.8, 'Remote' => 1.5];
$perBulan = ['2026-07' => 5, '2026-08' => 4, '2026-09' => 4, '2026-10' => 4, '2026-11' => 4];
$idPerusahaan = $db->table('perusahaan')->pluck('id')->all();
$no = $db->table('lowongan')->count();

$lowonganBaru = [];
foreach ($perBulan as $bln => $n) {
    for ($i = 0; $i < $n; $i++) {
        $akhirBulan = $bln === '2026-11' ? '2026-11-24 17:00' : date('Y-m-t 17:00', strtotime("$bln-01"));
        $lowonganBaru[] = ['terbit' => waktu("$bln-01 08:00", $akhirBulan), 'bidang' => acak(['Data Analyst' => 4, 'Backend Developer' => 4, 'UI/UX Designer' => 3]),
            'wilayah' => acak(['Surabaya' => 3, 'Jakarta' => 4, 'Yogyakarta' => 2, 'Remote' => 3])];
    }
}
usort($lowonganBaru, fn ($a, $b) => strcmp($a['terbit'], $b['terbit']));

$lamaranBaru = 0;
foreach ($lowonganBaru as $lw) {
    $b = $bidang[$lw['bidang']];
    $tutup = date('Y-m-d H:i:s', strtotime($lw['terbit']) + 30 * 86400);
    $sudahTutup = $tutup < SEKARANG;
    $posisi = $b['posisi'][mt_rand(0, 2)];
    $lid = $db->table('lowongan')->insertGetId([
        'perusahaan_id' => $idPerusahaan[mt_rand(0, count($idPerusahaan) - 1)],
        'kode' => sprintf('LWG-2026-%04d', ++$no), 'posisi' => $posisi, 'deskripsi' => "Lowongan $posisi",
        'lokasi' => acak($variasiLokasi[$lw['wilayah']]),
        'tipe_pekerjaan' => acak(['penuh_waktu' => 6, 'kontrak' => 2, 'magang' => 1, 'freelance' => 1]),
        'status' => $sudahTutup ? 'ditutup' : 'dipublikasikan',
        'dipublikasikan_pada' => $lw['terbit'], 'ditutup_pada' => $sudahTutup ? $tutup : null,
        'dibuat_pada' => $lw['terbit'], 'diperbarui_pada' => $sudahTutup ? $tutup : $lw['terbit'],
    ]);
    foreach ($b['syarat'] as $k => $bobot) {
        if ($bobot === 1 && mt_rand(1, 100) > 55) {
            continue;
        }
        $db->table('syarat_keahlian')->insert([
            'lowongan_id' => $lid, 'keahlian_id' => $idKeahlian[$k], 'level_minimum' => 'menengah',
            'sifat' => $bobot >= 2 ? 'wajib' : 'opsional', 'bobot' => $bobot,
            'wajib_terverifikasi' => (int) ($bobot === 3 && mt_rand(1, 100) <= 60),
        ]);
    }

    // Pelamar: hanya orang yang sudah terdaftar saat melamar, satu lamaran per orang per lowongan.
    $n = max(3, (int) round($b['pelamar'] * $faktorWilayah[$lw['wilayah']] * 0.6 * mt_rand(70, 130) / 100));
    $sudah = [];
    while (count($sudah) < $n) {
        $pid = array_rand($pencari);
        $tgl = date('Y-m-d H:i:s', strtotime($lw['terbit']) + mt_rand(3600, 21 * 86400));
        if ($tgl > SEKARANG) {
            $tgl = waktu($lw['terbit'], SEKARANG);
        }
        if (isset($sudah[$pid]) || $pencari[$pid]['dibuat'] > $tgl) {
            continue;
        }
        $sudah[$pid] = true;

        $umur = (strtotime(SEKARANG) - strtotime($tgl)) / 86400;
        $skor = mt_rand(1500, 10000) / 100;
        $r = mt_rand(1, 100);
        $status = match (true) {
            $umur > 30 => match (true) {
                $skor >= 75 && $r <= 22 => 'diterima',
                $skor >= 50 && $r <= 6 => 'diterima',
                $r <= 55 => 'ditolak',
                $r <= 70 => 'diproses',
                $r <= 85 => 'ditinjau',
                $r <= 95 => 'dikirim',
                default => 'ditarik',
            },
            $umur > 10 => acak(['diproses' => 30, 'ditinjau' => 35, 'dikirim' => 20, 'ditolak' => 12, 'ditarik' => 3]),
            default => acak(['dikirim' => 65, 'ditinjau' => 30, 'ditarik' => 5]),
        };
        $ubah = $status === 'dikirim' ? $tgl : paling(date('Y-m-d H:i:s', strtotime($tgl) + mt_rand(1, 14) * 86400), SEKARANG);
        $db->table('lamaran')->insert([
            'lowongan_id' => $lid, 'pencari_kerja_id' => $pid, 'status' => $status,
            'skor_kecocokan' => $skor, 'dilamar_pada' => $tgl, 'diperbarui_pada' => $ubah,
        ]);
        $lamaranBaru++;
    }
}

// Sertifikat yang diunggah dan diperiksa. Yang keputusannya jatuh sesudah "hari ini" masih di antrean.
$verifikator = [];
foreach ($db->table('verifikator')->get(['id', 'instansi']) as $v) {
    $verifikator[$v->instansi][] = $v->id;
}
$instansiUntuk = [
    'Sertifikat Pelatihan' => ['BLK Surabaya' => 5, 'Praktisi Independen' => 4, 'LSP Informatika Nusantara' => 1],
    'Sertifikat Profesi' => ['LSP Informatika Nusantara' => 7, 'Praktisi Independen' => 2, 'BLK Surabaya' => 1],
    'Hasil Uji Kompetensi' => ['LSP Informatika Nusantara' => 5, 'BLK Surabaya' => 4, 'Praktisi Independen' => 1],
    'Surat Rekomendasi' => ['Praktisi Independen' => 7, 'LSP Informatika Nusantara' => 2, 'BLK Surabaya' => 1],
];
$durasi = ['LSP Informatika Nusantara' => [24, 76], 'Praktisi Independen' => [12, 80], 'BLK Surabaya' => [10, 40]];
$peluangSetuju = ['Sertifikat Pelatihan' => 82, 'Sertifikat Profesi' => 88, 'Hasil Uji Kompetensi' => 78, 'Surat Rekomendasi' => 58];
$buktiPerBulan = ['2026-07' => 58, '2026-08' => 55, '2026-09' => 55, '2026-10' => 52, '2026-11' => 50];

foreach ($buktiPerBulan as $bln => $n) {
    for ($i = 0; $i < $n; $i++) {
        $akhirBulan = $bln === '2026-11' ? '2026-11-30 22:00' : date('Y-m-t 23:00', strtotime("$bln-01"));
        $unggah = waktu("$bln-01 00:00", $akhirBulan);
        do {
            $pid = array_rand($pencari);
        } while ($pencari[$pid]['dibuat'] > $unggah || ! $pencari[$pid]['klaim']);

        $jenis = acak(['Sertifikat Pelatihan' => 40, 'Sertifikat Profesi' => 25, 'Hasil Uji Kompetensi' => 20, 'Surat Rekomendasi' => 15]);
        $instansi = acak($instansiUntuk[$jenis]);
        [$min, $max] = $durasi[$instansi];
        $putus = date('Y-m-d H:i:s', strtotime($unggah) + mt_rand($min, $max) * 3600 + mt_rand(0, 3599));
        // Unggahan minggu terakhir sebagian besar belum sempat diperiksa.
        $belum = $putus > SEKARANG || ($unggah > '2026-11-24' && mt_rand(1, 100) <= 60);
        $keputusan = $belum ? 'menunggu' : (mt_rand(1, 100) <= $peluangSetuju[$jenis] ? 'disetujui' : 'ditolak');

        $bid = $db->table('bukti')->insertGetId([
            'pengguna_id' => $pencari[$pid]['pengguna'], 'jenis_bukti_id' => $idJenis[$jenis], 'judul' => $jenis,
            'url_berkas' => 'bukti/sim-' . mt_rand() . '.pdf', 'diunggah_pada' => $unggah,
        ]);
        $vid = $db->table('verifikasi')->insertGetId([
            'bukti_id' => $bid, 'verifikator_id' => $verifikator[$instansi][mt_rand(0, count($verifikator[$instansi]) - 1)],
            'keputusan' => $keputusan, 'diverifikasi_pada' => $keputusan === 'menunggu' ? null : $putus,
            'berlaku_sampai' => $keputusan === 'disetujui' ? date('Y-m-d', strtotime("$putus +2 years")) : null,
            'dibuat_pada' => date('Y-m-d H:i:s', strtotime($unggah) + 300),
        ]);
        if ($keputusan === 'disetujui') {
            $klaim = $pencari[$pid]['klaim'];
            $db->table('bukti_keahlian')->insert(['verifikasi_id' => $vid, 'klaim_keahlian_id' => $klaim[mt_rand(0, count($klaim) - 1)]]);
        }
    }
}

// Maya juga pencari kerja (akun dua peran di README). Profilnya dibuat sesudah semua sertifikat
// di atas, supaya tidak ada sertifikat Maya yang jatuh ke Maya sendiri sebagai verifikator.
$maya = $db->table('pengguna')->where('email', 'maya@praktisi.test')->value('id');
$pidMaya = $db->table('pencari_kerja')->insertGetId([
    'pengguna_id' => $maya, 'headline' => 'UI/UX Designer', 'lokasi' => 'Surabaya',
    'ringkasan' => 'Praktisi desain produk digital. Juga verifikator untuk bidang desain.',
]);
foreach (['Desain UI/UX' => 'ahli', 'Figma' => 'ahli', 'Riset Pengguna' => 'mahir'] as $k => $lvl) {
    $db->table('klaim_keahlian')->insert(['pencari_kerja_id' => $pidMaya, 'keahlian_id' => $idKeahlian[$k], 'level_klaim' => $lvl, 'tanggal_ditambahkan' => '2026-09-01 09:00:00']);
}

$db->commit();

// Sesi lama menyimpan id pengguna dari seed demo yang sudah tidak berlaku; semua orang login ulang.
foreach (glob(storage_path('framework/sessions/*')) as $f) {
    if (basename($f) !== '.gitignore') {
        @unlink($f);
    }
}

// 4. laporan --------------------------------------------------------------------------------
echo "\nlamaran baru sesudah ETL terakhir: $lamaranBaru\n";
echo "\nperbandingan per kuartal 2026 (operasional vs warehouse):\n";
printf("  %-4s %10s %10s   %10s %10s\n", '', 'lamaran', 'dw', 'verifikasi', 'dw');
$dw = DB::connection('dw');
foreach (['Q1', 'Q2', 'Q3', 'Q4'] as $i => $q) {
    $lam = $db->table('lamaran')->whereYear('dilamar_pada', 2026)->whereRaw('QUARTER(dilamar_pada) = ?', [$i + 1])->count();
    $ver = $db->table('verifikasi')->where('keputusan', '<>', 'menunggu')->whereYear('diverifikasi_pada', 2026)->whereRaw('QUARTER(diverifikasi_pada) = ?', [$i + 1])->count();
    $dlam = $dw->table('fakta_lamaran as f')->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->where('w.tahun', 2026)->where('w.kuartal', $q)->sum('f.jumlah_lamaran');
    $dver = $dw->table('fakta_verifikasi as f')->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->where('w.tahun', 2026)->where('w.kuartal', $q)->sum('f.jumlah_verifikasi');
    printf("  %-4s %10d %10d   %10d %10d\n", $q, $lam, $dlam, $ver, $dver);
}
foreach (['pengguna', 'pencari_kerja', 'lowongan', 'lamaran', 'bukti', 'verifikasi'] as $t) {
    printf("  %-14s %6d\n", $t, $db->table($t)->count());
}
echo "\nselesai. Login ulang dengan admin@sibuker.test / password\n";
