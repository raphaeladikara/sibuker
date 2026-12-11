@extends('layouts.app')

@section('title', 'Performa')

@section('content')
@php
    use App\Support\Format;

    $angka = fn ($n, $d = 0) => $n === null ? '–' : number_format($n, $d, ',', '.');
    $persen = fn ($n) => $n === null ? '–' : number_format($n, 0, ',', '.') . '%';
    $bagi = fn ($a, $b) => $b ? $a / $b * 100 : null;
    $namaBulan = fn ($ym) => explode(' ', Format::tanggal($ym . '-01'), 2)[1];
@endphp

<div class="page-head">
    <div>
        <h1>Performa Pelamar</h1>
        <p class="sub">Ringkasan hasil lamaranmu. Lamaran yang kamu tarik tidak ikut dihitung dalam persentase.</p>
    </div>
    @if ($pernahMelamar)
        <nav class="page-actions" aria-label="Rentang waktu">
            @foreach (['6bulan' => '6 bulan terakhir', 'semua' => 'Semua'] as $nilai => $label)
                <a href="{{ route('pencari.performa', ['rentang' => $nilai]) }}" @class(['btn', 'btn-sm', 'btn-primary' => $rentang === $nilai, 'btn-line' => $rentang !== $nilai]) @if ($rentang === $nilai) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
</div>

@if (! $pernahMelamar || ! $kpi->total)
    <div class="panel empty">
        <i class="bi bi-bar-chart-line" aria-hidden="true"></i>
        <p>{{ $pernahMelamar ? 'Tidak ada lamaran dalam 6 bulan terakhir. Pilih "Semua" untuk melihat riwayat lama.' : 'Kamu belum melamar lowongan apa pun, jadi belum ada performa yang bisa dihitung.' }}</p>
        <a href="{{ route('pencari.lowongan.index') }}" class="btn btn-primary btn-sm">Cari lowongan</a>
    </div>
@else
    <dl class="kpi-grid">
        <div>
            <dt><i class="bi bi-send" aria-hidden="true"></i> Total lamaran</dt>
            <dd>{{ $angka($kpi->total) }}</dd>
            <dd class="ket">{{ $kpi->ditarik ? 'termasuk ' . $kpi->ditarik . ' yang ditarik' : 'tidak ada yang ditarik' }}</dd>
        </div>
        <div>
            <dt><i class="bi bi-reply" aria-hidden="true"></i> Tingkat respons</dt>
            <dd>{{ $persen($kpi->tingkat_respons) }}</dd>
            <dd class="ket">{{ $kpi->direspons }} dari {{ $kpi->penyebut }} lamaran direspons</dd>
        </div>
        <div>
            <dt><i class="bi bi-person-check" aria-hidden="true"></i> Tingkat diterima</dt>
            <dd>{{ $persen($kpi->tingkat_diterima) }}</dd>
            <dd class="ket">{{ $kpi->diterima }} dari {{ $kpi->penyebut }} lamaran diterima</dd>
        </div>
        <div>
            <dt><i class="bi bi-hourglass-split" aria-hidden="true"></i> Rata-rata waktu sampai status berubah</dt>
            <dd>{{ $angka($kpi->rata_hari, 1) }}@if ($kpi->rata_hari !== null) <small>hari</small>@endif</dd>
            <dd class="ket">dari melamar sampai perubahan status terakhir</dd>
        </div>
    </dl>

    <div class="cols cols-half">
        {{-- A. Funnel --}}
        <section class="panel">
            <div class="panel-head"><h2>Perjalanan lamaran</h2></div>
            <div class="panel-body">
                @foreach ($funnel as $label => $n)
                    <div class="gbar">
                        <span>{{ $label }}</span>
                        <span class="gbar-t" aria-hidden="true"><i style="width: {{ $bagi($n, $funnel['Dikirim']) ?? 0 }}%"></i></span>
                        <b>{{ $n }} <small>{{ $persen($bagi($n, $funnel['Dikirim'])) }}</small></b>
                    </div>
                @endforeach
                <p class="muted small gcatatan">Persentase dihitung dari lamaran yang dikirim.</p>
            </div>
        </section>

        {{-- B. Tren per bulan --}}
        <section class="panel">
            <div class="panel-head">
                <h2>Hasil per bulan melamar</h2>
                <span class="glegenda"><span class="c-terima">Diterima</span><span class="c-tolak">Ditolak</span><span class="c-jalan">Berjalan</span></span>
            </div>
            <div class="panel-body">
                @php $maksTren = max(1, collect($tren)->max(fn ($t) => $t->diterima + $t->ditolak + $t->berjalan)); @endphp
                @forelse ($tren as $t)
                    <div class="gbar">
                        <span>{{ $namaBulan($t->bulan) }}</span>
                        <span class="gbar-t gtumpuk" role="img" aria-label="{{ (int) $t->diterima }} diterima, {{ (int) $t->ditolak }} ditolak, {{ (int) $t->berjalan }} berjalan">
                            @foreach (['c-terima' => $t->diterima, 'c-tolak' => $t->ditolak, 'c-jalan' => $t->berjalan] as $kelas => $n)
                                @if ($n)<i class="{{ $kelas }}" style="width: {{ $n / $maksTren * 100 }}%" title="{{ (int) $n }}">{{ (int) $n }}</i>@endif
                            @endforeach
                        </span>
                        <b>{{ $t->diterima + $t->ditolak + $t->berjalan }}</b>
                    </div>
                @empty
                    <p class="muted">Semua lamaran di rentang ini sudah kamu tarik.</p>
                @endforelse
            </div>
        </section>

        {{-- C. Skor kecocokan vs hasil --}}
        <section class="panel">
            <div class="panel-head"><h2>Skor kecocokan dan hasil</h2></div>
            @if ($skor->isEmpty())
                <div class="panel-body muted">Belum ada lamaran dengan skor kecocokan.</div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Skor</th><th class="kanan">Lamaran</th><th class="kanan">Diterima</th><th class="kanan">% diterima</th></tr></thead>
                        <tbody>
                        @foreach ([1 => '<50', 2 => '50–74', 3 => '≥75'] as $kelompok => $label)
                            @php $s = $skor->get($kelompok); @endphp
                            <tr>
                                <td>{{ $label }}</td>
                                <td class="kanan">{{ $s->jumlah ?? 0 }}</td>
                                <td class="kanan">{{ (int) ($s->diterima ?? 0) }}</td>
                                <td class="kanan">{{ $persen($bagi($s->diterima ?? 0, $s->jumlah ?? 0)) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- D. Hasil per tahap seleksi --}}
        <section class="panel">
            <div class="panel-head"><h2>Hasil per tahap seleksi</h2></div>
            @if (empty($tahap))
                <div class="panel-body muted">Belum ada lamaran yang masuk tahap seleksi.</div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Tahap</th><th class="kanan">Lulus</th><th class="kanan">Tidak lulus</th><th class="kanan">Proses</th></tr></thead>
                        <tbody>
                        @foreach ($tahap as $t)
                            <tr>
                                <td>{{ $t->nama_tahap }}</td>
                                <td class="kanan">{{ (int) $t->lulus }}</td>
                                <td class="kanan">{{ (int) $t->tidak_lulus }}</td>
                                <td class="kanan">{{ (int) $t->proses }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    {{-- E. Kesenjangan keahlian --}}
    <section class="panel gpanel-bawah">
        <div class="panel-head"><h2>Keahlian yang perlu kamu lengkapi</h2></div>
        @if (empty($kesenjangan))
            <div class="panel-body muted">Semua keahlian yang diminta lowongan lamaranmu sudah terverifikasi.</div>
        @else
            <ul class="list">
                @foreach ($kesenjangan as $g)
                    @php
                        [$ket, $tujuan, $tombol] = match (true) {
                            $g->klaim_id === null => ['belum dicantumkan di profil', route('pencari.keahlian.create'), 'Tambah keahlian'],
                            ! $g->klaim_aktif => ['dinonaktifkan di profil', route('pencari.keahlian.edit', $g->klaim_id), 'Aktifkan'],
                            default => ['belum terverifikasi', route('pencari.sertifikat.create'), 'Unggah sertifikat'],
                        };
                    @endphp
                    <li>
                        <div class="isi">
                            <div class="judul">{{ $g->nama }}</div>
                            <div class="ket">Diminta {{ $g->diminta }} lowongan yang kamu lamar · {{ $ket }}</div>
                        </div>
                        <a href="{{ $tujuan }}" class="btn btn-line btn-sm">{{ $tombol }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
@endsection
