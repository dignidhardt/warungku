<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Daftar — {{ config('warungku.nama_toko') }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
</head>
<body class="halaman-auth">
    <div class="kotak-auth kotak-auth-lebar">
        <h1>{{ config('warungku.nama_toko') }}</h1>
        <p class="sub">Daftar akun pengguna</p>

        @if (session('error'))
            <div class="pesan galat">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="pesan galat">{{ $errors->first() }}</div>
        @endif

        {{-- URL endpoint ditempel di data-* agar skrip tidak perlu
             menginterpolasi nilai Blade ke dalam string JS. --}}
        <form action="{{ route('pengguna.daftar.simpan') }}" method="POST" id="form-daftar"
              data-url-otp-kirim="{{ route('otp.kirim') }}"
              data-url-otp-periksa="{{ route('pengguna.otp.periksa') }}"
              data-url-verif-google="{{ route('warung.google.verifikasi') }}">
            @csrf

            <div class="bidang">
                <label for="nama">Nama</label>
                <input type="text" id="nama" name="nama" value="{{ old('nama') }}"
                       required autofocus autocomplete="name" placeholder="Nama lengkap">
            </div>

            <div class="bidang">
                <label for="telepon">Nomor Telepon (WhatsApp)</label>
                <div class="baris-verifikasi">
                    <input type="tel" id="telepon" name="telepon" value="{{ old('telepon', $teleponTerverifikasi) }}"
                           required autocomplete="tel" placeholder="0812 3456 7890"
                           @if ($teleponTerverifikasi) readonly @endif>
                    <button type="button" class="tombol kecil abu" id="tombol-kirim-otp"
                            @if ($teleponTerverifikasi) hidden @endif>Verifikasi</button>
                </div>
                <span class="badge-verif" id="badge-telepon" @if (! $teleponTerverifikasi) hidden @endif>&#10003; terverifikasi</span>

                <div class="baris-otp" id="baris-otp" hidden>
                    <input type="text" id="kode-otp" name="kode" inputmode="numeric" maxlength="6" placeholder="Kode OTP 6 digit">
                    <button type="button" class="tombol kecil" id="tombol-periksa-otp">Periksa OTP</button>
                </div>
                <div class="bantuan" id="pesan-otp"></div>
            </div>

            <div class="bidang">
                <label for="email">Email (boleh kosong)</label>
                <div class="baris-verifikasi">
                    <input type="email" id="email" name="email" value="{{ old('email', $emailTerverifikasi) }}"
                           @if ($emailTerverifikasi) readonly @endif autocomplete="email" placeholder="nama@contoh.com">
                    <button type="button" class="tombol kecil abu" id="tombol-verif-email"
                            @if ($emailTerverifikasi) hidden @endif>Verifikasi</button>
                </div>
                <span class="badge-verif" id="badge-email" @if (! $emailTerverifikasi) hidden @endif>&#10003; terverifikasi</span>
                <div class="bantuan">Verifikasi email lewat akun Google (opsional).</div>
            </div>

            <div class="baris-form">
                <div class="bidang">
                    <label for="password">Kata Sandi</label>
                    <input type="password" id="password" name="password" required
                           autocomplete="new-password" placeholder="Minimal 8 karakter">
                </div>
                <div class="bidang">
                    <label for="password_confirmation">Konfirmasi Kata Sandi</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required
                           autocomplete="new-password" placeholder="Ulangi kata sandi">
                </div>
            </div>

            <button type="submit" class="tombol blok masuk">Daftar</button>
        </form>

        <p class="tautan-bawah">
            Sudah punya akun? <a href="{{ route('pengguna.masuk') }}">Masuk di sini</a>
        </p>
    </div>

    <script>
    (function () {
        'use strict';

        var form = document.getElementById('form-daftar');
        var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var urlOtpKirim = form.dataset.urlOtpKirim;
        var urlOtpPeriksa = form.dataset.urlOtpPeriksa;
        var urlVerifGoogle = form.dataset.urlVerifGoogle;

        var inputTelepon = document.getElementById('telepon');
        var inputEmail = document.getElementById('email');
        var badgeTelepon = document.getElementById('badge-telepon');
        var badgeEmail = document.getElementById('badge-email');
        var barisOtp = document.getElementById('baris-otp');
        var kodeOtp = document.getElementById('kode-otp');
        var pesanOtp = document.getElementById('pesan-otp');
        var tombolKirim = document.getElementById('tombol-kirim-otp');
        var tombolPeriksa = document.getElementById('tombol-periksa-otp');
        var tombolVerifEmail = document.getElementById('tombol-verif-email');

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

        // --- OTP telepon ---
        tombolKirim.addEventListener('click', function () {
            pesanOtp.textContent = '';
            kirimJson(urlOtpKirim, { telepon: inputTelepon.value })
                .then(function (hasil) {
                    // Pesan server memuat "Coba lagi dalam N detik." saat kena
                    // cooldown — sama seperti versi lama.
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
            kirimJson(urlOtpPeriksa, {
                telepon: inputTelepon.value,
                kode: kodeOtp.value
            }).then(function (hasil) {
                pesanOtp.textContent = hasil.data.message || '';
                if (hasil.ok) {
                    badgeTelepon.hidden = false;
                    barisOtp.hidden = true;
                    inputTelepon.readOnly = true;
                    tombolKirim.hidden = true;
                }
            }).catch(function () { pesanOtp.textContent = 'Gagal memeriksa kode. Coba lagi.'; });
        });

        // Nomor diubah setelah verifikasi: buang status terverifikasi supaya
        // nomor baru tidak ikut dianggap sah.
        inputTelepon.addEventListener('input', function () {
            if (!inputTelepon.readOnly) {
                badgeTelepon.hidden = true;
            }
        });

        // --- Verifikasi email lewat popup Google ---
        var jendelaPopup = null;

        tombolVerifEmail.addEventListener('click', function () {
            var lebar = 520;
            var tinggi = 640;
            var kiri = (window.screen.width - lebar) / 2;
            var atas = (window.screen.height - tinggi) / 2;
            jendelaPopup = window.open(
                urlVerifGoogle,
                'verifikasi-google',
                'width=' + lebar + ',height=' + tinggi + ',left=' + kiri + ',top=' + atas
            );
        });

        // Popup mengirim hasil lewat postMessage. Hanya terima dari origin
        // aplikasi ini, DAN dari jendela popup yang kita buka sendiri, serta
        // hanya payload yang bentuknya dikenal.
        window.addEventListener('message', function (event) {
            if (event.origin !== window.location.origin) {
                return;
            }

            if (jendelaPopup === null || event.source !== jendelaPopup) {
                return;
            }

            var data = event.data || {};

            if (data.tipe === 'warung-email-terverifikasi' && data.email) {
                inputEmail.value = data.email;
                inputEmail.readOnly = true;
                badgeEmail.hidden = false;
                tombolVerifEmail.hidden = true;
            } else if (data.tipe === 'warung-email-gagal') {
                pesanOtp.textContent = data.pesan || 'Verifikasi email gagal.';
            }
        });

        // Email diubah manual setelah terverifikasi: buang badge agar isian
        // yang berbeda tidak lolos sebagai email terverifikasi.
        inputEmail.addEventListener('input', function () {
            if (!inputEmail.readOnly) {
                badgeEmail.hidden = true;
            }
        });
    })();
    </script>
</body>
</html>
