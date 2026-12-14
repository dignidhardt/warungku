<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — {{ config('warungku.nama_toko') }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #0D9D8D 0%, #0B7E72 100%);
            padding: 20px;
        }
        .kotak-login {
            width: 100%;
            max-width: 400px;
            background: var(--putih);
            padding: 36px 32px;
            border-radius: 14px;
            box-shadow: 0 18px 40px rgba(0, 0, 0, .25);
        }
        .kotak-login h1 {
            font-size: 21px;
            color: var(--teks);
            text-align: center;
            margin-bottom: 4px;
        }
        .kotak-login p.sub {
            text-align: center;
            color: var(--abu);
            font-size: 13px;
            margin-bottom: 24px;
        }
        .kotak-login .masuk {
            width: 100%;
            height: 44px;
            margin-top: 6px;
        }
        .ingat {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            font-size: 13px;
            color: var(--label-tabel);
        }
        .ingat input { width: 16px; height: 16px; }
        .pemisah {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0 16px;
            color: var(--abu);
            font-size: 12px;
        }
        .pemisah::before,
        .pemisah::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--garis);
        }
        .tombol-google {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            height: 44px;
            border: 1px solid var(--garis);
            border-radius: var(--radius-tombol);
            background: var(--putih);
            color: var(--teks);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background .15s, border-color .15s, box-shadow .15s;
        }
        .tombol-google:hover {
            background: var(--latar);
            border-color: var(--garis-teguh);
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
            text-decoration: none;
        }
        /* Ikon "G" memakai teks berwarna di dalam bulatan: tidak butuh
           gambar maupun CDN, sehingga login tetap ringan dan offline-safe. */
        .tombol-google .ikon-g {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            border: 1px solid var(--garis);
            background: var(--latar-lembut-2);
            color: #4285f4;
            font-size: 15px;
            font-weight: 800;
            line-height: 1;
        }
        .petunjuk-google {
            margin-top: 12px;
            text-align: center;
            color: var(--abu);
            font-size: 12px;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <div class="kotak-login">
        <h1>{{ config('warungku.nama_toko') }}</h1>
        <p class="sub">Masuk untuk mulai mencatat penjualan</p>

        {{-- Kesalahan validasi maupun kredensial salah tampil di sini. --}}
        @if ($errors->any())
            <div class="pesan galat">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Notice multi-tenant: bila belum ada sesi warung dan user belum
             login, sarankan memilih warung dulu. TIDAK memaksa — admin lama
             tetap boleh login langsung (dianggap warung dari users.warung_id). --}}
        @if (! auth()->check() && ! auth()->guard('warung')->check())
            <div class="pesan info">
                Pilih/masuk warung dulu lewat
                <a href="{{ route('warung.masuk') }}">halaman warung</a>.
                Admin lama tetap bisa login langsung di sini.
            </div>
        @endif

        <form action="{{ route('login.attempt') }}" method="POST">
            @csrf

            <div class="bidang">
                <label for="identifier">Username atau Email</label>
                <input type="text"
                       id="identifier"
                       name="identifier"
                       value="{{ old('identifier') }}"
                       required
                       autofocus
                       autocomplete="username"
                       placeholder="admin">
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

            <label class="ingat">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                Ingat saya di perangkat ini
            </label>

            <button type="submit" class="tombol blok masuk">Masuk</button>
        </form>

        <div class="pemisah">atau</div>

        <a href="{{ route('auth.google') }}" class="tombol-google">
            <span class="ikon-g" aria-hidden="true">G</span>
            Login dengan Google
        </a>
        <p class="petunjuk-google">Login cepat pakai akun Google yang emailnya terdaftar.</p>
    </div>
</body>
</html>
