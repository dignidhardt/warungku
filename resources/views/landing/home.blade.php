@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    <section class="hero-landing">
        <div class="hero-landing-isi">
            @if (auth('pengguna')->check())
                <h1>Halo, {{ auth('pengguna')->user()->nama }}</h1>
                <p>Satu akun untuk semua warungmu.</p>
                <div class="hero-landing-aksi">
                    <a class="tombol-putih" href="{{ route('warungku.index') }}">Buka Warungku</a>
                </div>
            @else
                <h1>Gratis aplikasi kasir warung — stok dan uang ikut tercatat.</h1>
                <p>Satu akun untuk semua warung. Tanpa alat tambahan, cukup dari browser.</p>
                <div class="hero-landing-aksi">
                    <a class="tombol-putih" href="{{ url('/daftar') }}">Daftar gratis</a>
                    <a class="tombol-outline-putih" href="{{ url('/masuk') }}">Masuk</a>
                </div>
                <p class="hero-landing-gratis">Gratis selama uji coba · tanpa kartu kredit</p>
            @endif
        </div>
    </section>

    <section class="beranda-masalah">
        <h2>Kalau warung masih pakai buku tulis</h2>
        <ul class="beranda-daftar">
            <li class="beranda-butir">Stok tinggal sedikit baru ketahuan saat barangnya sudah habis.</li>
            <li class="beranda-butir">Uang kas dan uang pribadi tercampur, untungnya cuma perasaan.</li>
            <li class="beranda-butir">Laporan akhir bulan dihitung ulang tengah malam, itu pun sering salah.</li>
        </ul>
    </section>

    <section class="beranda-fitur">
        <h2>Yang dicatat Warungku</h2>
        <div class="beranda-fitur-grid">
            <div class="beranda-kartu">
                <h3>Kasir</h3>
                <p>Pilih barang, bayar, struk selesai. Riwayat dan retur tetap tercatat.</p>
            </div>
            <div class="beranda-kartu">
                <h3>Stok</h3>
                <p>Stok berkurang sendiri tiap transaksi, lengkap dengan riwayat perubahannya.</p>
            </div>
            <div class="beranda-kartu">
                <h3>Uang</h3>
                <p>Kas masuk-keluar, laba rugi, dan Tutup Buku harian.</p>
            </div>
            <div class="beranda-kartu">
                <h3>Laporan</h3>
                <p>Ekspor ke Excel atau PDF kalau perlu diserahkan ke orang lain.</p>
            </div>
        </div>
    </section>

    <section class="beranda-tim">
        <h2>Dipakai bertiga pun bisa</h2>
        <ul class="beranda-daftar">
            <li class="beranda-butir">Peran terpisah: admin, kasir, gudang — masing-masing hanya melihat yang perlu.</li>
            <li class="beranda-butir">Undang anggota pakai kode; undangannya masuk ke menu Surat.</li>
            <li class="beranda-butir">Satu akun untuk banyak warung. Pindah warung tanpa keluar-masuk.</li>
        </ul>
    </section>

    <p class="beranda-catatan">Warungku masih dalam pengembangan dan dipakai terbatas. Selama masa uji coba, gratis. Kalau ada yang aneh, itu bagian dari uji coba.</p>

    <section class="beranda-penutup">
        <h2>Buat warung pertamamu sekarang.</h2>
        <p>Cukup nama, nomor HP, dan sandi.</p>
        <a class="tombol" href="{{ url('/daftar') }}">Daftar gratis</a>
    </section>
@endsection
