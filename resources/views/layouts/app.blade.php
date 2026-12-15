<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Beranda') — {{ config('warungku.nama_toko') }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
    {{-- Helper format rupiah. Dimuat blocking (bukan defer) supaya
         `window.Rupiah` sudah ada ketika script inline di bawah berjalan. --}}
    <script src="{{ asset('js/rupiah.js') }}"></script>
    <script src="{{ asset('js/tanggal.js') }}"></script>
    @stack('gaya')
</head>
<body>

<header class="navbar">
    <button type="button" class="menu-toggle" id="menu-toggle" aria-label="Buka/tutup menu" aria-expanded="false"><img src="{{ asset('img/warungku-mark.svg') }}" alt="" width="28" height="28"></button>
    <h1>{{ config('warungku.nama_toko') }}</h1>

    {{-- Toggle tema di samping judul. Satu tombol ikon: bulan sabit saat
         tema gelap aktif, matahari saat terang. Keadaan awal dibaca CSS dari
         <html data-tema> (sudah diset _tema sebelum render), jadi tidak ada
         kedipan; klik menulis data-tema + localStorage (mekanisme eksisting). --}}
    <button type="button"
            class="tema-toggle"
            id="tema-toggle"
            aria-label="Ganti tema"
            title="Ganti tema">
        <svg class="ikon-bulan" width="20" height="20" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="2" stroke-linecap="round"
             stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
        </svg>
        <svg class="ikon-matahari" width="20" height="20" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="2" stroke-linecap="round"
             stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="5"></circle>
            <line x1="12" y1="1" x2="12" y2="3"></line>
            <line x1="12" y1="21" x2="12" y2="23"></line>
            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
            <line x1="1" y1="12" x2="3" y2="12"></line>
            <line x1="21" y1="12" x2="23" y2="12"></line>
            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
        </svg>
    </button>

    <div class="nav-kanan">
        @auth
            @php
                $warnaLencana = auth()->user()->isAdmin() ? 'biru' : (auth()->user()->isGudang() ? 'hijau' : 'abu');
            @endphp
            <span>{{ auth()->user()->name }}</span>
            <span class="lencana {{ $warnaLencana }}">{{ auth()->user()->role }}</span>
        @endauth
    </div>
</header>

<div class="kerangka">
    <nav class="sidebar" id="sidebar">
        @php
            // Nama warung aktif (tenant) di atas menu. Sumbernya sama dengan
            // global scope data: sesi guard `warung` atau warung milik user
            // yang sedang login. Tanpa warung, tampilkan peringatan supaya
            // pengguna tidak bingung melihat daftar yang kosong.
            $warungAktif = currentWarung();
        @endphp

        @if ($warungAktif !== null)
            <div class="warung-aktif" title="Warung aktif">
                <span class="label">Warung</span>
                <strong>{{ $warungAktif->nama }}</strong>
            </div>
        @else
            <div class="pesan galat warung-null" style="margin:8px;font-size:12px;">
                Tidak terikat warung
            </div>
        @endif

        @php
            // Menu utama berbeda per peran:
            // - Admin: Beranda, Kasir, Laporan (Laporan khusus admin).
            // - Kasir: Beranda, Kasir.
            // - Gudang: hanya Beranda di menu umum, sisanya di blok Gudang.
            if (auth()->user()->isGudang()) {
                $menuUmum = [['route' => 'home', 'label' => 'Beranda']];
            } elseif (auth()->user()->isAdmin()) {
                $menuUmum = [
                    ['route' => 'home', 'label' => 'Beranda'],
                    ['route' => 'transaksi.index', 'label' => 'Kasir'],
                    ['route' => 'laporan.index', 'label' => 'Laporan'],
                ];
            } else {
                $menuUmum = [
                    ['route' => 'home', 'label' => 'Beranda'],
                    ['route' => 'transaksi.index', 'label' => 'Kasir'],
                ];
            }
        @endphp

        @foreach ($menuUmum as $item)
            <a href="{{ route($item['route']) }}"
               class="{{ request()->routeIs($item['route']) ? 'aktif' : '' }}">
                {{ $item['label'] }}
            </a>
        @endforeach

        {{-- Menu "Keuangan" & "Administrasi" hanya untuk admin. Gudang punya
             menu sendiri di bawah (Inventaris, Pengeluaran, Pemasok).

             Pencocokan rute dibuat seketat mungkin: wildcard di satu entri
             bisa menelan entri lain (mis. `master.kategori*` menangkap
             `master.kategori-pengeluaran`), sehingga dua menu menyala. --}}
        @if (auth()->user()->isAdmin())
            <div class="pemisah"></div>
            <div class="label">Keuangan</div>
            <a href="{{ route('keuangan.index') }}" class="{{ request()->routeIs('keuangan.index') ? 'aktif' : '' }}">Keuangan</a>
            <a href="{{ route('keuangan.pemasukan') }}" class="{{ request()->routeIs('keuangan.pemasukan*') ? 'aktif' : '' }}">Pemasukan</a>
            <a href="{{ route('keuangan.pengeluaran') }}" class="{{ request()->routeIs('keuangan.pengeluaran*') ? 'aktif' : '' }}">Pengeluaran</a>

            <div class="pemisah"></div>
            <div class="label">Administrasi</div>
            <a href="{{ route('users.index') }}" class="{{ request()->routeIs('users.*') ? 'aktif' : '' }}">Anggota</a>
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.index') || request()->routeIs('stok.riwayat') ? 'aktif' : '' }}">Inventaris</a>
            <a href="{{ route('pembelian.index') }}" class="{{ request()->routeIs('pembelian.*') ? 'aktif' : '' }}">Riwayat Pembelian</a>
            <a href="{{ route('master.data-warung') }}" class="{{ request()->routeIs('master.*') && ! request()->routeIs('master.supplier*') ? 'aktif' : '' }}">Data Warung</a>
        @elseif (auth()->user()->isGudang())
            <div class="pemisah"></div>
            <div class="label">Gudang</div>
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.index') || request()->routeIs('stok.riwayat') ? 'aktif' : '' }}">Inventaris</a>
            <a href="{{ route('pembelian.index') }}" class="{{ request()->routeIs('pembelian.*') ? 'aktif' : '' }}">Riwayat Pembelian</a>
            <a href="{{ route('keuangan.pengeluaran') }}" class="{{ request()->routeIs('keuangan.pengeluaran*') ? 'aktif' : '' }}">Pengeluaran</a>
            <a href="{{ route('master.supplier') }}" class="{{ request()->routeIs('master.supplier*') ? 'aktif' : '' }}">Pemasok</a>
        @endif

        <div class="pemisah"></div>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="keluar">Keluar</button>
        </form>
    </nav>

    {{-- Tirai gelap di belakang menu pada layar kecil. Hanya muncul
         saat menu dibuka; tirai bisa diklik untuk menutupnya. --}}
    <div class="tirai-sidebar" id="tirai-sidebar" hidden></div>

    <main class="isi">
        {{-- Notifikasi global: sukses, error, dan kesalahan validasi ringkas. --}}
        @if (session('success'))
            <div class="pesan sukses">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="pesan galat">{{ session('error') }}</div>
        @endif

        @if (session('info'))
            <div class="pesan info">{{ session('info') }}</div>
        @endif

        @if ($errors->any())
            <div class="pesan galat">
                <strong>Periksa kembali isian berikut:</strong>
                <ul style="margin:8px 0 0 18px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('konten')
    </main>
</div>

@stack('skrip')
<script>
/*
 * Menu navigasi di layar kecil.
 *
 * Di layar kecil sidebar jadi menu slide-in. Ia harus TERTUTUP secara
 * default: kalau terbuka, menu menutupi sebagian besar isi halaman dan
 * pengguna tidak bisa membaca halaman sampai menekan tombol hamburger.
 *
 * Di layar lebar sidebar selalu terlihat, jadi JavaScript ini tidak
 * melakukan apa-apa (kelas .terbuka/.tutup hanya influential di bawah
 * 721px lewat CSS).
 */
(function () {
    'use strict';

    const sidebar = document.getElementById('sidebar');
    const tombol = document.getElementById('menu-toggle');
    const tirai = document.getElementById('tirai-sidebar');

    if (!sidebar || !tombol) {
        return;
    }

    const layarKecil = function () {
        return window.matchMedia('(max-width: 720px)').matches;
    };

    const setMenu = function (buka) {
        sidebar.classList.toggle('terbuka', buka);
        sidebar.classList.toggle('tutup', !buka);
        tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');

        if (tirai) {
            tirai.hidden = !buka;
        }
    };

    // Mulai tertutup di layar kecil, terbuka di layar lebar.
    setMenu(!layarKecil());

    tombol.addEventListener('click', function () {
        setMenu(!sidebar.classList.contains('terbuka'));
    });

    if (tirai) {
        tirai.addEventListener('click', function () {
            setMenu(false);
        });
    }

    // Memilih menu akan menutupnya (di layar kecil) supaya isi halaman
    // langsung terlihat.
    sidebar.querySelectorAll('a').forEach(function (tautan) {
        tautan.addEventListener('click', function () {
            if (layarKecil()) {
                setMenu(false);
            }
        });
    });

    // Memutar layar atau mengubah ukuran jendela: sesuaikan tampilan menu
    // dengan mode yang sedang aktif.
    window.addEventListener('resize', function () {
        setMenu(!layarKecil());
    });
})();
</script>

<script>
/*
 * Toggle tema panel: satu tombol ikon (bulan/matahari) di samping judul.
 * Menulis `data-tema` di <html> + localStorage['warungku-tema'] — mekanisme
 * yang sama dengan laman Pengaturan. Ikon mengikuti tema aktif lewat CSS
 * (`.tema-toggle` menampilkan ikon yang cocok dengan :root[data-tema]).
 */
(function () {
    'use strict';

    var tombol = document.getElementById('tema-toggle');

    if (!tombol) {
        return;
    }

    tombol.addEventListener('click', function () {
        var sekarang = document.documentElement.dataset.tema === 'gelap' ? 'gelap' : 'terang';
        var baru = sekarang === 'gelap' ? 'terang' : 'gelap';

        document.documentElement.dataset.tema = baru;

        try {
            localStorage.setItem('warungku-tema', baru);
        } catch (e) { /* localStorage bisa diblokir; abaikan diam-diam */ }
    });
})();
</script>
</body>
</html>
