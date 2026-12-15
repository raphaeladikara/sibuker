<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\EtlPentaho;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tombol "Jalankan ETL" di Ringkasan sistem. Kitchen tidak benar-benar dijalankan (Process::fake),
 * jadi test ini tidak pernah menulis ke sibuker_dw.
 */
class EtlTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-16 09:00:00');

        // Berkas palsu supaya EtlPentaho::kendala() lolos di laptop mana pun.
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'etl-test-' . uniqid();
        mkdir($this->dir . '/jdk/bin', 0777, true);
        foreach (['Kitchen.bat', 'jdk/bin/java.exe', 'job_etl_sibuker.kjb'] as $f) {
            touch($this->dir . '/' . $f);
        }
        config(['services.pentaho' => [
            'kitchen' => $this->dir . DIRECTORY_SEPARATOR . 'Kitchen.bat',
            'java_home' => $this->dir . DIRECTORY_SEPARATOR . 'jdk',
            'job' => $this->dir . DIRECTORY_SEPARATOR . 'job_etl_sibuker.kjb',
        ]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function akun(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    public function test_hanya_admin_yang_bisa_menjalankan(): void
    {
        Process::fake();
        $this->post('/admin/etl')->assertRedirect('/masuk');
        $this->actingAs($this->akun('dimas@mail.test'))->post('/admin/etl')->assertForbidden();
        Process::assertNothingRan();
    }

    public function test_periode_mengulang_hari_batch_terakhir(): void
    {
        // Batch dari tombol berakhir 10 Des: hari itu mungkin belum lengkap, jadi dimuat lagi.
        Storage::put(EtlPentaho::FILE_TERAKHIR, '2026-12-10');
        $p = EtlPentaho::periode();
        $this->assertSame('2026-12-10', $p['awal']->toDateString());
        $this->assertSame('2026-12-16', $p['akhir']->toDateString());

        // Sudah dijalankan hari ini: hanya hari ini yang dimuat ulang.
        Storage::put(EtlPentaho::FILE_TERAKHIR, '2026-12-16');
        $this->assertSame('2026-12-16', EtlPentaho::periode()['awal']->toDateString());
    }

    public function test_tanpa_riwayat_tombol_mulai_setelah_akhir_bulan_fakta_terbaru(): void
    {
        try {
            $maks = \Illuminate\Support\Facades\DB::connection('dw')->table('fakta_lamaran as f')
                ->join('dim_waktu as w', 'w.waktu_key', '=', 'f.waktu_key')->max('w.tanggal');
        } catch (\Throwable) {
            $this->markTestSkipped('sibuker_dw belum tersedia.');
        }
        $this->assertNotNull($maks);
        $this->assertSame(Carbon::parse($maks)->endOfMonth()->addDay()->toDateString(), EtlPentaho::mulaiBerikutnya()->toDateString());
    }

    public function test_menjalankan_kitchen_dengan_parameter_periode(): void
    {
        Storage::put(EtlPentaho::FILE_TERAKHIR, '2026-12-01');
        Process::fake(['*' => Process::result(
            "2026/12/16 09:00:05 - fakta_lamaran.0 - Finished processing (I=2335, O=1, R=2335, W=2335, U=0, E=0)\n"
            . "2026/12/16 09:00:06 - fakta_verifikasi.0 - Finished processing (I=0, O=0, R=0, W=0, U=0, E=0)\n"
            . "2026/12/16 09:00:06 - job_etl_sibuker - Finished job entry [Selesai] (result=[true])\n"
        )]);

        $this->actingAs($this->akun('admin@sibuker.test'))
            ->from('/admin/dashboard')->post('/admin/etl')
            ->assertRedirect('/admin/dashboard')
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'selesai'));

        Process::assertRan(fn ($p) => in_array('/param:TGL_AWAL=2026-12-01', $p->command, true)
            && in_array('/param:TGL_AKHIR=2026-12-16', $p->command, true)
            && $p->environment['PENTAHO_JAVA_HOME'] === config('services.pentaho.java_home'));
        $this->assertSame('2026-12-16', Storage::get(EtlPentaho::FILE_TERAKHIR));
    }

    public function test_kitchen_gagal_tidak_memajukan_periode(): void
    {
        Storage::put(EtlPentaho::FILE_TERAKHIR, '2026-12-01');
        Process::fake(['*' => Process::result(
            errorOutput: "2026/12/16 09:00:05 - dim_waktu - ERROR (version 5.0.1) : Communications link failure\n",
            exitCode: 1,
        )]);

        $this->actingAs($this->akun('admin@sibuker.test'))
            ->from('/admin/dashboard')->post('/admin/etl')
            ->assertSessionHas('error', fn ($pesan) => str_contains($pesan, 'Communications link failure'));

        $this->assertSame('2026-12-01', Storage::get(EtlPentaho::FILE_TERAKHIR));
    }

    public function test_dashboard_tetap_terbuka(): void
    {
        Storage::put(EtlPentaho::FILE_TERAKHIR, '2026-12-01');
        $this->actingAs($this->akun('admin@sibuker.test'))->get('/admin/dashboard')->assertOk();
    }
}
