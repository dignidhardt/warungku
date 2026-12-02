@extends('layouts.landing')

@section('judul', 'Pengaturan')

@section('konten')
    {{-- Container PATOKAN yang sama dengan laman Warungku/Tutup Buku.
         Toggle tema TIDAK lagi di sini: sejak S4 tombol bulan/matahari ada
         di top-bar landing (berlaku global). Laman ini murni data akun. --}}
    <div class="kontainer-patokan kontainer-pengaturan">
        <div class="kartu">
            <div class="judul-panel judul-pengaturan judul-bergaris">
                <h3>Pengaturan</h3>
            </div>

            @if (session('success'))
                <div class="pesan sukses">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="pesan galat">{{ $errors->first() }}</div>
            @endif

            <div class="pengaturan-akun">
                {{-- ---------- Nama ---------- --}}
                <div class="baris-akun">
                    <div class="baris-data">
                        <span class="redup">Nama</span>
                        <span class="nilai-akun">
                            <strong id="nilai-nama">{{ $pengguna->nama }}</strong>
                            <button type="button"
                                    class="tombol-ikon-baris"
                                    data-edit-toggle="nama"
                                    aria-label="Ubah nama"
                                    aria-expanded="false"
                                    aria-controls="edit-nama">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9"></path>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                </svg>
                            </button>
                        </span>
                    </div>

                    <div class="edit-baris" id="edit-nama" hidden>
                        <form action="{{ route('pengaturan.nama') }}" method="POST" class="form-baris">
                            @csrf
                            <input type="text" name="nama" value="{{ $pengguna->nama }}"
                                   maxlength="100" required autocomplete="name">
                            <button type="submit" class="tombol kecil">Simpan</button>
                            <button type="button" class="tombol kecil abu" data-tutup>Batal</button>
                        </form>
                    </div>
                </div>

                {{-- ---------- UID ---------- --}}
                <div class="baris-akun">
                    <div class="baris-data">
                        <span class="redup">UID</span>
                        <span class="nilai-akun">
                            <code class="nilai-uid" id="nilai-uid">{{ $pengguna->uid }}</code>
                            <button type="button"
                                    class="tombol-ikon-baris"
                                    id="tombol-salin"
                                    data-uid="{{ $pengguna->uid }}"
                                    aria-label="Salin UID">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" aria-hidden="true">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                            </button>
                        </span>
                    </div>
                </div>

                {{-- ---------- Telepon ---------- --}}
                <div class="baris-akun">
                    <div class="baris-data">
                        <span class="redup">Telepon</span>
                        <span class="nilai-akun">
                            <span id="nilai-telepon">{{ $pengguna->telepon }}</span>

                            @if ($teleponTerverifikasi)
                                <span class="badge-verif" title="Nomor terverifikasi">&#10003; terverifikasi</span>
                            @else
                                <button type="button" class="tombol kecil abu aksi-verif-telepon">Verifikasi</button>
                            @endif

                            <button type="button"
                                    class="tombol-ikon-baris"
                                    data-edit-toggle="telepon"
                                    aria-label="Ubah telepon"
                                    aria-expanded="false"
                                    aria-controls="edit-telepon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9"></path>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                </svg>
                            </button>
                        </span>
                    </div>

                    {{-- Form ubah telepon: isi nomor baru -> Kirim OTP -> Periksa OTP.
                         Nomor lama UTUH sampai verifikasi sukses (server hanya
                         menulis kolom `telepon` di endpoint periksa). URL endpoint
                         ditempel di data-* agar JS tidak menginterpolasi Blade. --}}
                    <div class="edit-baris" id="edit-telepon" hidden
                         data-url-kirim="{{ route('pengaturan.telepon.kirim') }}"
                         data-url-periksa="{{ route('pengaturan.telepon.periksa') }}">
                        <div class="baris-verifikasi">
                            <input type="tel" id="input-telepon" name="telepon"
                                   value="{{ $pengguna->telepon }}" autocomplete="tel"
                                   placeholder="0812 3456 7890">
                            <button type="button" class="tombol kecil abu" id="tombol-kirim-otp">Kirim OTP</button>
                        </div>

                        <div class="baris-otp" id="baris-otp" hidden>
                            <input type="text" id="kode-otp" inputmode="numeric" maxlength="6"
                                   placeholder="Kode OTP 6 digit">
                            <button type="button" class="tombol kecil" id="tombol-periksa-otp">Periksa OTP</button>
                        </div>

                        <div class="bantuan" id="pesan-otp"></div>
                        <div class="flex">
                            <button type="button" class="tombol kecil abu" data-tutup>Batal</button>
                        </div>
                    </div>
                </div>

                {{-- ---------- Email ---------- --}}
                <div class="baris-akun">
                    <div class="baris-data">
                        <span class="redup">Email</span>
                        <span class="nilai-akun">
                            <span id="nilai-email">{{ filled($pengguna->email) ? $pengguna->email : '-' }}</span>

                            @if ($emailTerverifikasi)
                                <span class="badge-verif" title="Email terverifikasi">&#10003; terverifikasi</span>
                            @else
                                <button type="button" class="tombol kecil abu aksi-verif-email">Verifikasi</button>
                            @endif

                            <button type="button"
                                    class="tombol-ikon-baris"
                                    data-edit-toggle="email"
                                    aria-label="Ubah email"
                                    aria-expanded="false"
                                    aria-controls="edit-email">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9"></path>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                </svg>
                            </button>
                        </span>
                    </div>

                    {{-- Ubah email HANYA lewat verifikasi Google: tombol Verifikasi
                         membuka popup OAuth eksisting; callback mengisi email yang
                         sudah TERVERIFIKASI lewat postMessage, lalu form ini
                         disubmit otomatis (server memvalidasi marker sesi). --}}
                    <div class="edit-baris" id="edit-email" hidden
                         data-url-verif="{{ route('warung.google.verifikasi') }}">
                        <form action="{{ route('pengaturan.email') }}" method="POST" id="form-email">
                            @csrf
                            <input type="hidden" name="email" id="input-email"
                                   value="{{ $pengguna->email }}">
                        </form>

                        <div class="baris-verifikasi">
                            <input type="email" id="tampil-email" readonly
                                   value="{{ $pengguna->email }}" placeholder="Belum ada email">
                            {{-- Kelas beda dari tombol baris utama (.aksi-verif-email):
                                 tombol ini milik alur ubah email, jadi laman
                                 terverifikasi tidak boleh "berisi" tombol verifikasi
                                 di HTML-nya (dicek test). --}}
                            <button type="button" class="tombol kecil abu verifikasi-email-baru">Verifikasi</button>
                        </div>

                        <span class="badge-verif" id="badge-email" hidden>&#10003; terverifikasi</span>
                        <div class="bantuan" id="pesan-email">Email baru wajib diverifikasi lewat akun Google.</div>
                        <div class="flex">
                            <button type="button" class="tombol kecil abu" data-tutup>Batal</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';

        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';

        // --- Buka/tutup form edit per baris (pena) ---
        var tombolEdit = document.querySelectorAll('[data-edit-toggle]');
        var panelTerbuka = null;

        function tutupPanel() {
            if (!panelTerbuka) return;
            panelTerbuka.panel.hidden = true;
            panelTerbuka.tombol.setAttribute('aria-expanded', 'false');
            panelTerbuka = null;
        }

        Array.prototype.forEach.call(tombolEdit, function (tombol) {
            var nama = tombol.getAttribute('data-edit-toggle');
            var panel = document.getElementById('edit-' + nama);
            if (!panel) return;

            tombol.addEventListener('click', function () {
                var akanBuka = panel.hidden;

                // Satu panel terbuka pada satu waktu supaya tidak saling tumpuk.
                if (panelTerbuka && panelTerbuka.panel !== panel) {
                    panelTerbuka.panel.hidden = true;
                    panelTerbuka.tombol.setAttribute('aria-expanded', 'false');
                }

                panel.hidden = !akanBuka;
                tombol.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');
                panelTerbuka = akanBuka ? { panel: panel, tombol: tombol } : null;

                if (akanBuka) {
                    var fokus = panel.querySelector('input:not([type="hidden"])');
                    if (fokus) fokus.focus();
                }
            });
        });

        // Tombol Batal di tiap panel.
        Array.prototype.forEach.call(document.querySelectorAll('[data-tutup]'), function (btn) {
            btn.addEventListener('click', function () {
                var panel = btn.closest('.edit-baris');
                if (panel) {
                    panel.hidden = true;
                }
                tutupPanel();
            });
        });

        // --- Salin UID lewat ikon clipboard ---
        var tombolSalin = document.getElementById('tombol-salin');

        if (tombolSalin) {
            tombolSalin.addEventListener('click', function () {
                var teks = tombolSalin.dataset.uid || '';
                var selesai = function () {
                    var ariaAsli = tombolSalin.getAttribute('aria-label');
                    tombolSalin.setAttribute('aria-label', 'Tersalin');
                    setTimeout(function () {
                        tombolSalin.setAttribute('aria-label', ariaAsli || 'Salin UID');
                    }, 1500);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(teks).then(selesai).catch(function () {
                        salinManual(teks, selesai);
                    });
                } else {
                    salinManual(teks, selesai);
                }
            });
        }

        // Fallback clipboard untuk browser/peramban lama.
        function salinManual(teks, selesai) {
            try {
                var area = document.createElement('textarea');
                area.value = teks;
                area.setAttribute('readonly', '');
                area.style.position = 'absolute';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                document.body.removeChild(area);
                selesai();
            } catch (e) { /* gagal salin bukan galat fatal */ }
        }

        // --- Ubah telepon via OTP ---
        var panelTelepon = document.getElementById('edit-telepon');

        if (panelTelepon) {
            var urlKirim = panelTelepon.dataset.urlKirim;
            var urlPeriksa = panelTelepon.dataset.urlPeriksa;
            var inputTelepon = document.getElementById('input-telepon');
            var barisOtp = document.getElementById('baris-otp');
            var kodeOtp = document.getElementById('kode-otp');
            var pesanOtp = document.getElementById('pesan-otp');
            var tombolKirim = document.getElementById('tombol-kirim-otp');
            var tombolPeriksa = document.getElementById('tombol-periksa-otp');

            function kirimJson(url, data) {
                return fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify(data)
                }).then(function (r) {
                    return r.json().then(function (j) { return { ok: r.ok, data: j }; });
                });
            }

            // Tombol "Verifikasi" telepon (bila nomor belum terverifikasi)
            // membuka panel ubah telepon — satu-satunya jalur verifikasi nomor
            // adalah OTP ke nomor baru.
            var tombolVerifTelepon = document.querySelector('.aksi-verif-telepon');
            if (tombolVerifTelepon) {
                tombolVerifTelepon.addEventListener('click', function () {
                    if (panelTelepon.hidden) {
                        panelTelepon.hidden = false;
                        inputTelepon.focus();
                    }
                });
            }

            tombolKirim.addEventListener('click', function () {
                pesanOtp.textContent = '';
                kirimJson(urlKirim, { telepon: inputTelepon.value })
                    .then(function (hasil) {
                        pesanOtp.textContent = hasil.data.message || '';
                        if (hasil.ok) {
                            barisOtp.hidden = false;
                            kodeOtp.focus();
                        }
                    })
                    .catch(function () { pesanOtp.textContent = 'Gagal mengirim kode. Coba lagi.'; });
            });

            tombolPeriksa.addEventListener('click', function () {
                pesanOtp.textContent = '';
                kirimJson(urlPeriksa, {
                    telepon: inputTelepon.value,
                    kode: kodeOtp.value
                }).then(function (hasil) {
                    pesanOtp.textContent = hasil.data.message || '';
                    if (hasil.ok) {
                        // Nomor baru tersimpan: muat ulang supaya baris & badge
                        // menampilkan nomor terbaru dari server.
                        window.location.reload();
                    }
                }).catch(function () { pesanOtp.textContent = 'Gagal memeriksa kode. Coba lagi.'; });
            });
        }

        // --- Ubah email via popup Google ---
        var panelEmail = document.getElementById('edit-email');
        var jendelaPopup = null;

        if (panelEmail) {
            var urlVerif = panelEmail.dataset.urlVerif;
            var formEmail = document.getElementById('form-email');
            var inputEmail = document.getElementById('input-email');
            var tampilEmail = document.getElementById('tampil-email');
            var badgeEmail = document.getElementById('badge-email');
            var pesanEmail = document.getElementById('pesan-email');

            var bukaPopup = function () {
                var lebar = 520;
                var tinggi = 640;
                var kiri = (window.screen.width - lebar) / 2;
                var atas = (window.screen.height - tinggi) / 2;
                jendelaPopup = window.open(
                    urlVerif,
                    'verifikasi-google',
                    'width=' + lebar + ',height=' + tinggi + ',left=' + kiri + ',top=' + atas
                );
            };

            // Tombol Verifikasi (di baris maupun di panel) membuka popup yang sama.
            Array.prototype.forEach.call(document.querySelectorAll('.aksi-verif-email, .verifikasi-email-baru'), function (btn) {
                btn.addEventListener('click', function () {
                    // Pastikan panel terlihat supaya hasil verifikasi tampak.
                    if (panelEmail.hidden) {
                        panelEmail.hidden = false;
                    }
                    bukaPopup();
                });
            });

            // Hasil popup hanya diterima dari origin ini DAN dari jendela yang
            // kita buka sendiri, lalu form disubmit otomatis. Server memvalidasi
            // marker sesi (`pengguna.verifikasi.email`) sebelum menyimpan.
            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) return;
                if (jendelaPopup === null || event.source !== jendelaPopup) return;

                var data = event.data || {};

                if (data.tipe === 'warung-email-terverifikasi' && data.email) {
                    inputEmail.value = data.email;
                    tampilEmail.value = data.email;
                    badgeEmail.hidden = false;
                    pesanEmail.textContent = 'Email terverifikasi. Menyimpan...';
                    formEmail.submit();
                } else if (data.tipe === 'warung-email-gagal') {
                    pesanEmail.textContent = data.pesan || 'Verifikasi email gagal.';
                }
            });
        }
    })();
    </script>
@endsection
