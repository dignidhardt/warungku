<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', config('warungku.nama_toko'))</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @stack('gaya')
</head>
<body class="halaman-landing">
    {{-- Top-bar landing: brand di kiri, menu publik center-aligned,
         lonceng (placeholder) di kanan. Menu berada benar-benar di tengah
         bar lewat grid 1fr auto 1fr — kolom kiri/kanan sama lebar. --}}
    <header class="topbar-landing">
        <a href="{{ url('/') }}" class="brand-landing">Warungku</a>

        {{-- Rute `/masuk` & `/daftar` dibuat di S2: sengaja memakai url()
             (path) supaya layout S1 berdiri sendiri tanpa error. `Warungku`
             memakai route('warungku.index') karena rutenya sudah ada (S4) —
             satu sumber kebenaran nama rute.
             Saat pengguna sudah login (guard `pengguna`), tautan Masuk berubah
             menjadi dropdown Akun: nama + UID, Pengaturan, dan Keluar. --}}
        <nav class="menu-tengah" aria-label="Menu utama">
            <a href="{{ url('/') }}"
               class="{{ ($aktif ?? '') === 'home' ? 'aktif' : '' }}">Home</a>
            <a href="{{ route('warungku.index') }}"
               class="{{ ($aktif ?? '') === 'warungku' ? 'aktif' : '' }}">Warungku</a>

            @if (auth('pengguna')->check())
                @php
                    $penggunaLanding = auth('pengguna')->user();
                    $namaSingkat = explode(' ', trim((string) $penggunaLanding->nama))[0];
                @endphp
                <div class="akun-wrap">
                    <button type="button"
                            class="akun-btn {{ ($aktif ?? '') === 'pengaturan' ? 'aktif' : '' }}"
                            id="akun-btn"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-controls="akun-menu">
                        Akun <span class="akun-nama">{{ $namaSingkat }}</span>
                    </button>
                    <div class="akun-menu" id="akun-menu" hidden>
                        <div class="akun-kepala">
                            <strong>{{ $penggunaLanding->nama }}</strong>
                            <span class="akun-uid">UID: {{ $penggunaLanding->uid }}</span>
                        </div>
                        <a href="{{ url('/pengaturan') }}" class="akun-item">Pengaturan</a>
                        <form action="{{ url('/keluar') }}" method="POST" class="akun-form">
                            @csrf
                            <button type="submit" class="akun-item akun-keluar">Keluar</button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ url('/masuk') }}"
                   class="{{ ($aktif ?? '') === 'masuk' ? 'aktif' : '' }}">Masuk</a>
            @endif
        </nav>

        <div class="lonceng-wrap">
            <button type="button"
                    class="lonceng-btn"
                    id="lonceng-btn"
                    aria-label="Notifikasi"
                    aria-expanded="false"
                    aria-controls="lonceng-panel">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round"
                     aria-hidden="true">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
            </button>
            <div class="lonceng-panel" id="lonceng-panel" hidden>
                <p class="lonceng-kosong">Belum ada notifikasi.</p>
            </div>
        </div>
    </header>

    @yield('konten')

    @if (auth('pengguna')->check())
        {{-- Dropdown Akun: klik tombol membuka/menutup, klik di luar menutup.
             Hanya dirender saat login (tidak ada tombol Akun bagi tamu).
             Pola sama dengan dropdown lonceng di bawah. --}}
        <script>
            (function () {
                var btn = document.getElementById('akun-btn');
                var menu = document.getElementById('akun-menu');
                if (!btn || !menu) return;

                function tutup() {
                    menu.hidden = true;
                    btn.setAttribute('aria-expanded', 'false');
                }

                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var akanBuka = menu.hidden;
                    menu.hidden = !akanBuka;
                    btn.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');
                });

                menu.addEventListener('click', function (e) {
                    e.stopPropagation();
                });

                document.addEventListener('click', tutup);

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') tutup();
                });
            })();
        </script>
    @endif

    {{-- Toggle dropdown lonceng: klik tombol membuka/menutup, klik di luar
         panel menutup. Tanpa backend — murni placeholder visual. --}}
    <script>
        (function () {
            var btn = document.getElementById('lonceng-btn');
            var panel = document.getElementById('lonceng-panel');
            if (!btn || !panel) return;

            function tutup() {
                panel.hidden = true;
                btn.setAttribute('aria-expanded', 'false');
            }

            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var akanBuka = panel.hidden;
                panel.hidden = !akanBuka;
                btn.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');
            });

            panel.addEventListener('click', function (e) {
                e.stopPropagation();
            });

            document.addEventListener('click', tutup);

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') tutup();
            });
        })();
    </script>

    @stack('skrip')
</body>
</html>
