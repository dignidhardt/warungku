<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Beranda') — {{ config('warungku.nama_toko') }}</title>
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
                $menuUmum = [
                    ['route' => 'home', 'label' => 'Beranda'],
                ];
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
             menu sendiri (Inventaris, Pengeluaran, Pemasok).

             Pencocokan rute dibuat seketat mungkin: wildcard di satu entri
             bisa menelan entri lain (mis. `master.kategori*` menangkap
             `master.kategori-pengeluaran`), sehingga dua menu menyala. --}}
        @if (auth()->user()->isAdmin())
            <div class="pemisah"></div>
            <div class="label">Keuangan</div>
            <a href="{{ route('keuangan.index') }}" class="{{ request()->routeIs('keuangan.index') ? 'aktif' : '' }}">Ringkasan</a>
            <a href="{{ route('keuangan.laba-rugi') }}" class="{{ request()->routeIs('keuangan.laba-rugi') ? 'aktif' : '' }}">Laba Rugi</a>
            <a href="{{ route('keuangan.buku-kas') }}" class="{{ request()->routeIs('keuangan.buku-kas') ? 'aktif' : '' }}">Buku Kas</a>
            <a href="{{ route('keuangan.pemasukan') }}" class="{{ request()->routeIs('keuangan.pemasukan*') ? 'aktif' : '' }}">Pemasukan</a>
            <a href="{{ route('keuangan.pengeluaran') }}" class="{{ request()->routeIs('keuangan.pengeluaran*') ? 'aktif' : '' }}">Pengeluaran</a>

            <div class="pemisah"></div>
            <div class="label">Administrasi</div>
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.index') || request()->routeIs('stok.riwayat') || request()->routeIs('pembelian.*') ? 'aktif' : '' }}">Inventaris</a>
            <details class="menu-induk" @if (request()->routeIs('master.*')) open @endif>
                <summary class="{{ request()->routeIs('master.*') ? 'aktif-induk' : '' }}">Data Warung</summary>
                <a href="{{ route('master.kategori') }}" class="{{ request()->routeIs('master.kategori') ? 'aktif' : '' }}">Kategori Produk</a>
                <a href="{{ route('master.kategori-pengeluaran') }}" class="{{ request()->routeIs('master.kategori-pengeluaran') ? 'aktif' : '' }}">Kategori Pengeluaran</a>
                <a href="{{ route('master.kategori-pemasukan') }}" class="{{ request()->routeIs('master.kategori-pemasukan') ? 'aktif' : '' }}">Kategori Pemasukan</a>
                <a href="{{ route('master.satuan-jual') }}" class="{{ request()->routeIs('master.satuan-jual') ? 'aktif' : '' }}">Satuan Jual</a>
                <a href="{{ route('master.satuan-beli') }}" class="{{ request()->routeIs('master.satuan-beli') ? 'aktif' : '' }}">Satuan Beli</a>
                <a href="{{ route('master.metode-bayar') }}" class="{{ request()->routeIs('master.metode-bayar') ? 'aktif' : '' }}">Metode Bayar</a>
                <a href="{{ route('master.supplier') }}" class="{{ request()->routeIs('master.supplier*') ? 'aktif' : '' }}">Pemasok</a>
            </details>
        @elseif (auth()->user()->isGudang())
            <div class="pemisah"></div>
            <div class="label">Gudang</div>
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.index') || request()->routeIs('stok.riwayat') || request()->routeIs('pembelian.*') ? 'aktif' : '' }}">Inventaris</a>
            <a href="{{ route('keuangan.pengeluaran') }}" class="{{ request()->routeIs('keuangan.pengeluaran*') ? 'aktif' : '' }}">Pengeluaran</a>
            <a href="{{ route('master.supplier') }}" class="{{ request()->routeIs('master.supplier*') ? 'aktif' : '' }}">Pemasok</a>
        @endif

        <div class="pemisah"></div>

        <a href="{{ route('landing.home') }}" class="keluar">Keluar</a>
    </nav>

    {{-- Tirai gelap di belakang menu pada layar kecil. Hanya muncul
         saat menu dibuka; tirai bisa diklik untuk menutupnya. --}}
    <div class="tirai-sidebar" id="tirai-sidebar" hidden></div>

    <main class="isi @yield('kelas-isi', '')">
        @yield('konten')
    </main>
    @include('partials.sidebar-kanan', ['sidebarKanan' => $sidebarKanan])
</div>

@include('partials.chatbot-gelembung')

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
</body>
</html>
