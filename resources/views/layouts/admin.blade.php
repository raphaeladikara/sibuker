{{-- Kerangka halaman kelola admin: sidebar di samping seperti panel Analitik, isi halaman tetap
     memakai sibuker.css. Menu dibagi dengan layouts.panel lewat App\Support\MenuAdmin. --}}
@php
    use App\Support\MenuAdmin;

    $pengguna = auth()->user();
    $inisial = collect(explode(' ', $pengguna->nama))->filter()->take(2)->map(fn ($k) => mb_substr($k, 0, 1))->implode('');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @endif SIBUKER</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/sibuker.css') }}?v={{ filemtime(public_path('css/sibuker.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-shell.css') }}?v={{ filemtime(public_path('css/admin-shell.css')) }}">
    <link rel="icon" type="image/png" href="{{ asset('images/sibuker-logo.png') }}">
    <script>if (localStorage.getItem('sibuker-sidebar') === 'ciut') document.documentElement.classList.add('ciut-awal');</script>
</head>
<body>
<a class="skip-link" href="#konten">Langsung ke konten</a>
<div class="ad-app" id="app">
    <aside class="ad-side" aria-label="Navigasi panel">
        <div class="ad-brand">
            <span class="ad-logo"><img src="{{ asset('images/sibuker-logo.png') }}" alt=""></span>
            <span class="ad-brand-t"><b>SIBUKER</b><span>Panel administrator</span></span>
            <button class="ad-collapse" type="button" id="tombol-ciut" aria-label="Ciutkan sidebar" aria-expanded="true">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>
        <nav class="ad-nav">
            @foreach (MenuAdmin::grup() as $judul => $menu)
                <div class="ad-grp"><span>{{ $judul }}</span></div>
                @foreach ($menu as [$rute, $ikon, $label])
                    <a class="ad-item" href="{{ route($rute) }}" title="{{ $label }}" @if (MenuAdmin::aktif($rute)) aria-current="page" @endif>
                        <i class="bi {{ $ikon }}"></i><span class="ad-lbl">{{ $label }}</span>
                    </a>
                @endforeach
            @endforeach
        </nav>
        <div class="ad-foot">
            <div class="ad-me">
                <span class="ad-av">{{ $inisial }}</span>
                <span class="ad-me-t"><b>{{ $pengguna->nama }}</b><span>{{ $pengguna->email }}</span></span>
            </div>
            <form method="POST" action="{{ route('keluar') }}">
                @csrf
                <button class="ad-item" type="submit" title="Keluar"><i class="bi bi-box-arrow-left"></i><span class="ad-lbl">Keluar</span></button>
            </form>
        </div>
    </aside>

    <div class="ad-main">
        <main class="page" id="konten" tabindex="-1">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('js/sibuker.js') }}?v={{ filemtime(public_path('js/sibuker.js')) }}" defer></script>
<script src="{{ asset('js/admin-shell.js') }}?v={{ filemtime(public_path('js/admin-shell.js')) }}" defer></script>
</body>
</html>
