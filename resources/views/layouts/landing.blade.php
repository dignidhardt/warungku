<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', config('warungku.nama_toko'))</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
    @stack('gaya')
</head>
<body class="halaman-landing">
    {{-- Top-bar landing: brand di kiri, menu publik center-aligned,
         aksi kanan (Akun / Daftar-Masuk, tema, surat, lonceng) di kanan.
         Menu berada benar-benar di tengah bar lewat grid 1fr auto 1fr —
         kolom kiri/kanan sama lebar. --}}
    <header class="topbar-landing">
        <a href="{{ url('/') }}" class="brand-landing">
            <img src="{{ asset('img/warungku-mark.svg') }}" alt="" width="26" height="26">
            <span>Warungku</span>
        </a>

        {{-- Menu tengah: hanya tautan publik Home/Warungku/Dokumentasi/Download.
             `Warungku` memakai route('warungku.index') (satu sumber kebenaran
             nama rute); `Download` placeholder (href="#").
             Saat login, dropdown Akun & tombol aksi lain ada di kanan-landing;
             saat tamu, tautan Daftar/Masuk juga di kanan-landing. --}}
        <nav class="menu-tengah" aria-label="Menu utama">
            <a href="{{ url('/') }}"
               class="{{ ($aktif ?? '') === 'home' ? 'aktif' : '' }}">Home</a>
            <a href="{{ route('warungku.index') }}"
               class="{{ ($aktif ?? '') === 'warungku' ? 'aktif' : '' }}">Warungku</a>
            <a href="{{ url('/dokumentasi') }}"
               class="{{ ($aktif ?? '') === 'dokumentasi' ? 'aktif' : '' }}">Dokumentasi</a>
            <a href="{{ url('/download') }}" class="{{ ($aktif ?? '') === 'download' ? 'aktif' : '' }} tautan-download">Download</a>
        </nav>

        {{-- Kanan top-bar: saat login diawali dropdown Akun (anak pertama),
             lalu toggle tema, surat, lonceng. Saat tamu diawali tautan
             Daftar | garis | Masuk sebelum toggle tema.
             Toggle tema menulis `data-tema` di <html> dan
             localStorage['warungku-tema'] (mekanisme sama dengan panel).
             Ikon bulan/matahari berganti lewat CSS berdasarkan
             :root[data-tema] — tidak bergantung pada JS saat load, jadi
             tidak ada kedipan. Tampil untuk tamu maupun login. --}}
        <div class="kanan-landing">
            @if (auth('pengguna')->check())
                <div class="akun-wrap">
                    <button type="button"
                            class="akun-btn {{ ($aktif ?? '') === 'pengaturan' ? 'aktif' : '' }}"
                            id="akun-btn"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-controls="akun-menu">
                        Akun
                    </button>
                    <div class="akun-menu" id="akun-menu" hidden>
                        <div class="akun-kepala">
                            <strong>{{ auth('pengguna')->user()->nama }}</strong>
                        </div>
                        <a href="{{ url('/pengaturan') }}" class="akun-item">Pengaturan</a>
                        <form action="{{ url('/keluar') }}" method="POST" class="akun-form">
                            @csrf
                            <button type="submit" class="akun-item akun-keluar">Keluar</button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ url('/daftar') }}"
                   class="tautan-kanan {{ ($aktif ?? '') === 'daftar' ? 'aktif' : '' }}">Daftar</a>
                <span class="pembatas-landing" aria-hidden="true"></span>
                <a href="{{ url('/masuk') }}"
                   class="tautan-kanan {{ ($aktif ?? '') === 'masuk' ? 'aktif' : '' }}">Masuk</a>
            @endif

            <button type="button"
                    class="tema-toggle-landing"
                    id="tema-toggle-landing"
                    aria-label="Ganti tema"
                    aria-pressed="false">
                <svg class="ikon-bulan" width="18" height="18" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                     stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                </svg>
                <svg class="ikon-matahari" width="18" height="18" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                     stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2"></path>
                    <path d="M12 20v2"></path>
                    <path d="M4.93 4.93l1.41 1.41"></path>
                    <path d="M17.66 17.66l1.41 1.41"></path>
                    <path d="M2 12h2"></path>
                    <path d="M20 12h2"></path>
                    <path d="M6.34 17.66l-1.41 1.41"></path>
                    <path d="M19.07 4.93l-1.41 1.41"></path>
                </svg>
            </button>

            {{-- Tombol Surat: daftar undangan PENDING milik pengguna login.
                 Sisipan DI ANTARA tema-toggle dan lonceng-wrap sesuai urutan
                 DOM eksisting (tema dulu, lalu lonceng). Tamu tidak punya
                 undangan, jadi panelnya kosong (composer mengirim koleksi
                 kosong). Badge angka = jumlah undangan menunggu. --}}
            <div class="surat-wrap">
                <button type="button"
                        class="surat-btn"
                        id="surat-btn"
                        aria-label="Surat & undangan"
                        aria-expanded="false"
                        aria-controls="surat-panel">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"></path>
                        <path d="m22 6-10 7L2 6"></path>
                    </svg>
                    @if (($undanganMenunggu ?? collect())->count() > 0)
                        <span class="surat-badge">{{ $undanganMenunggu->count() }}</span>
                    @endif
                </button>
                <div class="surat-panel" id="surat-panel" hidden>
                    @forelse ($undanganMenunggu ?? [] as $undangan)
                        <div class="surat-item">
                            <div class="surat-info">
                                <strong>{{ $undangan->warung_nama }}</strong>
                                @if ($undangan->pengundang)
                                    <span class="surat-dari">Diundang {{ $undangan->pengundang }}</span>
                                @endif
                            </div>
                            <div class="surat-aksi">
                                <form action="{{ route('warungku.undangan.terima', $undangan->warung_id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="tombol kecil">Terima</button>
                                </form>
                                <form action="{{ route('warungku.undangan.tolak', $undangan->warung_id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="tombol kecil abu">Tolak</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="surat-kosong">Tidak ada undangan.</p>
                    @endforelse
                </div>
            </div>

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
                    @if (($notifikasiBelum ?? 0) > 0)
                        <span class="lonceng-badge">{{ $notifikasiBelum }}</span>
                    @endif
                </button>
                <div class="lonceng-panel" id="lonceng-panel" hidden>
                    @forelse ($notifikasi ?? [] as $notif)
                        <div class="lonceng-item {{ $notif->dibaca_at === null ? 'belum-dibaca' : '' }}">
                            <div class="lonceng-isi">
                                <strong>{{ $notif->judul }}</strong>
                                @if ($notif->isi)
                                    <span class="lonceng-teks">{{ $notif->isi }}</span>
                                @endif
                                <span class="lonceng-waktu">{{ $notif->created_at?->diffForHumans() }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="lonceng-kosong">Belum ada notifikasi.</p>
                    @endforelse

                    @if (($notifikasiBelum ?? 0) > 0)
                        <form action="{{ route('notifikasi.tandai-dibaca') }}" method="POST" class="lonceng-aksi">
                            @csrf
                            <button type="submit" class="tombol kecil abu">Tandai dibaca</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Menu mobile (<=720px): satu dropdown untuk semua isi top bar
             KECUALI toggle tema (tetap tombol terpisah di bar, keputusan pemilik).
             Desktop >=721px: tombol & panel disembunyikan via CSS. --}}
        <button type="button"
                class="menu-landing-toggle"
                id="menu-landing-toggle"
                aria-label="Buka menu"
                aria-expanded="false"
                aria-controls="menu-landing">☰</button>

        <div class="menu-landing" id="menu-landing" hidden>
            <nav class="menu-landing-nav">
                <a href="{{ url('/') }}" class="{{ ($aktif ?? '') === 'home' ? 'aktif' : '' }}">Home</a>
                <a href="{{ route('warungku.index') }}" class="{{ ($aktif ?? '') === 'warungku' ? 'aktif' : '' }}">Warungku</a>
                <a href="{{ url('/dokumentasi') }}" class="{{ ($aktif ?? '') === 'dokumentasi' ? 'aktif' : '' }}">Dokumentasi</a>
                <a href="{{ url('/download') }}" class="{{ ($aktif ?? '') === 'download' ? 'aktif' : '' }} tautan-download">Download</a>
            </nav>

            <div class="pembatas-menu-landing"></div>

            {{-- Blok akun/tamu: URL sama dengan versi desktop. --}}
            @if (auth('pengguna')->check())
                <div class="akun-kepala"><strong>{{ auth('pengguna')->user()->nama }}</strong></div>
                <a href="{{ url('/pengaturan') }}" class="akun-item">Pengaturan</a>
                <form action="{{ url('/keluar') }}" method="POST" class="akun-form">
                    @csrf
                    <button type="submit" class="akun-item akun-keluar">Keluar</button>
                </form>
            @else
                <a href="{{ url('/daftar') }}" class="akun-item {{ ($aktif ?? '') === 'daftar' ? 'aktif' : '' }}">Daftar</a>
                <a href="{{ url('/masuk') }}" class="akun-item {{ ($aktif ?? '') === 'masuk' ? 'aktif' : '' }}">Masuk</a>
            @endif

            <div class="pembatas-menu-landing"></div>

            {{-- Akordeon Undangan: isi identik .surat-panel (markup .surat-item +
                 form Terima/Tolak + @csrf tetap utuh; tidak ada logika controller baru). --}}
            <details class="menu-landing-akordeon">
                <summary>Undangan @if (($undanganMenunggu ?? collect())->count() > 0)<span class="lonceng-badge badge-akordeon">{{ $undanganMenunggu->count() }}</span>@endif</summary>
                <div class="menu-landing-akordeon-isi">
                    @forelse ($undanganMenunggu ?? [] as $undangan)
                        <div class="surat-item">
                            <div class="surat-info">
                                <strong>{{ $undangan->warung_nama }}</strong>
                                @if ($undangan->pengundang)
                                    <span class="surat-dari">Diundang {{ $undangan->pengundang }}</span>
                                @endif
                            </div>
                            <div class="surat-aksi">
                                <form action="{{ route('warungku.undangan.terima', $undangan->warung_id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="tombol kecil">Terima</button>
                                </form>
                                <form action="{{ route('warungku.undangan.tolak', $undangan->warung_id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="tombol kecil abu">Tolak</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="surat-kosong">Tidak ada undangan.</p>
                    @endforelse
                </div>
            </details>

            {{-- Akordeon Notifikasi: isi identik .lonceng-panel (.lonceng-item +
                 form Tandai-dibaca + @csrf). --}}
            <details class="menu-landing-akordeon">
                <summary>Notifikasi @if (($notifikasiBelum ?? 0) > 0)<span class="lonceng-badge badge-akordeon">{{ $notifikasiBelum }}</span>@endif</summary>
                <div class="menu-landing-akordeon-isi">
                    @forelse ($notifikasi ?? [] as $notif)
                        <div class="lonceng-item {{ $notif->dibaca_at === null ? 'belum-dibaca' : '' }}">
                            <div class="lonceng-isi">
                                <strong>{{ $notif->judul }}</strong>
                                @if ($notif->isi)
                                    <span class="lonceng-teks">{{ $notif->isi }}</span>
                                @endif
                                <span class="lonceng-waktu">{{ $notif->created_at?->diffForHumans() }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="lonceng-kosong">Belum ada notifikasi.</p>
                    @endforelse
                    @if (($notifikasiBelum ?? 0) > 0)
                        <form action="{{ route('notifikasi.tandai-dibaca') }}" method="POST" class="lonceng-aksi">
                            @csrf
                            <button type="submit" class="tombol kecil abu">Tandai dibaca</button>
                        </form>
                    @endif
                </div>
            </details>
        </div>
    </header>

    @yield('konten')

@php
    $halamanSekarang = '/'.ltrim(request()->path(), '/');
    $sudahUmpanBalik = in_array($halamanSekarang, (array) session('umpan_balik_sudah', []), true)
        || session('umpan_balik_terkirim') === $halamanSekarang;
@endphp
<section class="umpan-balik-halaman" aria-label="Umpan balik halaman">
    <p class="umpan-balik-tanya">Bagaimana pengalamanmu dengan halaman ini?</p>
    @unless($sudahUmpanBalik)
        <form action="{{ url('/umpan-balik') }}" method="POST">
            @csrf
            <input type="hidden" name="halaman" value="{{ $halamanSekarang }}">
            <button type="submit" name="suara" value="suka" class="umpan-balik-tombol" aria-label="Suka, halaman ini membantu">
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/></svg>
            </button>
            <button type="submit" name="suara" value="tidak_suka" class="umpan-balik-tombol" aria-label="Tidak suka, halaman ini kurang membantu">
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 14V2"/><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"/></svg>
            </button>
        </form>
    @else
        <p class="umpan-balik-terima">Terima kasih, masukannya sudah tercatat.</p>
    @endunless
</section>
<footer class="footer-landing">
    <div class="footer-landing-isi">
        <div class="footer-kolom footer-brand">
            <img src="{{ asset('img/warungku-mark.svg') }}" alt="" width="26" height="26">
            <span>Warungku</span>
            <p>Satu akun untuk semua Warungku.</p>
        </div>
        <nav class="footer-kolom" aria-label="Jelajahi">
            <h2 class="footer-judul">Jelajahi</h2>
            <a href="{{ url('/') }}">Home</a>
            <a href="{{ route('warungku.index') }}">Warungku</a>
            <a href="{{ url('/dokumentasi') }}">Dokumentasi</a>
            <a href="{{ url('/download') }}">Download</a>
        </nav>
        <nav class="footer-kolom" aria-label="Akun">
            <h2 class="footer-judul">Akun</h2>
            <a href="{{ url('/daftar') }}">Daftar</a>
            <a href="{{ url('/masuk') }}">Masuk</a>
        </nav>
        <div class="footer-kolom footer-kontak">
            <h2 class="footer-judul">Kontak</h2>
            <a href="mailto:mlrasyidnibros@gmail.com">mlrasyidnibros@gmail.com</a>
            <a href="tel:+62-815-7322-8070">0815-7322-8070</a>
        </div>
    </div>
    <div class="footer-landing-bawah">
        <span>© {{ date('Y') }} Warungku</span>
        <nav class="footer-legal" aria-label="Legal">
            <a href="{{ url('/privasi') }}">Privasi</a>
            <a href="{{ url('/syarat') }}">Syarat</a>
        </nav>
    </div>
</footer>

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

    {{-- Toggle dropdown Surat: pola sama dengan lonceng — klik tombol
         membuka/menutup, klik di luar menutup, Escape menutup. Panel
         ditutup default (atribut hidden). --}}
    <script>
        (function () {
            var btn = document.getElementById('surat-btn');
            var panel = document.getElementById('surat-panel');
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

    {{-- Toggle menu mobile: klik tombol buka/tutup #menu-landing, klik luar
         menutup, Escape menutup, klik tautan menutup. NO-OP di >=721px:
         tombol & panel display:none, jadi getBoundingClientRect == 0 dan
         klik tak mungkin terjadi; guard tambahan bukan kebutuhan. --}}
    <script>
        (function () {
            var btn = document.getElementById('menu-landing-toggle');
            var panel = document.getElementById('menu-landing');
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
                if (e.target.closest('a')) tutup();  // klik tautan nav → tutup
            });

            document.addEventListener('click', tutup);

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') tutup();
            });
        })();
    </script>

    {{-- Toggle tema di top-bar (samping lonceng): bulan saat gelap, matahari
         saat terang. Menulis data-tema + localStorage['warungku-tema'] —
         perilaku & kunci storage sama dengan panel/pengaturan lama. --}}
    <script>
        (function () {
            var btn = document.getElementById('tema-toggle-landing');
            if (!btn) return;

            function temasSekarang() {
                return document.documentElement.dataset.tema === 'gelap' ? 'gelap' : 'terang';
            }

            function sinkronAria() {
                btn.setAttribute('aria-pressed', temasSekarang() === 'gelap' ? 'true' : 'false');
            }

            btn.addEventListener('click', function () {
                var baru = temasSekarang() === 'gelap' ? 'terang' : 'gelap';
                document.documentElement.dataset.tema = baru;
                try {
                    localStorage.setItem('warungku-tema', baru);
                } catch (e) { /* localStorage bisa diblokir; abaikan */ }
                sinkronAria();
            });

            sinkronAria();
        })();
    </script>

    @stack('skrip')
</body>
</html>
