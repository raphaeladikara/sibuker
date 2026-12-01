<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\KubusDw;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu halaman jelajah per tabel fakta sibuker_dw: /admin/analitik/{lamaran|kebutuhan|verifikasi}.
 *
 * Operasi OLAP lewat query string:
 *  - slice/dice : <atribut>=<nilai>, misalnya wilayah=Jakarta&kuartal=Q2 (boleh banyak sekaligus)
 *  - drill-down : lihat=<hierarki>; level yang tampil = level pertama yang belum difilter,
 *                 klik baris menambah filter level itu sehingga turun satu level
 *  - roll-up    : jejak di atas tabel menghapus filter level yang lebih dalam
 *  - pivot      : baris=<atribut>&kolom=<atribut>&ukuran=<ukuran> untuk tabel silang
 */
class AnalitikFaktaController extends Controller
{
    public function lamaran(Request $request)
    {
        return $this->tampil($request, 'lamaran');
    }

    public function kebutuhan(Request $request)
    {
        return $this->tampil($request, 'kebutuhan');
    }

    public function verifikasi(Request $request)
    {
        return $this->tampil($request, 'verifikasi');
    }

    private function tampil(Request $request, string $kunci)
    {
        $kubus = KubusDw::fakta($kunci);

        try {
            DB::connection('dw')->getPdo();
        } catch (Throwable $e) {
            return view('admin.analitik-fakta', ['kubus' => $kubus, 'gagal' => $e->getMessage()]);
        }

        // Filter: nilai hanya diterima kalau memang ada di dimensinya.
        $semua = [];
        $filter = [];
        foreach ($kubus['atribut'] as $a) {
            $semua[$a] = $this->nilai($kubus, $a, []);
            $v = $request->query($a);
            if (is_string($v) && $v !== '' && array_key_exists($v, $semua[$a])) {
                $filter[$a] = $v;
            }
        }

        $ukuran = $kubus['ukuran'];
        $hierarki = $kubus['hierarki'];
        $lihat = array_key_exists((string) $request->query('lihat'), $hierarki) ? $request->query('lihat') : array_key_first($hierarki);
        $urut = array_key_exists((string) $request->query('urut'), $ukuran) || $request->query('urut') === 'nama'
            ? $request->query('urut') : null;
        $urutRincian = $urut ?? (in_array($lihat, KubusDw::URUT_ALAMI, true) ? 'nama' : $kubus['utama']);

        // Tabel pohon: anak satu baris dimuat terpisah. anak=<level> dengan filter jalur induknya
        // (misalnya provinsi=DKI Jakarta&anak=wilayah) mengembalikan baris-baris <tr> saja.
        $anak = $request->query('anak');
        if (is_string($anak) && in_array($anak, $hierarki[$lihat][2], true)) {
            return $this->barisPohon($request, $kubus, $filter, $lihat, $anak, $urutRincian);
        }

        // Pilihan tiap dropdown mengikuti filter lain, jadi pilihan yang tersisa selalu ada datanya.
        $pilihan = [];
        foreach ($kubus['atribut'] as $a) {
            $lain = array_diff_key($filter, [$a => true]);
            $pilihan[$a] = $lain ? $this->nilai($kubus, $a, $lain) : $semua[$a];
            if (isset($filter[$a]) && ! isset($pilihan[$a][$filter[$a]])) {
                $pilihan[$a][$filter[$a]] = $semua[$a][$filter[$a]];
            }
        }

        $atributKolom = array_values(array_diff($kubus['atribut'], KubusDw::BUKAN_KOLOM));
        $baris = in_array($request->query('baris'), $kubus['atribut'], true) ? $request->query('baris') : $kubus['silang'][0];
        $kolom = in_array($request->query('kolom'), $atributKolom, true) ? $request->query('kolom') : $kubus['silang'][1];
        $ukuranSilang = array_key_exists((string) $request->query('ukuran'), $ukuran) ? $request->query('ukuran') : $kubus['utama'];

        // Level drill: satu di bawah level terdalam yang sudah difilter (bulan=3 langsung ke tanggal,
        // bukan balik ke tahun), atau level terakhir kalau level terdalam sendiri yang difilter.
        $levelHierarki = $hierarki[$lihat][2];
        $terdalam = -1;
        foreach ($levelHierarki as $i => $a) {
            if (isset($filter[$a])) {
                $terdalam = $i;
            }
        }
        $level = $levelHierarki[min($terdalam + 1, count($levelHierarki) - 1)];

        // Tren waktu: per bulan, atau per tanggal kalau bulan sudah dipilih.
        $levelTren = isset($filter['bulan']) ? 'tanggal' : 'bulan';
        $ukuranTren = array_key_exists((string) $request->query('tu'), $ukuran) ? $request->query('tu') : $kubus['utama'];

        // Parameter tampilan yang berbeda dari bawaan, ikut dibawa di setiap tautan supaya posisi tidak hilang.
        $state = $filter + array_filter([
            'lihat' => $request->has('lihat') ? $lihat : null,
            'urut' => $urut,
            'baris' => $baris !== $kubus['silang'][0] ? $baris : null,
            'kolom' => $kolom !== $kubus['silang'][1] ? $kolom : null,
            'ukuran' => $ukuranSilang !== $kubus['utama'] ? $ukuranSilang : null,
            'tu' => $ukuranTren !== $kubus['utama'] ? $ukuranTren : null,
        ]);

        return view('admin.analitik-fakta', [
            'state' => $state,
            'ukuranTren' => $ukuranTren,
            'kubus' => $kubus,
            'filter' => $filter,
            'pilihan' => $pilihan,
            'lihat' => $lihat,
            'level' => $level,
            'urut' => $urut,
            'urutRincian' => $urutRincian,
            'total' => $this->agregat($kubus, $filter),
            'rincian' => $this->agregat($kubus, $filter, $level, $urutRincian),
            'levelTren' => $levelTren,
            'tren' => $this->agregat($kubus, $filter, $levelTren, 'nama'),
            'baris' => $baris,
            'kolom' => $kolom,
            'atributKolom' => $atributKolom,
            'ukuranSilang' => $ukuranSilang,
            'silang' => $this->silang($kubus, $filter, $baris, $kolom, $ukuranSilang),
        ]);
    }

    /**
     * Baris anak untuk tabel pohon: agregat di level $anak dengan filter jalur induk.
     * Porsi dihitung terhadap induknya, jadi angka anak selalu menjumlah ke baris induk.
     */
    private function barisPohon(Request $request, array $kubus, array $filter, string $lihat, string $anak, string $urut)
    {
        $state = $filter + array_filter([
            'lihat' => $request->has('lihat') ? $lihat : null,
            'urut' => $request->query('urut') === $urut ? $urut : null,
        ]);

        return view('admin.partials.baris-pohon', [
            'kubus' => $kubus,
            'state' => $state,
            'lihat' => $lihat,
            'level' => $anak,
            'rincian' => $this->agregat($kubus, $filter, $anak, $urut),
            'induk' => $this->agregat($kubus, $filter),
            'urutRincian' => $urut,
        ]);
    }

    /** Fakta dengan semua dimensinya di-join dan filter slice/dice diterapkan. */
    private function basis(array $kubus, array $filter): Builder
    {
        $q = DB::connection('dw')->table($kubus['tabel'] . ' as f');
        foreach ($kubus['join'] as $alias) {
            [$tabel, $kunci] = KubusDw::JOIN[$alias];
            $q->join("$tabel as $alias", "$alias.$kunci", '=', "f.$kunci");
        }
        foreach ($filter as $a => $v) {
            $q->whereRaw(KubusDw::ATRIBUT[$a][1] . ' = ?', [$v]);
        }

        return $q;
    }

    /** Nilai yang ada untuk satu atribut: [nilai => label], berurutan alami. */
    private function nilai(array $kubus, string $a, array $filter): array
    {
        [, $expr, , $label, $urut] = KubusDw::ATRIBUT[$a];

        return $this->basis($kubus, $filter)
            ->selectRaw("$expr AS nilai, " . ($label ?? $expr) . ' AS label, MIN(' . ($urut ?? $expr) . ') AS u')
            ->groupByRaw($expr . ($label ? ", $label" : ''))
            ->orderBy('u')->orderBy('nilai')
            ->get()
            ->mapWithKeys(fn ($r) => [(string) $r->nilai => (string) $r->label])
            ->all();
    }

    /**
     * Semua ukuran fakta, total (tanpa $per) atau dikelompokkan per atribut.
     * $urut: kunci ukuran (besar ke kecil) atau 'nama' (urutan alami atribut).
     */
    private function agregat(array $kubus, array $filter, ?string $per = null, string $urut = 'nama'): array|object
    {
        $q = $this->basis($kubus, $filter);
        $pilih = [];
        foreach ($kubus['ukuran'] as $k => [, $sql]) {
            $pilih[] = "$sql AS $k";
        }

        if (! $per) {
            return $q->selectRaw(implode(', ', $pilih))->first();
        }

        [, $expr, , $label, $u] = KubusDw::ATRIBUT[$per];
        $q->selectRaw("$expr AS nilai, " . ($label ?? $expr) . ' AS label, MIN(' . ($u ?? $expr) . ') AS u, ' . implode(', ', $pilih))
            ->groupByRaw($expr . ($label ? ", $label" : ''));
        $urut === 'nama' ? $q->orderBy('u')->orderBy('nilai') : $q->orderByDesc($urut)->orderBy('u');

        return $q->get()->all();
    }

    /** Tabel silang baris x kolom untuk satu ukuran: ['baris' => [nilai => label], 'kolom' => [...], 'sel' => [b][k] => n]. */
    private function silang(array $kubus, array $filter, string $baris, string $kolom, string $ukuran): array
    {
        [, $eb, , $lb, $ub] = KubusDw::ATRIBUT[$baris];
        [, $ek, , $lk, $uk] = KubusDw::ATRIBUT[$kolom];
        $sql = $kubus['ukuran'][$ukuran][1];

        $rows = $this->basis($kubus, $filter)
            ->selectRaw("$eb AS b, " . ($lb ?? $eb) . " AS bl, MIN(" . ($ub ?? $eb) . ") AS bu, $ek AS k, " . ($lk ?? $ek) . ' AS kl, MIN(' . ($uk ?? $ek) . ") AS ku, $sql AS n")
            ->groupByRaw("$eb, " . ($lb ? "$lb, " : '') . $ek . ($lk ? ", $lk" : ''))
            ->get();

        $hasil = ['baris' => [], 'kolom' => [], 'sel' => []];
        $ub = $uk = [];
        foreach ($rows as $r) {
            $hasil['baris'][(string) $r->b] = (string) $r->bl;
            $hasil['kolom'][(string) $r->k] = (string) $r->kl;
            $ub[(string) $r->b] = $r->bu;
            $uk[(string) $r->k] = $r->ku;
            $hasil['sel'][(string) $r->b][(string) $r->k] = $r->n === null ? null : (float) $r->n;
        }
        uksort($hasil['baris'], fn ($x, $y) => [$ub[$x], $x] <=> [$ub[$y], $y]);
        uksort($hasil['kolom'], fn ($x, $y) => [$uk[$x], $x] <=> [$uk[$y], $y]);

        // Total baris/kolom hanya masuk akal untuk ukuran SUM murni; persen, rata-rata, dan COUNT DISTINCT tidak bisa dijumlah.
        $hasil['bisaJumlah'] = str_starts_with($sql, 'SUM(') && ! str_contains($sql, '/');

        return $hasil;
    }
}
