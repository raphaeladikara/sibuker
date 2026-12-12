<?php

namespace App\Support;

/**
 * Definisi kubus OLAP untuk tiga tabel fakta sibuker_dw. Dipakai AnalitikFaktaController.
 *
 * Semua potongan SQL di sini konstanta, bukan masukan pengguna. Nilai filter dari query string
 * selalu dikirim sebagai binding, dan nama atribut/ukuran dari query string hanya diterima kalau
 * ada di daftar ini.
 */
class KubusDw
{
    /** Tabel dimensi yang bisa di-join: alias => [tabel, kolom kunci, nama grup di panel filter]. */
    public const JOIN = [
        'w' => ['dim_waktu', 'waktu_key', 'Waktu'],
        'k' => ['dim_lokasi', 'lokasi_key', 'Lokasi lowongan'],
        'l' => ['dim_lowongan', 'lowongan_key', 'Lowongan'],
        'p' => ['dim_perusahaan', 'perusahaan_key', 'Perusahaan'],
        'pc' => ['dim_pencari_kerja', 'pencari_key', 'Pelamar'],
        'ke' => ['dim_keahlian', 'keahlian_key', 'Keahlian'],
        'v' => ['dim_verifikator', 'verifikator_key', 'Verifikator'],
        'j' => ['dim_jenis_bukti', 'jenis_bukti_key', 'Jenis bukti'],
    ];

    /**
     * Atribut dimensi: kunci => [label, ekspresi nilai, alias join (null = kolom fakta), ekspresi label, ekspresi urutan].
     * Ekspresi label dan urutan boleh null: label = nilai, urutan = nilai.
     */
    public const ATRIBUT = [
        'tahun' => ['Tahun', 'w.tahun', 'w', null, null],
        'semester' => ['Semester', 'w.semester', 'w', "CONCAT('Semester ', w.semester)", null],
        'kuartal' => ['Kuartal', 'w.kuartal', 'w', null, null],
        'bulan' => ['Bulan', 'w.bulan', 'w', 'w.nama_bulan', null],
        'tanggal' => ['Tanggal', 'w.tanggal', 'w', "CONCAT(DAY(w.tanggal), ' ', LEFT(w.nama_bulan, 3))", null],
        'hari' => ['Hari', 'w.hari', 'w', null, 'WEEKDAY(w.tanggal)'],

        'provinsi' => ['Provinsi', 'k.provinsi', 'k', "IF(k.provinsi = '-', 'Remote', k.provinsi)", null],
        'wilayah' => ['Wilayah', 'k.wilayah', 'k', null, null],
        'lokasi' => ['Lokasi', 'k.lokasi_asli', 'k', null, null],
        'mode_kerja' => ['Model kerja', 'k.mode_kerja', 'k', "CONCAT(UPPER(LEFT(k.mode_kerja, 1)), SUBSTRING(k.mode_kerja, 2))", null],

        'bidang' => ['Bidang', 'l.bidang', 'l', null, null],
        'posisi' => ['Posisi', 'l.posisi', 'l', null, null],
        'lowongan' => ['Lowongan', 'l.kode', 'l', "CONCAT(l.kode, ' · ', l.posisi)", null],
        'tipe' => ['Tipe pekerjaan', 'l.tipe_pekerjaan', 'l',
            "CASE l.tipe_pekerjaan WHEN 'penuh_waktu' THEN 'Full time' WHEN 'paruh_waktu' THEN 'Part time'
                ELSE CONCAT(UPPER(LEFT(l.tipe_pekerjaan, 1)), SUBSTRING(l.tipe_pekerjaan, 2)) END", null],

        'perusahaan' => ['Perusahaan', 'p.nama', 'p', null, null],

        'domisili_wilayah' => ['Wilayah domisili', 'pc.wilayah_domisili', 'pc', null, null],
        'domisili' => ['Kota domisili', 'pc.domisili', 'pc', null, null],
        'status' => ['Status lamaran', 'f.status_lamaran', null,
            "CONCAT(UPPER(LEFT(f.status_lamaran, 1)), SUBSTRING(f.status_lamaran, 2))",
            "FIELD(f.status_lamaran, 'dikirim', 'ditinjau', 'diproses', 'diterima', 'ditolak', 'ditarik')"],

        'kategori' => ['Kategori keahlian', 'ke.kategori', 'ke', null, null],
        'keahlian' => ['Keahlian', 'ke.nama', 'ke', null, null],
        'sifat' => ['Sifat syarat', 'f.is_wajib', null, "IF(f.is_wajib, 'Wajib', 'Opsional')", '-f.is_wajib'],

        'instansi' => ['Instansi', 'v.instansi', 'v', null, null],
        'verifikator' => ['Verifikator', 'v.nama', 'v', null, null],
        'jabatan' => ['Jabatan verifikator', 'v.jabatan', 'v', null, null],
        'jenis_bukti' => ['Jenis bukti', 'j.nama', 'j', null, null],
    ];

    /** Atribut yang nilainya terlalu banyak untuk jadi kolom tabel silang. */
    public const BUKAN_KOLOM = ['tanggal', 'lowongan', 'domisili'];

    /** Hierarki yang urutannya kronologis/alami, bukan diurutkan menurut ukuran. */
    public const URUT_ALAMI = ['waktu', 'status', 'hari', 'sifat'];

    private const WAKTU = ['Waktu', 'bi-calendar3', ['tahun', 'semester', 'kuartal', 'bulan', 'tanggal']];

    private const FAKTA = [
        'lamaran' => [
            'judul' => 'Lamaran',
            'tabel' => 'fakta_lamaran',
            'ikon' => 'bi-send',
            'ket' => 'Satu baris per lamaran yang dikirim pencari kerja ke lowongan',
            'join' => ['w', 'k', 'l', 'p', 'pc'],
            'hierarki' => [
                'lokasi' => ['Lokasi lowongan', 'bi-geo-alt', ['provinsi', 'wilayah', 'lokasi']],
                'waktu' => self::WAKTU,
                'lowongan' => ['Lowongan', 'bi-briefcase', ['bidang', 'posisi', 'lowongan']],
                'perusahaan' => ['Perusahaan', 'bi-building', ['perusahaan', 'lowongan']],
                'pelamar' => ['Domisili pelamar', 'bi-person', ['domisili_wilayah', 'domisili']],
                'status' => ['Status', 'bi-flag', ['status']],
                'mode' => ['Model kerja', 'bi-laptop', ['mode_kerja']],
                'tipe' => ['Tipe pekerjaan', 'bi-clock', ['tipe']],
                'hari' => ['Hari', 'bi-calendar-week', ['hari']],
            ],
            'ukuran' => [
                'lamaran' => ['Lamaran', 'SUM(f.jumlah_lamaran)', 'angka'],
                'diterima' => ['Diterima', 'SUM(f.diterima)', 'angka'],
                'ditolak' => ['Ditolak', 'SUM(f.ditolak)', 'angka'],
                'persen_diterima' => ['% diterima', 'SUM(f.diterima) / NULLIF(SUM(f.jumlah_lamaran), 0) * 100', 'persen'],
                'skor' => ['Skor kecocokan', 'AVG(f.skor_kecocokan)', 'desimal'],
                'pelamar' => ['Pelamar', 'COUNT(DISTINCT pc.pencari_kerja_id)', 'angka'],
            ],
            'kpi' => [
                ['lamaran', 'bi-send', 'info', 'SUM(jumlah_lamaran)'],
                ['persen_diterima', 'bi-person-check', 'ok', 'SUM(diterima) / SUM(jumlah_lamaran)', 'Diterima'],
                ['skor', 'bi-bullseye', 'info', 'AVG(skor_kecocokan), skala 0 sampai 100', 'Rata-rata skor kecocokan', '/100'],
                ['pelamar', 'bi-people', 'info', 'Jumlah pencari kerja berbeda yang melamar'],
            ],
            'silang' => ['bidang', 'wilayah'],
        ],
        'kebutuhan' => [
            'judul' => 'Kebutuhan keahlian',
            'tabel' => 'fakta_kebutuhan_keahlian',
            'ikon' => 'bi-patch-check',
            'ket' => 'Satu baris per syarat keahlian pada lowongan yang terbit',
            'join' => ['w', 'ke', 'l', 'p', 'k'],
            'hierarki' => [
                'keahlian' => ['Keahlian', 'bi-patch-check', ['kategori', 'keahlian']],
                'lokasi' => ['Lokasi lowongan', 'bi-geo-alt', ['provinsi', 'wilayah', 'lokasi']],
                'waktu' => self::WAKTU,
                'lowongan' => ['Lowongan', 'bi-briefcase', ['bidang', 'posisi', 'lowongan']],
                'perusahaan' => ['Perusahaan', 'bi-building', ['perusahaan', 'lowongan']],
                'sifat' => ['Wajib/opsional', 'bi-asterisk', ['sifat']],
                'mode' => ['Model kerja', 'bi-laptop', ['mode_kerja']],
                'tipe' => ['Tipe pekerjaan', 'bi-clock', ['tipe']],
            ],
            'ukuran' => [
                'kebutuhan' => ['Syarat keahlian', 'SUM(f.jumlah_kebutuhan)', 'angka'],
                'wajib' => ['Wajib', 'SUM(f.is_wajib)', 'angka'],
                'wajib_terverifikasi' => ['Wajib terverifikasi', 'SUM(f.wajib_terverifikasi)', 'angka'],
                'persen_wv' => ['% wajib terverifikasi', 'SUM(f.wajib_terverifikasi) / NULLIF(SUM(f.jumlah_kebutuhan), 0) * 100', 'persen'],
                'bobot' => ['Rata-rata bobot', 'AVG(f.bobot)', 'desimal'],
                'lowongan' => ['Lowongan', 'COUNT(DISTINCT f.lowongan_key)', 'angka'],
                'skill_per_lowongan' => ['Rata-rata skill', 'SUM(f.jumlah_kebutuhan) / NULLIF(COUNT(DISTINCT f.lowongan_key), 0)', 'desimal'],
            ],
            'kpi' => [
                ['kebutuhan', 'bi-list-check', 'info', 'SUM(jumlah_kebutuhan)'],
                ['skill_per_lowongan', 'bi-list-ol', 'info', 'SUM(jumlah_kebutuhan) / COUNT(DISTINCT lowongan_key)', 'Rata-rata skill per lowongan', 'skill'],
                ['lowongan', 'bi-briefcase', 'info', 'Jumlah lowongan berbeda yang punya syarat ini'],
            ],
            'silang' => ['keahlian', 'bidang'],
        ],
        'verifikasi' => [
            'judul' => 'Verifikasi',
            'tabel' => 'fakta_verifikasi',
            'ikon' => 'bi-shield-check',
            'ket' => 'Satu baris per keputusan verifikator atas berkas keahlian',
            'join' => ['w', 'v', 'j'],
            'hierarki' => [
                'verifikator' => ['Verifikator', 'bi-person-check', ['instansi', 'verifikator']],
                'jenis_bukti' => ['Jenis bukti', 'bi-file-earmark-text', ['jenis_bukti']],
                'waktu' => self::WAKTU,
                'jabatan' => ['Jabatan verifikator', 'bi-person-badge', ['jabatan']],
                'hari' => ['Pengecekan harian', 'bi-calendar-week', ['hari']],
            ],
            'ukuran' => [
                'verifikasi' => ['Total pengecekan verifikasi', 'SUM(f.jumlah_verifikasi)', 'angka'],
                'disetujui' => ['Verified', 'SUM(f.disetujui)', 'angka'],
                'ditolak' => ['Ditolak', 'SUM(f.ditolak)', 'angka'],
                'persen_setuju' => ['% verified', 'SUM(f.disetujui) / NULLIF(SUM(f.jumlah_verifikasi), 0) * 100', 'persen'],
                'persen_tolak' => ['% ditolak', 'SUM(f.ditolak) / NULLIF(SUM(f.jumlah_verifikasi), 0) * 100', 'persen'],
                'jam' => ['Rata-rata durasi', 'SUM(f.durasi_jam) / NULLIF(SUM(f.jumlah_verifikasi), 0)', 'jam'],
                'jam_total' => ['Total jam', 'SUM(f.durasi_jam)', 'angka'],
            ],
            'kpi' => [
                ['verifikasi', 'bi-inbox', 'info', 'SUM(jumlah_verifikasi)'],
                // Elemen kelima opsional: judul kartu KPI kalau berbeda dari nama ukurannya.
                // Elemen keenam opsional: satuan kecil di sebelah angka.
                ['persen_setuju', 'bi-patch-check', 'ok', 'SUM(disetujui) / SUM(jumlah_verifikasi)', 'Verified'],
                ['persen_tolak', 'bi-x-octagon', 'bad', 'SUM(ditolak) / SUM(jumlah_verifikasi)', 'Ditolak'],
                ['jam', 'bi-hourglass-split', 'warn', 'SUM(durasi_jam) / SUM(jumlah_verifikasi)', 'Rata-rata lama verifikasi'],
            ],
            'silang' => ['jenis_bukti', 'instansi'],
        ],
    ];

    public static function ada(string $kunci): bool
    {
        return isset(self::FAKTA[$kunci]);
    }

    public static function fakta(string $kunci): array
    {
        $f = self::FAKTA[$kunci];
        $f['kunci'] = $kunci;
        $f['utama'] = array_key_first($f['ukuran']);

        // Atribut yang bisa dipakai fakta ini, berurutan menurut kemunculannya di hierarki.
        $atr = [];
        foreach ($f['hierarki'] as [, , $level]) {
            foreach ($level as $a) {
                $atr[$a] = true;
            }
        }
        $f['atribut'] = array_keys($atr);

        return $f;
    }

    /** Format angka ukuran sesuai jenisnya. */
    public static function format(float|int|string|null $n, string $jenis): string
    {
        if ($n === null) {
            return '–';
        }
        $n = (float) $n;

        return match ($jenis) {
            'persen' => number_format($n, 1, ',', '.') . '%',
            'desimal' => number_format($n, 1, ',', '.'),
            'jam' => number_format($n, 1, ',', '.') . ' jam',
            default => number_format($n, 0, ',', '.'),
        };
    }
}
