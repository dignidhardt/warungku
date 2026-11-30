@extends('layouts.landing')

@section('judul', 'Pengaturan')

@section('konten')
    {{-- Container PATOKAN yang sama dengan laman Tutup Buku (jangan buat
         lebar baru). Satu kartu berisi blok Tema lalu blok Akun. --}}
    <div class="kontainer-patokan">
        <div class="kartu">
            <h3>Pengaturan</h3>

            {{-- Blok Tema: segmented control GELAP | TERANG. Keadaan aktif
                 dibaca dari <html data-tema> oleh skrip di bawah saat load. --}}
            <div class="pengaturan-blok">
                <div class="pengaturan-label">Tema Tampilan</div>
                <div class="segmen-tema" id="segmen-tema" role="group" aria-label="Tema tampilan">
                    <button type="button" class="segmen-opsi" data-tema-nilai="gelap">Gelap</button>
                    <button type="button" class="segmen-opsi" data-tema-nilai="terang">Terang</button>
                </div>
            </div>

            {{-- Blok Akun: nama, UID (dengan tombol Salin), telepon, email. --}}
            <div class="pengaturan-blok">
                <div class="pengaturan-label">Akun</div>

                <div class="baris-data">
                    <span class="redup">Nama</span>
                    <strong>{{ $pengguna->nama }}</strong>
                </div>

                <div class="baris-data">
                    <span class="redup">UID</span>
                    <span class="baris-salin">
                        <code class="nilai-uid" id="nilai-uid">{{ $pengguna->uid }}</code>
                        <button type="button"
                                class="tombol kecil abu"
                                id="tombol-salin"
                                data-uid="{{ $pengguna->uid }}">Salin</button>
                    </span>
                </div>

                <div class="baris-data">
                    <span class="redup">Telepon</span>
                    <span>{{ $pengguna->telepon }}</span>
                </div>

                <div class="baris-data">
                    <span class="redup">Email</span>
                    <span>{{ filled($pengguna->email) ? $pengguna->email : '-' }}</span>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';

        // --- Toggle tema ---
        var segmen = document.getElementById('segmen-tema');

        function terapkan(nilai) {
            document.documentElement.dataset.tema = nilai;
            try {
                localStorage.setItem('warungku-tema', nilai);
            } catch (e) { /* localStorage bisa diblokir; abaikan diam-diam */ }
            tandaiAktif(nilai);
        }

        function tandaiAktif(nilai) {
            if (!segmen) return;
            segmen.querySelectorAll('.segmen-opsi').forEach(function (btn) {
                btn.classList.toggle('aktif', btn.dataset.temaNilai === nilai);
            });
        }

        if (segmen) {
            // Keadaan awal dibaca dari <html data-tema> (sudah diisi _tema).
            tandaiAktif(document.documentElement.dataset.tema);

            segmen.querySelectorAll('.segmen-opsi').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    terapkan(btn.dataset.temaNilai);
                });
            });
        }

        // --- Tombol Salin UID ---
        var tombolSalin = document.getElementById('tombol-salin');

        if (tombolSalin) {
            tombolSalin.addEventListener('click', function () {
                var teks = tombolSalin.dataset.uid || '';
                var selesai = function () {
                    var labelAsli = 'Salin';
                    tombolSalin.textContent = 'Tersalin ✓';
                    setTimeout(function () {
                        tombolSalin.textContent = labelAsli;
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

        // Fallback clipboard untuk browser/peramban lama: pilih teks di
        // elemen sementara lalu jalankan execCommand('copy').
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
    })();
    </script>
@endsection
