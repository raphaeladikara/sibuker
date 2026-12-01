{{-- Baris tabel pohon (drill-down di tempat, gaya JPivot). Dipakai untuk baris akar di analitik-fakta
     dan untuk baris anak yang dimuat lewat ?anak=<level>. Butuh: $kubus, $state, $lihat, $level,
     $rincian, $induk (agregat induk untuk porsi), $urutRincian. --}}
@php
    use App\Support\KubusDw;

    $atr = KubusDw::ATRIBUT;
    $uk = $kubus['ukuran'];
    $rute = 'admin.analitik.' . $kubus['kunci'];
    $url = fn (array $ubah = []) => route($rute, array_filter(array_merge($state, $ubah), fn ($v) => $v !== null && $v !== ''));
    $fmt = fn ($v, $k) => KubusDw::format($v, $uk[$k][2]);

    $levels = $kubus['hierarki'][$lihat][2];
    $kedalaman = array_search($level, $levels, true);
    $berikut = $levels[$kedalaman + 1] ?? null;
    $patokan = $urutRincian === 'nama' ? $kubus['utama'] : $urutRincian;
    $bisaJumlah = str_starts_with($uk[$patokan][1], 'SUM(') && ! str_contains($uk[$patokan][1], '/');
    $maks = max(1, collect($rincian)->max(fn ($r) => (float) $r->{$patokan}));
    $jumlahInduk = $bisaJumlah ? max(1, (float) $induk->{$patokan}) : null;
@endphp
@foreach ($rincian as $r)
    @php $n = (float) $r->{$patokan}; @endphp
    <tr class="pohon" data-kunci="{{ $r->nilai }}" data-level="{{ $level }}" data-d="{{ $kedalaman }}" style="--d: {{ $kedalaman }}">
        <th scope="row">
            <div class="pohon-sel">
                @if ($berikut)
                    <button type="button" class="tog" aria-expanded="false"
                            data-anak="{{ $url([$level => $r->nilai, 'anak' => $berikut]) }}"
                            aria-label="Buka {{ $r->label }} per {{ mb_strtolower($atr[$berikut][0]) }}"
                            title="Drill-down: buka {{ mb_strtolower($atr[$berikut][0]) }} di bawah {{ $r->label }}">
                        <i class="bi bi-chevron-right"></i>
                    </button>
                @else
                    <span class="tog kosong" aria-hidden="true"></span>
                @endif
                <span class="nama" title="{{ $atr[$level][0] }}">{{ $r->label }}</span>
                <a class="saring-ini" href="{{ $url([$level => $r->nilai]) }}#jelajah" title="Filter semua kartu ke {{ $r->label }}" aria-label="Filter ke {{ $r->label }}"><i class="bi bi-funnel"></i></a>
            </div>
        </th>
        <td class="bar-c"><div class="bar-isi">
            @php
                // Panjang batang = persen yang tertulis: porsi dari induk untuk ukuran SUM, nilainya sendiri
                // untuk ukuran persen, dan relatif ke baris terbesar hanya untuk rata-rata yang tidak punya 100%.
                $lebar = $jumlahInduk ? $n / $jumlahInduk * 100 : ($uk[$patokan][2] === 'persen' ? $n : $n / $maks * 100);
            @endphp
            <span class="meter"><i style="width: {{ min(100, max(0, $lebar)) }}%"></i></span>
            @if ($jumlahInduk)<small>{{ number_format($n / $jumlahInduk * 100, 1, ',', '.') }}%</small>@endif
        </div></td>
        @foreach ($uk as $k => $_)
            <td class="r">{{ $fmt($r->{$k}, $k) }}</td>
        @endforeach
    </tr>
@endforeach
