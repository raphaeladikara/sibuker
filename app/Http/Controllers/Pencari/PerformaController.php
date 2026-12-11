<?php

namespace App\Http\Controllers\Pencari;

use App\Http\Controllers\Concerns\AksesProfil;
use App\Http\Controllers\Controller;
use App\Support\Performa;
use Illuminate\Http\Request;

class PerformaController extends Controller
{
    use AksesProfil;

    // GET /pencari/performa?rentang=6bulan|semua
    // baca: lamaran, tahap_seleksi, syarat_keahlian, keahlian, klaim_keahlian, v_status_keahlian
    public function index(Request $request)
    {
        $id = $this->pencari()->id;
        $rentang = $request->query('rentang') === '6bulan' ? '6bulan' : 'semua';
        // Enam bulan kalender: bulan berjalan ditambah lima bulan sebelumnya.
        $sejak = $rentang === '6bulan' ? now()->startOfMonth()->subMonths(5) : null;

        $kpi = Performa::kpi($id, $sejak);

        return view('pencari.performa', [
            'rentang' => $rentang,
            // Dipakai untuk membedakan "belum pernah melamar" dari "tidak ada di rentang ini".
            'pernahMelamar' => $this->pencari()->lamaran()->exists(),
            'kpi' => $kpi,
            'funnel' => Performa::funnel($id, $sejak),
            'tren' => Performa::tren($id, $sejak),
            'skor' => collect(Performa::skor($id, $sejak))->keyBy('kelompok'),
            'tahap' => Performa::tahap($id, $sejak),
            'kesenjangan' => Performa::kesenjangan($id, $sejak),
        ]);
    }
}
