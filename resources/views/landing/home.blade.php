@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    <div class="beranda-panggung">
    <div class="beranda-layar-bungkus">
        <div class="beranda-zona-toska">
        <section id="layar-1" class="layar layar-1">
            <img src="{{ asset('img/warungku-mark-putih.svg') }}" alt="" aria-hidden="true" class="logo-hero">
            <h1>Satu akun untuk semua Warungku</h1>
        </section>

        <section id="layar-2" class="layar layar-2">
            <div class="isi-layar isi-layar-sempit">
                <h2>Kalau Warung masih pakai buku tulis:</h2>
                <ul class="daftar-kutipan">
                    <li>Stok tinggal sedikit baru ketahuan saat barangnya sudah habis.</li>
                    <li>Uang kas dan uang pribadi tercampur, untungnya cuma perasaan.</li>
                    <li>Laporan akhir bulan dihitung ulang tengah malam, itu pun sering salah.</li>
                </ul>
            </div>
        </section>

        <section id="layar-3" class="layar layar-polos">
            <div class="isi-layar">
                <h2>Yang dicatat Warungku</h2>
                <div class="daftar-fitur">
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
            <div class="isi-layar">
                <h2>Dipakai bertiga pun bisa</h2>
                <div class="daftar-fitur">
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
        <a class="indikator-titik" href="#layar-1" aria-label="Bagian 1"></a>
        <a class="indikator-titik" href="#layar-2" aria-label="Bagian 2"></a>
        <a class="indikator-titik" href="#layar-3" aria-label="Bagian 3"></a>
        <a class="indikator-titik" href="#layar-4" aria-label="Bagian 4"></a>
        <a class="indikator-titik" href="#layar-5" aria-label="Bagian 5"></a>
    </aside>
    </div>

    <script>
        (function () {
            var wadah = document.querySelector('.beranda-layar-bungkus');
            var titik = Array.prototype.slice.call(document.querySelectorAll('.indikator-titik'));
            if (!wadah || titik.length === 0) return;

            var JUMLAH = titik.length;
            var desktop = window.matchMedia('(min-width: 721px)');
            var gerakHalus = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // Lebar wadah dicache sekali (diperbarui saat resize) supaya
            // perhitungan per frame tidak membaca layout berulang kali.
            var lebarWadah = 1;
            function perbaruiLebar() { lebarWadah = wadah.clientWidth || 1; }
            perbaruiLebar();
            window.addEventListener('resize', perbaruiLebar);
            if (typeof ResizeObserver === 'function') { new ResizeObserver(perbaruiLebar).observe(wadah); }

            var aktifTerakhir = -1;

            function indeksSekarang() {
                if (lebarWadah === 0) return 0;
                var i = Math.round(wadah.scrollLeft / lebarWadah);
                return Math.max(0, Math.min(JUMLAH - 1, i));
            }

            function tandaiAktif(i) {
                if (i === aktifTerakhir) return;
                aktifTerakhir = i;
                titik.forEach(function (t, n) {
                    t.classList.toggle('aktif', n === i);
                });
            }

            // Snap dinonaktifkan selama animasi smooth scroll berjalan
            // supaya tidak bertabrakan; dikembalikan lewat scrollend
            // (atau fallback timeout bila scrollend tidak didukung).
            var timerSnap = 0;
            var snapTerdaftar = false;

            function batalkanSnap() {
                if (timerSnap) {
                    clearTimeout(timerSnap);
                    timerSnap = 0;
                }
                if (snapTerdaftar) {
                    wadah.removeEventListener('scrollend', selesaiSnap);
                    snapTerdaftar = false;
                }
            }

            function selesaiSnap() {
                batalkanSnap();
                wadah.style.scrollSnapType = '';
            }

            function gegaskanSnap() {
                batalkanSnap();
                wadah.style.scrollSnapType = 'none';
                if ('onscrollend' in window) {
                    wadah.addEventListener('scrollend', selesaiSnap, { once: true });
                    snapTerdaftar = true;
                }
                timerSnap = setTimeout(selesaiSnap, 700);
            }

            function geserKe(i) {
                perbaruiLebar();
                i = Math.max(0, Math.min(JUMLAH - 1, i));
                var kiri = i * lebarWadah;
                tandaiAktif(i);
                if (!gerakHalus) {
                    batalkanSnap();
                    wadah.style.scrollSnapType = 'none';
                    wadah.scrollLeft = kiri;
                    wadah.style.scrollSnapType = '';
                    return;
                }
                gegaskanSnap();
                wadah.scrollTo({ left: kiri, behavior: 'smooth' });
            }

            titik.forEach(function (t, i) {
                t.addEventListener('click', function (e) {
                    if (!desktop.matches) return; // di HP indikator tersembunyi; anchor biasa
                    e.preventDefault();
                    geserKe(i);
                });
            });

            var antrean = false;
            wadah.addEventListener('scroll', function () {
                if (antrean) return;
                antrean = true;
                window.requestAnimationFrame(function () {
                    antrean = false;
                    if (desktop.matches) tandaiAktif(indeksSekarang());
                });
            }, { passive: true });

            document.addEventListener('keydown', function (e) {
                if (!desktop.matches) return;
                if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
                if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                var el = e.target;
                if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.isContentEditable)) return;
                var sekarang = indeksSekarang();
                var tujuan = e.key === 'ArrowRight' ? sekarang + 1 : sekarang - 1;
                tujuan = Math.max(0, Math.min(JUMLAH - 1, tujuan));
                if (tujuan === sekarang) return;
                e.preventDefault();
                geserKe(tujuan);
            });

            // Geser dengan klik kiri + drag (mouse) di desktop:
            // tarik ke kiri = slide berikutnya, tarik ke kanan = slide sebelumnya.
            // Touch/trackpad tetap memakai scroll horizontal native.
            var seret = null;
            var waktuSeret = 0;
            var rafSeret = 0;

            function terapkanSeret() {
                rafSeret = 0;
                if (seret && typeof seret.target === 'number') {
                    wadah.scrollLeft = seret.target;
                }
            }

            function batalkanRafSeret() {
                if (rafSeret) {
                    window.cancelAnimationFrame(rafSeret);
                    rafSeret = 0;
                }
            }

            wadah.addEventListener('pointerdown', function (e) {
                if (!desktop.matches || e.pointerType !== 'mouse' || e.button !== 0) return;
                perbaruiLebar();
                seret = { x: e.clientX, awal: wadah.scrollLeft, id: e.pointerId, pindah: false, target: null };
            });

            wadah.addEventListener('pointermove', function (e) {
                if (!seret || e.pointerId !== seret.id) return;
                var dx = e.clientX - seret.x;
                if (!seret.pindah) {
                    if (Math.abs(dx) < 6) return;
                    seret.pindah = true;
                    waktuSeret = Date.now();
                    wadah.classList.add('menggeser');
                    batalkanSnap();
                    wadah.style.scrollSnapType = 'none';
                    try { wadah.setPointerCapture(e.pointerId); } catch (err) { /* abaikan */ }
                }
                seret.target = seret.awal - dx;
                if (!rafSeret) rafSeret = window.requestAnimationFrame(terapkanSeret);
            });

            function selesaiSeret(e) {
                if (!seret || e.pointerId !== seret.id) return;
                var s = seret;
                seret = null;
                wadah.classList.remove('menggeser');
                batalkanRafSeret();
                if (typeof s.target === 'number') wadah.scrollLeft = s.target;
                try { wadah.releasePointerCapture(e.pointerId); } catch (err) { /* abaikan */ }
                if (!s.pindah) return;
                if (e.type === 'pointerup') waktuSeret = Date.now();
                var dx = e.clientX - s.x;
                var sekarang = Math.max(0, Math.min(JUMLAH - 1, Math.round(s.awal / lebarWadah)));
                var ambang = Math.max(40, Math.min(80, lebarWadah * 0.06));
                var tujuan = sekarang;
                if (Math.abs(dx) >= ambang) tujuan = dx < 0 ? sekarang + 1 : sekarang - 1;
                // Snap tetap 'none' selama animasi smooth scroll;
                // dikembalikan lewat mekanisme geserKe (scrollend/timeout).
                geserKe(tujuan);
            }

            wadah.addEventListener('pointerup', selesaiSeret);
            wadah.addEventListener('pointercancel', function (e) {
                if (!seret || e.pointerId !== seret.id) return;
                var s = seret;
                seret = null;
                wadah.classList.remove('menggeser');
                batalkanRafSeret();
                if (typeof s.target === 'number') wadah.scrollLeft = s.target;
                geserKe(Math.max(0, Math.min(JUMLAH - 1, Math.round(s.awal / lebarWadah))));
            });

            // Drag tidak boleh ikut menekan tautan/tombol di dalam slide.
            wadah.addEventListener('click', function (e) {
                if (waktuSeret && Date.now() - waktuSeret < 400) {
                    e.preventDefault();
                    e.stopPropagation();
                    waktuSeret = 0;
                }
            }, true);

            wadah.addEventListener('dragstart', function (e) {
                if (desktop.matches) e.preventDefault();
            });

            tandaiAktif(indeksSekarang());
        })();
    </script>
@endsection
