@extends('layouts.admin')

@section('title', 'Ringkasan admin')

@section('content')
@php
    use App\Models\Pengguna;
    $maks = max(1, $peta->max(fn ($p) => max($p->diminta, $p->diklaim)));
    $angka = fn ($n) => number_format($n, 0, ',', '.');
@endphp
<div class="page-head workspace-intro">
    <div>
        <span class="eyebrow">RUANG ADMINISTRASI</span>
            <h1>Ringkasan sistem</h1>
        <p class="sub">Data dihitung langsung dari basis data setiap kali halaman dibuka.</p>
    </div>
</div>

<dl class="strip">
    <div><dt>Akun</dt><dd>{{ $angka($ringkasan['pengguna']) }}</dd></div>
    <div><dt>Sertifikat di antrean</dt><dd @class(['perlu' => $ringkasan['antrean']])>{{ $angka($ringkasan['antrean']) }}</dd></div>
    <div><dt>Lowongan tayang</dt><dd>{{ $angka($ringkasan['lowongan']) }}</dd></div>
    <div><dt>Lamaran</dt><dd>{{ $angka($ringkasan['lamaran']) }}</dd></div>
</dl>

@if ($sinkron)
<div class="panel" style="margin-bottom:24px">
    <div class="panel-head">
        <div>
            <h2>Sinkron dengan data warehouse</h2>
            <p class="small muted" style="margin:4px 0 0">
                Halaman Analitik membaca sibuker_dw, yang diisi job ETL per kuartal.
                @if ($sinkron['sampai'])
                    Periode terakhir yang dimuat berakhir {{ \Illuminate\Support\Carbon::parse($sinkron['sampai'])->translatedFormat('j F Y') }}
                    ({{ $angka($sinkron['dw_lamaran']) }} lamaran).
                @endif
                @if ($sinkron['tertunda'] > 0)
                    {{ $angka($sinkron['tertunda']) }} lamaran sesudahnya baru masuk ke Analitik setelah ETL periode berikutnya dijalankan.
                @endif
            </p>
            <p class="small muted" style="margin:4px 0 0">
                @if ($etl['kendala'])
                    Tombol ETL nonaktif: {{ $etl['kendala'] }}
                @else
                    Periode ETL berikutnya: {{ $etl['periode']['awal']->translatedFormat('j M Y') }} s.d. {{ $etl['periode']['akhir']->translatedFormat('j M Y') }}
                    (job_etl_sibuker.kjb lewat Kitchen).
                @endif
            </p>
        </div>
        <div style="display:flex; align-items:center; gap:12px; flex-shrink:0">
            <a href="{{ route('admin.analitik') }}">Buka analitik</a>
            <form method="POST" action="{{ route('admin.etl') }}" onsubmit="var b=this.querySelector('button'); b.disabled=true; b.textContent='Menjalankan ETL...';">
                @csrf
                <button type="submit" class="btn btn-primary" @disabled($etl['kendala'])>Jalankan ETL</button>
            </form>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Kuartal {{ $sinkron['tahun'] }}</th>
                    <th class="kanan">Lamaran di aplikasi</th><th class="kanan">Lamaran di warehouse</th>
                    <th class="kanan">Verifikasi di aplikasi</th><th class="kanan">Verifikasi di warehouse</th>
                    <th>Status ETL</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($sinkron['baris'] as $b)
                <tr>
                    <td class="utama">{{ $b->kuartal }}</td>
                    <td class="kanan">{{ $angka($b->lamaran) }}</td>
                    <td class="kanan">{{ $b->status === 'belum' ? '–' : $angka($b->dw_lamaran) }}</td>
                    <td class="kanan">{{ $angka($b->verifikasi) }}</td>
                    <td class="kanan">{{ $b->status === 'belum' ? '–' : $angka($b->dw_verifikasi) }}</td>
                    <td>
                        @switch($b->status)
                            @case('cocok')<span class="pill t-green">Sudah dimuat, cocok</span>@break
                            @case('belum')<span class="pill t-amber">Belum di-ETL</span>@break
                            @default<span class="pill t-rose">Ada selisih</span>
                        @endswitch
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="cols cols-side">
    <div class="panel">
        <div class="panel-head">
            <h2>Kebutuhan dan ketersediaan keahlian</h2>
            <div class="row small muted" style="gap:14px">
                <span class="row" style="gap:6px"><span style="width:10px;height:10px;background:var(--rose);display:inline-block"></span>diminta lowongan</span>
                <span class="row" style="gap:6px"><span style="width:10px;height:10px;background:#c9ccd8;display:inline-block"></span>diklaim</span>
                <span class="row" style="gap:6px"><span style="width:10px;height:10px;background:var(--centang);display:inline-block"></span>terverifikasi</span>
            </div>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Keahlian</th><th style="width:48%"></th><th class="kanan">Diminta</th><th class="kanan">Diklaim</th><th class="kanan">Terverifikasi</th></tr></thead>
                <tbody>
                @foreach ($peta as $p)
                    <tr>
                        <td class="utama">{{ $p->nama }} @unless ($p->aktif)<span class="pill">nonaktif</span>@endunless</td>
                        <td>
                            <div style="display:grid;gap:3px">
                                <span style="height:5px;width:{{ $p->diminta / $maks * 100 }}%;background:var(--rose);min-width:{{ $p->diminta ? 2 : 0 }}px"></span>
                                <span style="height:5px;width:{{ $p->diklaim / $maks * 100 }}%;background:#c9ccd8;position:relative;min-width:{{ $p->diklaim ? 2 : 0 }}px">
                                    <span style="position:absolute;inset:0 auto 0 0;width:{{ $p->diklaim ? $p->terverifikasi / $p->diklaim * 100 : 0 }}%;background:var(--centang)"></span>
                                </span>
                            </div>
                        </td>
                        <td class="kanan">{{ $angka($p->diminta) }}</td>
                        <td class="kanan">{{ $angka($p->diklaim) }}</td>
                        <td class="kanan">{{ $angka($p->terverifikasi) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <aside class="panel">
        <div class="panel-head"><h2>Akun terbaru</h2><a href="{{ route('admin.pengguna.index') }}">Semua akun</a></div>
        <ul class="list">
            @foreach ($penggunaBaru as $u)
                <li>
                    @include('partials.avatar', ['orang' => $u])
                    <div class="isi">
                        <a href="{{ route('admin.pengguna.edit', $u) }}" class="judul">{{ $u->nama }}</a>
                        <div class="ket">{{ collect($u->daftarPeran())->map(fn ($r) => Pengguna::PERAN[$r])->join(', ') ?: 'Tanpa peran' }}</div>
                    </div>
                    @include('partials.status', ['status' => $u->status_akun])
                </li>
            @endforeach
        </ul>
    </aside>
</div>
@endsection
