<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Query performa lamaran satu pencari kerja, langsung dari OLTP sibuker_pt (bukan warehouse).
 * Semua query dibatasi pada pencari_kerja_id, dan lamaran 'ditarik' tidak masuk penyebut.
 * $sejak = null berarti semua waktu.
 */
class Performa
{
    /** Empat angka ringkasan dari satu query agregasi bersyarat. */
    public static function kpi(int $pencariId, ?CarbonInterface $sejak = null): object
    {
        $k = DB::selectOne('
            SELECT
                COUNT(*) AS total,
                COALESCE(SUM(l.status = \'ditarik\'), 0) AS ditarik,
                COALESCE(SUM(l.status NOT IN (\'dikirim\', \'ditarik\')), 0) AS direspons,
                COALESCE(SUM(l.status = \'diterima\'), 0) AS diterima,
                AVG(CASE WHEN l.status NOT IN (\'dikirim\', \'ditarik\')
                         THEN TIMESTAMPDIFF(HOUR, l.dilamar_pada, l.diperbarui_pada) / 24 END) AS rata_hari
            FROM lamaran l
            WHERE l.pencari_kerja_id = ?' . self::syaratWaktu($sejak),
            self::ikatan($pencariId, $sejak));

        $penyebut = $k->total - $k->ditarik;

        return (object) [
            'total' => (int) $k->total,
            'ditarik' => (int) $k->ditarik,
            'direspons' => (int) $k->direspons,
            'diterima' => (int) $k->diterima,
            'penyebut' => (int) $penyebut,
            'tingkat_respons' => $penyebut ? $k->direspons / $penyebut * 100 : null,
            'tingkat_diterima' => $penyebut ? $k->diterima / $penyebut * 100 : null,
            'rata_hari' => $k->rata_hari === null ? null : (float) $k->rata_hari,
        ];
    }

    /**
     * Dikirim -> Direspons -> Seleksi -> Diterima. Seleksi hanya menghitung lamaran yang
     * sudah direspons, supaya tiap tahap selalu bagian dari tahap sebelumnya.
     */
    public static function funnel(int $pencariId, ?CarbonInterface $sejak = null): array
    {
        $f = DB::selectOne('
            SELECT
                COUNT(*) AS dikirim,
                COALESCE(SUM(l.status <> \'dikirim\'), 0) AS direspons,
                COALESCE(SUM(
                    l.status <> \'dikirim\'
                    AND (l.status IN (\'diproses\', \'diterima\')
                         OR EXISTS (SELECT 1 FROM tahap_seleksi t WHERE t.lamaran_id = l.id))
                ), 0) AS seleksi,
                COALESCE(SUM(l.status = \'diterima\'), 0) AS diterima
            FROM lamaran l
            WHERE l.pencari_kerja_id = ? AND l.status <> \'ditarik\'' . self::syaratWaktu($sejak),
            self::ikatan($pencariId, $sejak));

        return [
            'Dikirim' => (int) $f->dikirim,
            'Direspons' => (int) $f->direspons,
            'Seleksi' => (int) $f->seleksi,
            'Diterima' => (int) $f->diterima,
        ];
    }

    /** Hasil lamaran per bulan melamar. Bulan tanpa lamaran tidak ikut. */
    public static function tren(int $pencariId, ?CarbonInterface $sejak = null): array
    {
        return DB::select('
            SELECT
                DATE_FORMAT(l.dilamar_pada, \'%Y-%m\') AS bulan,
                SUM(l.status = \'diterima\') AS diterima,
                SUM(l.status = \'ditolak\') AS ditolak,
                SUM(l.status IN (\'dikirim\', \'ditinjau\', \'diproses\')) AS berjalan
            FROM lamaran l
            WHERE l.pencari_kerja_id = ? AND l.status <> \'ditarik\'' . self::syaratWaktu($sejak) . '
            GROUP BY bulan
            ORDER BY bulan',
            self::ikatan($pencariId, $sejak));
    }

    /** Jumlah lamaran dan yang diterima per kelompok skor kecocokan. Skor NULL diabaikan. */
    public static function skor(int $pencariId, ?CarbonInterface $sejak = null): array
    {
        return DB::select('
            SELECT
                CASE WHEN l.skor_kecocokan < 50 THEN 1
                     WHEN l.skor_kecocokan < 75 THEN 2
                     ELSE 3 END AS kelompok,
                COUNT(*) AS jumlah,
                SUM(l.status = \'diterima\') AS diterima
            FROM lamaran l
            WHERE l.pencari_kerja_id = ? AND l.status <> \'ditarik\'
              AND l.skor_kecocokan IS NOT NULL' . self::syaratWaktu($sejak) . '
            GROUP BY kelompok
            ORDER BY kelompok',
            self::ikatan($pencariId, $sejak));
    }

    /** Hasil per nama tahap seleksi, diurutkan menurut urutan terkecilnya. */
    public static function tahap(int $pencariId, ?CarbonInterface $sejak = null): array
    {
        return DB::select('
            SELECT
                t.nama_tahap,
                SUM(t.status = \'lulus\') AS lulus,
                SUM(t.status = \'tidak_lulus\') AS tidak_lulus,
                SUM(t.status IN (\'menunggu\', \'berlangsung\')) AS proses
            FROM tahap_seleksi t
            JOIN lamaran l ON l.id = t.lamaran_id
            WHERE l.pencari_kerja_id = ? AND l.status <> \'ditarik\'' . self::syaratWaktu($sejak) . '
            GROUP BY t.nama_tahap
            ORDER BY MIN(t.urutan), t.nama_tahap',
            self::ikatan($pencariId, $sejak));
    }

    /**
     * Lima keahlian yang paling sering diminta lowongan yang pernah dilamar, tetapi belum
     * dicantumkan atau belum terverifikasi. klaim_keahlian ikut dibaca karena klaim yang
     * dinonaktifkan tidak muncul di v_status_keahlian dan tidak boleh ditambah dua kali.
     */
    public static function kesenjangan(int $pencariId, ?CarbonInterface $sejak = null): array
    {
        return DB::select('
            SELECT
                k.id AS keahlian_id,
                k.nama,
                kk.id AS klaim_id,
                kk.aktif AS klaim_aktif,
                COUNT(*) AS diminta
            FROM lamaran l
            JOIN syarat_keahlian s ON s.lowongan_id = l.lowongan_id
            JOIN keahlian k ON k.id = s.keahlian_id AND k.aktif = TRUE
            LEFT JOIN v_status_keahlian v
                   ON v.pencari_kerja_id = l.pencari_kerja_id AND v.keahlian_id = k.id
            LEFT JOIN klaim_keahlian kk
                   ON kk.pencari_kerja_id = l.pencari_kerja_id AND kk.keahlian_id = k.id
            WHERE l.pencari_kerja_id = ? AND l.status <> \'ditarik\'
              AND (v.klaim_keahlian_id IS NULL OR v.terverifikasi = FALSE)' . self::syaratWaktu($sejak) . '
            GROUP BY k.id, k.nama, kk.id, kk.aktif
            ORDER BY diminta DESC, k.nama
            LIMIT 5',
            self::ikatan($pencariId, $sejak));
    }

    private static function syaratWaktu(?CarbonInterface $sejak): string
    {
        return $sejak ? ' AND l.dilamar_pada >= ?' : '';
    }

    private static function ikatan(int $pencariId, ?CarbonInterface $sejak): array
    {
        return $sejak ? [$pencariId, $sejak->format('Y-m-d H:i:s')] : [$pencariId];
    }
}
