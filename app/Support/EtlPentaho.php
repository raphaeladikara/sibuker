<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Menjalankan job ETL Pentaho (job_etl_sibuker.kjb) lewat Kitchen dari panel admin.
 *
 * Job dan transformasinya sama persis dengan yang dibuka di Spoon; di sini hanya cara memicunya yang beda.
 * Periode batch dihitung otomatis sampai hari ini. Tanggal akhir batch dari tombol ini disimpan di
 * storage/app/private/etl_terakhir.txt, dan batch berikutnya mulai lagi dari tanggal itu: hari itu bisa saja
 * belum lengkap waktu ETL dijalankan (misalnya verifikasi sore hari), dan Insert/Update membuat hari yang
 * dimuat dua kali tetap aman. Kalau file itu belum ada, batch terakhir dianggap batch per periode dari Kitchen
 * atau Spoon yang ditutup di akhir bulan tanggal fakta terbaru di sibuker_dw, jadi mulainya sehari sesudahnya.
 */
class EtlPentaho
{
    public const FILE_TERAKHIR = 'etl_terakhir.txt';

    /** @return array{kitchen: string, java_home: string, job: string} */
    public static function konfigurasi(): array
    {
        return config('services.pentaho');
    }

    /** Alasan ETL tidak bisa dijalankan dari web, atau null kalau siap. */
    public static function kendala(): ?string
    {
        $k = self::konfigurasi();
        if (! is_file($k['kitchen'])) {
            return "Kitchen tidak ditemukan di {$k['kitchen']} (atur PENTAHO_KITCHEN di .env).";
        }
        if (! is_file($k['java_home'] . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'java.exe')) {
            return "JDK 8 tidak ditemukan di {$k['java_home']} (atur PENTAHO_JAVA_HOME di .env).";
        }
        if (! is_file($k['job'])) {
            return "Job ETL tidak ditemukan di {$k['job']} (atur ETL_JOB di .env).";
        }

        return null;
    }

    /** Tanggal awal batch berikutnya, atau null kalau warehouse masih kosong. */
    public static function mulaiBerikutnya(): ?Carbon
    {
        if (Storage::exists(self::FILE_TERAKHIR)) {
            return Carbon::parse(trim(Storage::get(self::FILE_TERAKHIR)))->startOfDay();
        }

        try {
            $dw = DB::connection('dw');
            $maks = collect(['fakta_lamaran', 'fakta_verifikasi', 'fakta_kebutuhan_keahlian'])
                ->map(fn ($t) => $dw->table("$t as f")->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->max('w.tanggal'))
                ->filter()->max();
        } catch (Throwable) {
            return null;
        }

        return $maks ? Carbon::parse($maks)->endOfMonth()->addDay()->startOfDay() : null;
    }

    /** @return array{awal: Carbon, akhir: Carbon} periode batch berikutnya. */
    public static function periode(): array
    {
        $akhir = Carbon::today();
        $awal = self::mulaiBerikutnya() ?? $akhir->copy()->startOfYear();
        if ($awal->gt($akhir)) {
            $awal = $akhir->copy();
        }

        return ['awal' => $awal, 'akhir' => $akhir];
    }

    /**
     * Jalankan job lewat Kitchen untuk periode berikutnya.
     *
     * @return array{berhasil: bool, awal: Carbon, akhir: Carbon, detik: int, ditulis: array<string, int>, log: string, pesan: ?string}
     *                ditulis = jumlah baris baru per tabel fakta.
     */
    public static function jalankan(): array
    {
        $k = self::konfigurasi();
        ['awal' => $awal, 'akhir' => $akhir] = self::periode();
        $sebelum = self::jumlahFakta();
        $mulai = microtime(true);

        // Seluruh environment diteruskan secara eksplisit. Di bawah server web PHP (php artisan serve), Symfony Process
        // hanya mewariskan variabel yang juga ada di $_SERVER, sehingga SystemRoot dkk. hilang. Tanpa itu JVM gagal
        // memuat penyedia kriptografi Windows dan koneksi MySQL Kitchen putus ("Communications link failure"),
        // padahal perintah yang sama berhasil dari terminal.
        $hasil = Process::path(dirname($k['kitchen']))
            ->env(array_merge(getenv(), ['PENTAHO_JAVA_HOME' => $k['java_home']]))
            ->timeout(600)
            ->run([
                $k['kitchen'],
                '/file:' . $k['job'],
                '/param:TGL_AWAL=' . $awal->toDateString(),
                '/param:TGL_AKHIR=' . $akhir->toDateString(),
                '/level:Basic',
            ]);

        $log = $hasil->output() . $hasil->errorOutput();
        $nama = 'etl-' . now()->format('Ymd-His') . '.log';
        Storage::disk('local')->put('etl/' . $nama, $log);

        // Baris baru per tabel fakta = jumlah baris sesudah dikurangi sebelum. Log Kitchen tidak dipakai karena step
        // yang tidak menerima baris sama sekali tidak menulis baris "Finished processing".
        $sesudah = self::jumlahFakta();
        $ditulis = collect($sesudah)->map(fn ($n, $t) => $n - ($sebelum[$t] ?? 0))->all();

        $berhasil = $hasil->successful() && str_contains($log, 'result=[true]');
        if ($berhasil) {
            Storage::put(self::FILE_TERAKHIR, $akhir->toDateString());
        }

        $pesan = null;
        if (! $berhasil) {
            $error = collect(preg_split('/\R/', $log))->filter(fn ($l) => str_contains($l, 'ERROR'))->first();
            $pesan = trim($error ?: collect(preg_split('/\R/', trim($log)))->last() ?: 'Kitchen berhenti dengan kode ' . $hasil->exitCode() . '.');
        }

        return [
            'berhasil' => $berhasil,
            'awal' => $awal,
            'akhir' => $akhir,
            'detik' => (int) round(microtime(true) - $mulai),
            'ditulis' => $ditulis,
            'log' => 'storage/app/private/etl/' . $nama,
            'pesan' => $pesan,
        ];
    }

    /** @return array<string, int> jumlah baris per tabel fakta di sibuker_dw (kosong kalau warehouse tidak bisa dibaca). */
    public static function jumlahFakta(): array
    {
        try {
            return collect(['fakta_lamaran', 'fakta_verifikasi', 'fakta_kebutuhan_keahlian'])
                ->mapWithKeys(fn ($t) => [$t => DB::connection('dw')->table($t)->count()])->all();
        } catch (Throwable) {
            return [];
        }
    }
}
