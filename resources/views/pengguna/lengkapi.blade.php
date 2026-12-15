<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Lengkapi Data — {{ config('warungku.nama_toko') }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
</head>
<body class="halaman-auth">
    <div class="kotak-auth kotak-auth-lebar">
        <img src="{{ asset('img/warungku-mark-putih.svg') }}" class="logo-auth" alt="" aria-hidden="true">
        <h1>Lengkapi data akun</h1>

        @if (session('error'))
            <div class="pesan galat">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="pesan galat">{{ $errors->first() }}</div>
        @endif

        <form action="{{ route('pengguna.daftar.lengkapi.simpan') }}" method="POST">
            @csrf

            <div class="bidang">
                <label for="email">Email (dari Google)</label>
                <input type="email" id="email" value="{{ $email }}" readonly>
                <span class="badge-verif">&#10003; terverifikasi</span>
            </div>

            <div class="bidang">
                <label for="nama">Nama</label>
                <input type="text" id="nama" name="nama" value="{{ old('nama', $nama) }}"
                       required autofocus autocomplete="name" placeholder="Nama lengkap">
            </div>

            <div class="bidang">
                <label for="telepon">Nomor Telepon (WhatsApp)</label>
                <input type="tel" id="telepon" name="telepon" value="{{ old('telepon') }}"
                       required autocomplete="tel" placeholder="0812 3456 7890">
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

            <button type="submit" class="tombol blok masuk">Selesaikan Pendaftaran</button>
        </form>

        <p class="tautan-bawah">
            Sudah punya akun? <a href="{{ route('pengguna.masuk') }}">Masuk di sini</a>
        </p>
    </div>
</body>
</html>
