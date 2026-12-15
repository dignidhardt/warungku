<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — {{ config('warungku.nama_toko') }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
</head>
<body class="halaman-auth">
    <div class="kotak-auth">
        <img src="{{ asset('img/warungku-mark-putih.svg') }}" class="logo-auth" alt="" aria-hidden="true">
        <h1>Masuk ke akun Anda</h1>

        @if (session('error'))
            <div class="pesan galat">{{ session('error') }}</div>
        @endif

        @if (session('success'))
            <div class="pesan sukses">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="pesan galat">{{ $errors->first() }}</div>
        @endif

        <form action="{{ route('pengguna.masuk.attempt') }}" method="POST">
            @csrf

            <div class="bidang">
                <label for="identifier">Telepon atau Email</label>
                <input type="text"
                       id="identifier"
                       name="identifier"
                       value="{{ old('identifier') }}"
                       required
                       autofocus
                       autocomplete="username"
                       placeholder="0812 3456 7890 / nama@contoh.com">
            </div>

            <div class="bidang">
                <label for="password">Kata Sandi</label>
                <input type="password"
                       id="password"
                       name="password"
                       required
                       autocomplete="current-password"
                       placeholder="••••••••">
            </div>

            <button type="submit" class="tombol blok masuk">Masuk</button>
        </form>

        @if (filled(config('services.google.client_id')))
            <div class="pemisah">atau</div>

            <a href="{{ route('pengguna.google') }}" class="tombol-google">
                <span class="ikon-g" aria-hidden="true">G</span>
                Login dengan Google
            </a>
        @endif

        <p class="tautan-bawah">
            Belum punya akun? <a href="{{ route('pengguna.daftar') }}">Daftar di sini</a>
        </p>
    </div>
</body>
</html>
