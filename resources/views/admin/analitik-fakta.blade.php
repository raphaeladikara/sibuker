{{-- Halaman jelajah satu tabel fakta sibuker_dw. Data dan aturan OLAP-nya ada di AnalitikFaktaController,
     definisi dimensi/ukuran di App\Support\KubusDw. --}}
@extends('layouts.panel')

@php
    use App\Support\KubusDw;

    $judul = $kubus['judul'];
@endphp

@section('title', "Analitik $judul")
@section('judul', $judul)

@if (isset($gagal))
    @section('subjudul', 'Data warehouse sibuker_dw belum bisa dibuka')
    @section('content')
        <div class="card">
            <div class="kosong">
                <i class="bi bi-database-x"></i>
                <b>sibuker_dw belum tersedia</b>
                <span>Jalankan start-dashboard.bat atau job ETL Pentaho, lalu muat ulang halaman ini.</span>
                <span class="faint">{{ \Illuminate\Support\Str::limit($gagal, 160) }}</span>
            </div>
        </div>
    @endsection
@else
@php
    $rute = 'admin.analitik.' . $kubus['kunci'];
    $atr = KubusDw::ATRIBUT;
    $uk = $kubus['ukuran'];
    $url = fn (array $ubah = []) => route($rute, array_filter(array_merge($state, $ubah), fn ($v) => $v !== null && $v !== ''));
    $fmt = fn ($v, $k) => KubusDw::format($v, $uk[$k][2]);
    $label = fn ($a, $v) => $pilihan[$a][(string) $v] ?? $v;
    // Hidden input untuk parameter yang harus ikut terbawa saat sebuah form dikirim.
    $tersembunyi = fn (array $kecuali) => collect($state)->except($kecuali)->map(fn ($v, $k) => '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">')->implode('');
    $ramp = ['#eef4fd', '#d9e7fb', '#c3d9f8', '#a9c4f7', '#8fb2f2', '#759fee', '#5b8ff0', '#3f7de6', '#2a6fd9', '#1b62c9', '#0a56b5', '#084a9b'];

    $hLihat = $kubus['hierarki'][$lihat];
    $levels = $hLihat[2];
    $posisi = array_search($level, $levels, true);
    $berikut = $levels[$posisi + 1] ?? null;
    $utama = $kubus['utama'];
    $bisaJumlah = fn ($k) => str_starts_with($uk[$k][1], 'SUM(') && ! str_contains($uk[$k][1], '/');

    // Atribut dikelompokkan per dimensi untuk panel filter.
    $grupFilter = [];
    foreach ($kubus['atribut'] as $a) {
        $grupFilter[$atr[$a][2] ? KubusDw::JOIN[$atr[$a][2]][2] : $judul][] = $a;
    }
@endphp

@section('aksi-atas')
    @if ($filter)<a class="ghost" href="{{ route($rute) }}"><i class="bi bi-arrow-counterclockwise"></i>Reset semua</a>@endif
@endsection

@section('content')
{{-- Panel filter: slice/dice di semua atribut dimensi --}}
<details class="card saring" @if ($filter) open @endif>
    <summary>
        <span class="tile info"><i class="bi bi-funnel"></i></span>
        <span class="t"><b>Filter</b></span>
        @if ($filter)<span class="jumlah-aktif">{{ count($filter) }} aktif</span>@endif
        <i class="bi bi-chevron-down buka"></i>
    </summary>
    <form class="filter saring-isi" method="GET" action="{{ route($rute) }}" aria-label="Filter {{ $judul }}">
        {!! $tersembunyi($kubus['atribut']) !!}
        @foreach ($grupFilter as $grup => $daftar)
            <fieldset>
                <legend>{{ $grup }}</legend>
                @foreach ($daftar as $a)
                    <label @class(['pilih', 'aktif' => isset($filter[$a])])>
                        <span>{{ $atr[$a][0] }}</span>
                        <select name="{{ $a }}">
                            <option value="">Semua</option>
                            @foreach ($pilihan[$a] as $v => $l)<option value="{{ $v }}" @selected(($filter[$a] ?? null) === (string) $v)>{{ $l }}</option>@endforeach
                        </select>
                    </label>
                @endforeach
            </fieldset>
        @endforeach
        <div class="saring-aksi">
            <button class="btn-terapkan" type="submit">Terapkan</button>
            @if ($filter)<a class="ghost" href="{{ route($rute, collect($state)->except($kubus['atribut'])->all()) }}"><i class="bi bi-x-lg"></i>Hapus filter</a>@endif
        </div>
    </form>
</details>

@if ($filter)
    <div class="aktif-bar" aria-label="Filter aktif">
        <span>Filter aktif</span>
        @foreach ($filter as $a => $v)
            <a class="chip" href="{{ $url([$a => null]) }}" title="Hapus filter {{ $atr[$a][0] }}"><em>{{ $atr[$a][0] }}</em> {{ $label($a, $v) }} <i class="bi bi-x"></i></a>
        @endforeach
    </div>
@endif

{{-- KPI --}}
<section class="grid {{ count($kubus['kpi']) === 3 ? 'k3' : 'k4' }} kpi-baris" aria-label="Ringkasan {{ $judul }}">
    @php $deret = array_slice($tren, -12); @endphp
    @foreach ($kubus['kpi'] as $kp)
        @php
            [$k, $ikon, $nada] = $kp;
            $jenis = $uk[$k][2];
            $v = $total->{$k};
            $satuan = match ($jenis) { 'persen' => '%', 'jam' => 'jam', default => $kp[5] ?? '' };
            $maksDeret = max(1e-9, collect($deret)->max(fn ($r) => (float) $r->{$k}));
        @endphp
        <div class="card kpi">
            <div class="kpi-h"><span>{{ $kp[4] ?? $uk[$k][0] }}</span></div>
            <div class="kpi-v">
                <span class="tile {{ $nada }}"><i class="bi {{ $ikon }}"></i></span>
                @if ($v === null)
                    <b>–</b>
                @else
                    <b>{{ number_format((float) $v, in_array($jenis, ['angka'], true) ? 0 : 1, ',', '.') }}@if ($satuan)<small>{{ $satuan }}</small>@endif</b>
                @endif
            </div>
            <div class="kpi-f">
                @if ($jenis === 'persen')
                    <span class="meter" aria-hidden="true"><i style="width: {{ min(100, max(0, (float) $v)) }}%"></i></span>
                @elseif (count($deret) > 1)
                    <span class="mini" aria-hidden="true">@foreach ($deret as $r)<i style="height: {{ max(8, (float) $r->{$k} / $maksDeret * 100) }}%"></i>@endforeach</span>
                @endif
            </div>
        </div>
    @endforeach
</section>

{{-- Jelajah: tabel pohon gaya JPivot. Tombol panah membuka level di bawah baris itu (drill-down),
     klik lagi untuk menutup (roll-up). Baris anak dimuat dari ?anak=<level> (AnalitikFaktaController). --}}
@php
    // Level di atas akar yang sudah dipilih lewat filter: akar pohon dimulai di bawahnya.
    $jalurAtas = array_intersect_key($filter, array_flip(array_slice($levels, 0, $posisi + 1)));
@endphp
<div class="card" id="jelajah">
    <div class="card-h">
        <div>
            <h2>Rincian {{ mb_strtolower($hLihat[0]) }}</h2>
        </div>
        <span class="sp"></span>
        @if ($berikut && $rincian)
            <div class="pohon-aksi">
                <button type="button" class="ghost" data-pohon="buka" title="Buka satu tingkat lagi di semua baris yang tampil"><i class="bi bi-arrows-expand"></i>Buka satu tingkat</button>
                <button type="button" class="ghost" data-pohon="tutup" title="Tutup semua kembali ke tingkat teratas"><i class="bi bi-arrows-collapse"></i>Tutup semua</button>
            </div>
        @endif
    </div>
    <nav class="seg wrap" aria-label="Pilih hierarki">
        @foreach ($kubus['hierarki'] as $h => [$hl, $hi, $hlv])
            <a href="{{ $url(['lihat' => $h, 'urut' => null]) }}#jelajah" @if ($lihat === $h) aria-current="true" @endif
               title="{{ collect($hlv)->map(fn ($a) => $atr[$a][0])->implode(' → ') }}"><i class="bi {{ $hi }}"></i>{{ $hl }}</a>
        @endforeach
    </nav>
    @if ($jalurAtas)
        <div class="cabang">
            <span><i class="bi bi-diagram-3"></i>Dimulai dari</span>
            @foreach ($jalurAtas as $a => $v)
                <a class="chip" href="{{ $url(array_fill_keys(array_slice($levels, array_search($a, $levels, true)), null)) }}#jelajah" title="Naik lagi ke atas {{ $label($a, $v) }}"><em>{{ $atr[$a][0] }}</em> {{ $label($a, $v) }} <i class="bi bi-x"></i></a>
            @endforeach
        </div>
    @endif

    @if (empty($rincian))
        <div class="kosong"><i class="bi bi-inbox"></i>Tidak ada data untuk filter ini.</div>
    @else
        @php $patokan = $urutRincian === 'nama' ? $utama : $urutRincian; @endphp
        <div class="tbl-wrap">
            <table class="tbl jelajah" data-pohon-tabel>
                <thead>
                    <tr>
                        <th><a class="urut" href="{{ $url(['urut' => 'nama']) }}#jelajah" @if ($urutRincian === 'nama') aria-current="true" @endif>{{ collect(array_slice($levels, $posisi))->map(fn ($a) => $atr[$a][0])->implode(' › ') }}</a></th>
                        <th class="bar-h">{{ $uk[$patokan][0] }}</th>
                        @foreach ($uk as $k => [$ul])
                            <th class="r"><a class="urut" href="{{ $url(['urut' => $k]) }}#jelajah" @if ($urutRincian === $k) aria-current="true" @endif title="Urutkan menurut {{ mb_strtolower($ul) }}">{{ $ul }}</a></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @include('admin.partials.baris-pohon', ['induk' => $total])
                </tbody>
                @if (count($rincian) > 1)
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            <td></td>
                            @foreach ($uk as $k => $_)<td class="r">{{ $fmt($total->{$k}, $k) }}</td>@endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    @endif

</div>

<section class="grid g-21">
    {{-- Tabel silang (pivot): baris x kolom, klik sel untuk dice --}}
    <div class="card" id="silang">
        <div class="card-h">
            <div>
                <h2>Pivot Table</h2>
            </div>
        </div>
        <form class="filter pivot" method="GET" action="{{ route($rute) }}#silang" aria-label="Atur pivot table">
            {!! $tersembunyi(['baris', 'kolom', 'ukuran']) !!}
            <label class="pilih"><span>Baris</span>
                <select name="baris">@foreach ($kubus['atribut'] as $a)<option value="{{ $a }}" @selected($baris === $a)>{{ $atr[$a][0] }}</option>@endforeach</select>
            </label>
            <label class="pilih"><span>Kolom</span>
                <select name="kolom">@foreach ($atributKolom as $a)<option value="{{ $a }}" @selected($kolom === $a)>{{ $atr[$a][0] }}</option>@endforeach</select>
            </label>
            <label class="pilih"><span>Metrik</span>
                <select name="ukuran">@foreach ($uk as $k => [$ul])<option value="{{ $k }}" @selected($ukuranSilang === $k)>{{ $ul }}</option>@endforeach</select>
            </label>
            <button class="btn-terapkan" type="submit">Terapkan</button>
        </form>

        @if (empty($silang['sel']))
            <div class="kosong"><i class="bi bi-grid-3x3"></i>Tidak ada data untuk filter ini.</div>
        @elseif ($baris === $kolom)
            <div class="kosong"><i class="bi bi-grid-3x3"></i>Pilih atribut yang berbeda untuk baris dan kolom.</div>
        @else
            @php
                $nilaiSel = collect($silang['sel'])->flatten()->filter(fn ($n) => $n !== null);
                $maksSel = max(0.0001, $nilaiSel->max());
                $jumlah = $silang['bisaJumlah'];
            @endphp
            <div class="tbl-wrap">
                <table class="tbl heat">
                    <thead><tr>
                        <th>{{ $atr[$baris][0] }} \ {{ $atr[$kolom][0] }}</th>
                        @foreach ($silang['kolom'] as $kv => $kl)<th class="r">{{ $kl }}</th>@endforeach
                        @if ($jumlah)<th class="r">Total</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach ($silang['baris'] as $bv => $bl)
                        <tr>
                            <th scope="row">{{ $bl }}</th>
                            @foreach ($silang['kolom'] as $kv => $kl)
                                @php
                                    $n = $silang['sel'][$bv][$kv] ?? null;
                                    $step = $n ? min(count($ramp) - 1, (int) round($n / $maksSel * (count($ramp) - 1))) : 0;
                                    $dipilih = ($filter[$baris] ?? null) === (string) $bv && ($filter[$kolom] ?? null) === (string) $kv;
                                @endphp
                                <td class="r">
                                    @if ($n === null)
                                        <span class="sel kosong-sel">–</span>
                                    @else
                                        <a href="{{ ($dipilih ? $url([$baris => null, $kolom => null]) : $url([$baris => $bv, $kolom => $kv])) }}#silang"
                                           @class(['sel', 'gelap' => $step >= 7, 'dipilih' => $dipilih]) style="background: {{ $ramp[$step] }}"
                                           data-tip="{{ $bl }} · {{ $kl }}|{{ $fmt($n, $ukuranSilang) }} {{ mb_strtolower($uk[$ukuranSilang][0]) }}|{{ $dipilih ? 'klik untuk hapus filter' : 'klik untuk memfilter' }}"
                                           aria-label="{{ $bl }}, {{ $kl }}: {{ $fmt($n, $ukuranSilang) }}">{{ $fmt($n, $ukuranSilang) }}</a>
                                    @endif
                                </td>
                            @endforeach
                            @if ($jumlah)<td class="r"><b>{{ $fmt(array_sum($silang['sel'][$bv] ?? []), $ukuranSilang) }}</b></td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                    @if ($jumlah)
                        <tfoot><tr>
                            <th scope="row">Total</th>
                            @foreach ($silang['kolom'] as $kv => $kl)<td class="r">{{ $fmt(collect($silang['sel'])->sum(fn ($r) => $r[$kv] ?? 0), $ukuranSilang) }}</td>@endforeach
                            <td class="r">{{ $fmt($nilaiSel->sum(), $ukuranSilang) }}</td>
                        </tr></tfoot>
                    @endif
                </table>
            </div>
            <div class="skala"><span>Rendah</span><i style="background: linear-gradient(90deg, {{ implode(', ', $ramp) }})"></i><span>Tinggi</span></div>
        @endif
    </div>

    {{-- Tren waktu --}}
    <div class="card" id="tren">
        <div class="card-h">
            <div>
                <h2>Tren {{ $levelTren === 'bulan' ? 'bulanan' : 'harian' }}</h2>
            </div>
        </div>
        <form class="filter pivot" method="GET" action="{{ route($rute) }}#tren" aria-label="Metrik tren">
            {!! $tersembunyi(['tu']) !!}
            <label class="pilih"><span>Metrik</span>
                <select name="tu">@foreach ($uk as $k => [$ul])<option value="{{ $k }}" @selected($ukuranTren === $k)>{{ $ul }}</option>@endforeach</select>
            </label>
            <button class="btn-terapkan" type="submit">Terapkan</button>
        </form>
        @if (empty($tren))
            <div class="kosong"><i class="bi bi-bar-chart"></i>Tidak ada data untuk filter ini.</div>
        @else
            @php
                $maksT = max(0.0001, collect($tren)->max(fn ($t) => (float) $t->{$ukuranTren}));
                $banyak = count($tren) > 8;
            @endphp
            <div @class(['batang', 'rapat' => $banyak]) style="--n: {{ count($tren) }}">
                <div class="sumbu" aria-hidden="true">
                    @foreach ([0, 0.5, 1] as $r)<span style="bottom: {{ $r * 100 }}%">{{ $fmt($maksT * $r, $ukuranTren) }}</span>@endforeach
                </div>
                @foreach ([0.5, 1] as $r)<div class="garis" style="bottom: calc(28px + (100% - 28px) * {{ $r }})"></div>@endforeach
                @foreach ($tren as $t)
                    @php
                        $v = (float) $t->{$ukuranTren};
                        $dipilih = ($filter[$levelTren] ?? null) === (string) $t->nilai;
                        $lbl = $levelTren === 'tanggal' ? strtok($t->label, ' ') : $t->label;
                    @endphp
                    <a @class(['kolom', 'sorot' => $dipilih || (! isset($filter[$levelTren]) && $loop->last)])
                       href="{{ ($dipilih ? $url([$levelTren => null]) : $url([$levelTren => $t->nilai])) }}#tren"
                       data-tip="{{ $t->label }}|{{ $fmt($t->{$ukuranTren}, $ukuranTren) }} {{ mb_strtolower($uk[$ukuranTren][0]) }}|{{ $dipilih ? 'klik untuk hapus filter' : ($levelTren === 'bulan' ? 'klik untuk drill-down ke harian' : 'klik untuk memfilter tanggal ini') }}"
                       aria-label="{{ $t->label }}: {{ $fmt($t->{$ukuranTren}, $ukuranTren) }}">
                        <span class="track"><span class="isi" style="height: {{ $v / $maksT * 100 }}%"></span></span>
                        @unless ($banyak)<span class="nilai" style="bottom: {{ $v / $maksT * 100 }}%">{{ $fmt($t->{$ukuranTren}, $ukuranTren) }}</span>@endunless
                        <span class="lbl-x">{{ $banyak && $loop->index % 5 !== 0 && ! $loop->last ? '' : $lbl }}</span>
                    </a>
                @endforeach
            </div>
            <details class="data">
                <summary>Lihat tabel</summary>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>{{ $atr[$levelTren][0] }}</th>@foreach ($uk as $k => [$ul])<th class="r">{{ $ul }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($tren as $t)<tr><td>{{ $t->label }}</td>@foreach ($uk as $k => $_)<td class="r">{{ $fmt($t->{$k}, $k) }}</td>@endforeach</tr>@endforeach</tbody>
                </table></div>
            </details>
        @endif
    </div>
</section>
@endsection
@endif
