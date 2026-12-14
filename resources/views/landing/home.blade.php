@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    <div class="beranda-layar-bungkus">
        <div class="beranda-zona-toska">
        <section id="layar-1" class="layar layar-1">
            <img src="{{ asset('img/warungku-mark-putih.svg') }}" alt="" aria-hidden="true" class="logo-hero">
            <h1>Satu akun untuk semua Warungku</h1>
        </section>

        <section id="layar-2" class="layar layar-2">
            <div class="layar-2-kiri" aria-hidden="true"></div>
            <div class="layar-2-kanan">
                <h2>Kalau Warung masih pakai buku tulis:</h2>
                <ul class="daftar-kutipan">
                    <li>Stok tinggal sedikit baru ketahuan saat barangnya sudah habis.</li>
                    <li>Uang kas dan uang pribadi tercampur, untungnya cuma perasaan.</li>
                    <li>Laporan akhir bulan dihitung ulang tengah malam, itu pun sering salah.</li>
                </ul>
            </div>
        </section>

        <section id="layar-3" class="layar layar-polos">
            <div class="kotak-tengah">
                <h2>Yang dicatat Warungku</h2>
                <div class="kotak-tengah-grid">
                    <div class="butir-fitur">
                        <h3>Kasir</h3>
                        <p>Pilih barang, bayar, struk selesai. Riwayat dan retur tetap tercatat.</p>
                    </div>
                    <div class="butir-fitur">
                        <h3>Stok</h3>
                        <p>Stok berkurang sendiri tiap transaksi, lengkap dengan riwayat perubahannya.</p>
                    </div>
                    <div class="butir-fitur">
                        <h3>Uang</h3>
                        <p>Kas masuk-keluar, laba rugi, dan Tutup Buku harian.</p>
                    </div>
                    <div class="butir-fitur">
                        <h3>Laporan</h3>
                        <p>Ekspor ke Excel atau PDF kalau perlu diserahkan ke orang lain.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="layar-4" class="layar layar-polos">
            <div class="kotak-tengah">
                <h2>Dipakai bertiga pun bisa</h2>
                <div class="kotak-tengah-grid">
                    <div class="butir-fitur">
                        <p>Peran terpisah: admin, kasir, gudang — masing-masing hanya melihat yang perlu.</p>
                    </div>
                    <div class="butir-fitur">
                        <p>Undang anggota pakai kode; undangannya masuk ke menu Surat.</p>
                    </div>
                    <div class="butir-fitur">
                        <p>Satu akun untuk banyak warung. Pindah warung tanpa keluar-masuk.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="layar-5" class="layar layar-5">
            <h2>Buat warung pertamamu sekarang.</h2>
            <p>Cukup nama, nomor HP, dan sandi.</p>
            <a class="tombol-putih" href="{{ url('/daftar') }}">Daftar gratis</a>
            <img src="{{ asset('img/warungku-mark-putih.svg') }}" alt="" aria-hidden="true" class="logo-penutup">
        </section>
        </div>
    </div>

    <aside class="indikator-layar" aria-label="Navigasi bagian beranda">
        <a class="indikator-titik" href="#layar-1" aria-label="Bagian 1">1</a>
        <a class="indikator-titik" href="#layar-2" aria-label="Bagian 2">2</a>
        <a class="indikator-titik" href="#layar-3" aria-label="Bagian 3">3</a>
        <a class="indikator-titik" href="#layar-4" aria-label="Bagian 4">4</a>
        <a class="indikator-titik" href="#layar-5" aria-label="Bagian 5">5</a>
    </aside>

    <script>
        if ('IntersectionObserver' in window) {
            var pengamat = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) {
                        return;
                    }
                    document.querySelectorAll('.indikator-titik').forEach(function (titik) {
                        titik.classList.remove('aktif');
                    });
                    var titikAktif = document.querySelector('.indikator-titik[href="#' + entry.target.id + '"]');
                    if (titikAktif) {
                        titikAktif.classList.add('aktif');
                    }
                });
            }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });

            document.querySelectorAll('.layar').forEach(function (layar) {
                pengamat.observe(layar);
            });
        }
    </script>
@endsection
