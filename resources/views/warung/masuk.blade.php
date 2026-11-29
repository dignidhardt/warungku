<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk Warung — {{ config('warungku.nama_toko') }}</title>
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
</head>
<body class="halaman-auth">
    <div class="kotak-auth">
        <h1>{{ config('warungku.nama_toko') }}</h1>
        <p class="sub">Masuk ke akun warung Anda</p>

        @if (session('error'))
            <div class="pesan galat">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="pesan galat">{{ $errors->first() }}</div>
        @endif

        <form action="{{ route('warung.masuk.attempt') }}" method="POST">
            @csrf

            <div class="bidang">
                <label for="nama">Nama Warung</label>
                <input type="text"
                       id="nama"
                       name="nama"
                       value="{{ old('nama') }}"
                       required
                       autofocus
                       autocomplete="organization"
                       placeholder="Warung Adi">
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

            <a href="{{ route('warung.google') }}" class="tombol-google">
                <span class="ikon-g" aria-hidden="true">G</span>
                Login dengan Google
            </a>
        @endif

        <p class="tautan-bawah">
            Belum punya warung? <a href="{{ route('warung.daftar') }}">Daftar di sini</a>
        </p>
    </div>
</body>
</html>
