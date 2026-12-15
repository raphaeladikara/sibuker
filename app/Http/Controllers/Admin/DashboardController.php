<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bukti;
use App\Models\Keahlian;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Throwable;

class DashboardController extends Controller
{
    // GET /admin/dashboard -> baca: COUNT dari pengguna, bukti, lowongan, lamaran;
    // kebutuhan vs ketersediaan: syarat_keahlian vs v_status_keahlian per keahlian
    public function index()
    {
        $ringkasan = [
            'pengguna' => Pengguna::count(),
            'antrean' => Bukti::dalamAntrean()->count(),
            'lowongan' => Lowongan::dipublikasikan()->count(),
            'lamaran' => Lamaran::count(),
        ];

        $terverifikasi = DB::table('v_status_keahlian')
            ->where('terverifikasi', 1)
            ->selectRaw('keahlian_id, COUNT(*) AS jumlah')
            ->groupBy('keahlian_id')
            ->pluck('jumlah', 'keahlian_id');

        $peta = Keahlian::withCount(['syarat', 'klaim' => fn ($q) => $q->where('aktif', true)])
            ->orderBy('nama')
            ->get()
            ->map(fn ($k) => (object) [
                'nama' => $k->nama,
                'aktif' => $k->aktif,
                'diminta' => $k->syarat_count,
                'diklaim' => $k->klaim_count,
                'terverifikasi' => (int) ($terverifikasi[$k->id] ?? 0),
            ]);

        $penggunaBaru = Pengguna::with(['pencariKerja', 'perusahaan', 'verifikator'])->latest('dibuat_pada')->take(6)->get();
        $sinkron = $this->sinkron();

        return view('admin.dashboard', compact('ringkasan', 'peta', 'penggunaBaru', 'sinkron'));
    }

    /**
     * Lamaran dan verifikasi per kuartal: basis data aplikasi vs sibuker_dw.
     * Warehouse dimuat per periode oleh job ETL, jadi kuartal yang belum di-ETL hanya ada di aplikasi.
     * Tanggal dan filter yang dipakai sama dengan ETL: lamaran.dilamar_pada, verifikasi.diverifikasi_pada,
     * dan lamaran di lowongan demo berkode RIW- tidak dihitung karena ETL juga tidak memuatnya.
     */
    private function sinkron(): ?array
    {
        $tahun = (int) (DB::table('lamaran')->max(DB::raw('YEAR(dilamar_pada)')) ?? date('Y'));

        $lamaran = DB::table('lamaran as la')->join('lowongan as lo', 'lo.id', '=', 'la.lowongan_id')
            ->where('lo.kode', 'not like', 'RIW-%')->whereYear('la.dilamar_pada', $tahun)
            ->selectRaw('QUARTER(la.dilamar_pada) AS q, COUNT(*) AS n')->groupBy('q')->pluck('n', 'q');
        $verifikasi = DB::table('verifikasi')->where('keputusan', '<>', 'menunggu')->whereYear('diverifikasi_pada', $tahun)
            ->selectRaw('QUARTER(diverifikasi_pada) AS q, COUNT(*) AS n')->groupBy('q')->pluck('n', 'q');

        try {
            $dw = DB::connection('dw');
            $perKuartal = fn (string $fakta, string $ukuran) => $dw->table("$fakta as f")
                ->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->where('w.tahun', $tahun)
                ->selectRaw("w.kuartal AS q, SUM(f.$ukuran) AS n")->groupBy('w.kuartal')->pluck('n', 'q');
            $dwLamaran = $perKuartal('fakta_lamaran', 'jumlah_lamaran');
            $dwVerifikasi = $perKuartal('fakta_verifikasi', 'jumlah_verifikasi');
            $sampai = $dw->table('fakta_lamaran as f')->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->max('w.tanggal');
        } catch (Throwable) {
            return null;
        }

        $baris = [];
        foreach ([1, 2, 3, 4] as $q) {
            $b = (object) [
                'kuartal' => "Q$q",
                'lamaran' => (int) ($lamaran[$q] ?? 0),
                'dw_lamaran' => (int) ($dwLamaran["Q$q"] ?? 0),
                'verifikasi' => (int) ($verifikasi[$q] ?? 0),
                'dw_verifikasi' => (int) ($dwVerifikasi["Q$q"] ?? 0),
            ];
            if ($b->lamaran + $b->dw_lamaran + $b->verifikasi + $b->dw_verifikasi === 0) {
                continue;
            }
            $b->status = $b->dw_lamaran === 0 && $b->dw_verifikasi === 0 ? 'belum'
                : ($b->lamaran === $b->dw_lamaran && $b->verifikasi === $b->dw_verifikasi ? 'cocok' : 'selisih');
            $baris[] = $b;
        }

        $totalDw = array_sum(array_column($baris, 'dw_lamaran'));

        return [
            'tahun' => $tahun,
            'baris' => $baris,
            'sampai' => $sampai,
            'dw_lamaran' => $totalDw,
            'tertunda' => array_sum(array_column($baris, 'lamaran')) - $totalDw,
        ];
    }
}
