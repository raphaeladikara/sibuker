<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * Halaman analitik membaca sibuker_dw lewat koneksi "dw". Test ini hanya membaca warehouse,
 * tidak pernah menulis, dan dilewati kalau sibuker_dw belum ada di server MySQL.
 */
class AnalitikTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        try {
            DB::connection('dw')->table('fakta_lamaran')->limit(1)->get();
        } catch (Throwable) {
            $this->markTestSkipped('sibuker_dw belum tersedia.');
        }
    }

    private function admin(): Pengguna
    {
        return Pengguna::where('email', 'admin@sibuker.test')->firstOrFail();
    }

    public function test_hanya_admin_yang_bisa_membuka(): void
    {
        $this->get('/admin/analitik')->assertRedirect('/masuk');
        $this->actingAs(Pengguna::where('email', 'dimas@mail.test')->firstOrFail());
        $this->get('/admin/analitik')->assertForbidden();
    }

    public function test_angka_sama_dengan_query_langsung_ke_warehouse(): void
    {
        $dw = DB::connection('dw');
        $total = (int) $dw->table('fakta_lamaran')->sum('jumlah_lamaran');
        $perKuartal = fn (string $k) => (int) $dw->table('fakta_lamaran as f')->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')
            ->where('w.kuartal', $k)->sum('f.jumlah_lamaran');
        $q1 = $perKuartal('Q1');
        $q2 = $perKuartal('Q2');

        $this->actingAs($this->admin());

        $semua = $this->get('/admin/analitik')->assertOk();
        $this->assertSame($total, $semua->viewData('kpi')['lamaran']);

        // slice: hanya Q2, dan pembandingnya kuartal sebelumnya
        $slice = $this->get('/admin/analitik?kuartal=Q2')->assertOk();
        $this->assertSame($q2, $slice->viewData('kpi')['lamaran']);
        $this->assertSame('Q1', $slice->viewData('sebelum'));
        $this->assertSame($q1, $slice->viewData('kpiSebelum')['lamaran']);
    }

    public function test_drill_down_bulan_menjumlah_ke_kuartal(): void
    {
        $this->actingAs($this->admin());

        $kuartal = collect($this->get('/admin/analitik?tingkat=kuartal')->viewData('tren'))->pluck('n', 'label');
        $bulanQ1 = collect($this->get('/admin/analitik?tingkat=bulan&kuartal=Q1')->viewData('tren'));

        $this->assertSame(['Januari', 'Februari', 'Maret'], $bulanQ1->pluck('label')->all());
        $this->assertEquals($kuartal['Q1'], $bulanQ1->sum('n'));
    }

    public function test_dice_dan_filter_tidak_dikenal_diabaikan(): void
    {
        $this->actingAs($this->admin());

        $dice = $this->get('/admin/analitik?kuartal=Q2&wilayah=Surabaya&bidang=Data%20Analyst')->assertOk();
        $silang = $dice->viewData('silang');
        $this->assertSame($silang['Data Analyst']['Surabaya'], $dice->viewData('kpi')['lamaran']);

        // nilai di luar dimensi tidak boleh ikut ke query
        $asal = $this->get("/admin/analitik?kuartal=Q9&wilayah=' OR 1=1 --&tingkat=menit")->assertOk();
        $this->assertSame(['kuartal' => null, 'wilayah' => null, 'bidang' => null], $asal->viewData('filter'));
        $this->assertSame('kuartal', $asal->viewData('tingkat'));
    }

    public function test_halaman_per_fakta_terbuka_dan_hanya_untuk_admin(): void
    {
        foreach (['lamaran', 'kebutuhan', 'verifikasi'] as $f) {
            $this->get("/admin/analitik/$f")->assertRedirect('/masuk');
        }
        $this->actingAs(Pengguna::where('email', 'dimas@mail.test')->firstOrFail());
        $this->get('/admin/analitik/lamaran')->assertForbidden();

        $this->actingAs($this->admin());
        foreach (['lamaran', 'kebutuhan', 'verifikasi'] as $f) {
            $this->get("/admin/analitik/$f")->assertOk()->assertSee('data-pohon-tabel', false);
        }
    }

    public function test_drill_down_lokasi_menjumlah_ke_level_atas(): void
    {
        $this->actingAs($this->admin());

        // Level pertama hierarki lokasi = provinsi; klik DKI Jakarta turun ke wilayah, lalu ke lokasi.
        $provinsi = $this->get('/admin/analitik/lamaran?lihat=lokasi')->assertOk();
        $this->assertSame('provinsi', $provinsi->viewData('level'));
        $dki = collect($provinsi->viewData('rincian'))->firstWhere('nilai', 'DKI Jakarta');

        $wilayah = $this->get('/admin/analitik/lamaran?lihat=lokasi&provinsi=DKI%20Jakarta');
        $this->assertSame('wilayah', $wilayah->viewData('level'));
        $this->assertEquals($dki->lamaran, collect($wilayah->viewData('rincian'))->sum('lamaran'));

        $lokasi = $this->get('/admin/analitik/lamaran?lihat=lokasi&provinsi=DKI%20Jakarta&wilayah=Jakarta');
        $this->assertSame('lokasi', $lokasi->viewData('level'));
        $this->assertEquals($dki->lamaran, collect($lokasi->viewData('rincian'))->sum('lamaran'));

        // Filter bulan langsung membuat hierarki waktu turun ke tanggal, bukan kembali ke tahun.
        $this->assertSame('tanggal', $this->get('/admin/analitik/lamaran?lihat=waktu&bulan=3')->viewData('level'));
    }

    public function test_baris_anak_pohon_menjumlah_ke_induk(): void
    {
        $this->actingAs($this->admin());

        $dki = collect($this->get('/admin/analitik/lamaran?lihat=lokasi')->viewData('rincian'))->firstWhere('nilai', 'DKI Jakarta');

        // Tombol panah DKI Jakarta memuat wilayah di bawahnya sebagai potongan <tr>, bukan halaman penuh.
        $anak = $this->get('/admin/analitik/lamaran?lihat=lokasi&provinsi=DKI%20Jakarta&anak=wilayah')->assertOk();
        $this->assertSame('wilayah', $anak->viewData('level'));
        $this->assertEquals($dki->lamaran, collect($anak->viewData('rincian'))->sum('lamaran'));
        $this->assertStringStartsNotWith('<!DOCTYPE', ltrim($anak->getContent()));
        $anak->assertSee('data-d="1"', false)->assertSee('anak=lokasi', false);

        // Level di luar hierarki yang dilihat diabaikan, jadi kembali ke halaman penuh.
        $this->get('/admin/analitik/lamaran?lihat=lokasi&anak=keahlian')->assertOk()->assertSee('<!DOCTYPE', false);
    }

    public function test_filter_per_fakta_sama_dengan_query_langsung(): void
    {
        $dw = DB::connection('dw');
        $blk = (int) $dw->table('fakta_verifikasi as f')->join('dim_verifikator as v', 'v.verifikator_key', '=', 'f.verifikator_key')
            ->where('v.instansi', 'BLK Surabaya')->sum('f.jumlah_verifikasi');

        $this->actingAs($this->admin());
        $res = $this->get('/admin/analitik/verifikasi?instansi=BLK%20Surabaya')->assertOk();
        $this->assertEquals($blk, $res->viewData('total')->verifikasi);

        // Nilai dan nama parameter di luar kubus diabaikan.
        $asal = $this->get("/admin/analitik/lamaran?wilayah=' OR 1=1 --&urut=x&baris=x;drop&lihat=zz")->assertOk();
        $this->assertSame([], $asal->viewData('filter'));
        $this->assertSame('provinsi', $asal->viewData('level'));
    }

    public function test_perlu_perhatian_dihitung_dari_warehouse(): void
    {
        $this->actingAs($this->admin());

        $judul = collect($this->get('/admin/analitik?kuartal=Q2')->assertOk()->viewData('perlu'))->pluck('judul');
        // Kenaikan terbesar Q1 ke Q2 ada di Data Analyst untuk lowongan remote (75 menjadi 193).
        $this->assertContains('Data Analyst (Remote) naik paling cepat', $judul);
        $this->assertContains('Verifikasi makin lambat', $judul);

        // Keahlian yang seri di posisi teratas disebut semuanya, bukan hanya yang pertama.
        $dice = collect($this->get('/admin/analitik?kuartal=Q2&wilayah=Remote&bidang=Data%20Analyst')->viewData('perlu'))->pluck('judul');
        $this->assertContains('Python, SQL dan Visualisasi Data paling banyak diminta', $dice);
    }

    public function test_temuan_kenaikan_ikut_filter_wilayah_dan_bidang(): void
    {
        $this->actingAs($this->admin());
        $naik = fn (string $q) => collect($this->get("/admin/analitik?$q")->assertOk()->viewData('perlu'))
            ->pluck('judul')->filter(fn ($j) => str_contains($j, ' naik'))->values()->all();

        $this->assertSame(['Data Analyst (Surabaya) naik paling cepat'], $naik('kuartal=Q2&wilayah=Surabaya'));
        $this->assertSame(['Data Analyst (Surabaya) naik'], $naik('kuartal=Q2&wilayah=Surabaya&bidang=Data%20Analyst'));
        // Q3 ke Q4 turun dari 27 ke 0, jadi tidak ada temuan kenaikan.
        $this->assertSame([], $naik('wilayah=Surabaya&bidang=Data%20Analyst'));
    }
}
