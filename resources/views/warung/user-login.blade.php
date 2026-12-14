<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login User — {{ $warung->nama }}</title>
    @include('layouts._tema')
    <link rel="stylesheet" href="{{ asset('css/warungku.css') }}">
    @include('layouts._favicon')
</head>
<body class="halaman-auth">
    <div class="panel-user-wrap">
        {{-- Kiri: login user (admin/kasir/gudang) --}}
        <div class="kotak-auth">
            <div class="kepala-warung">
                <span class="lencana hijau">{{ $warung->nama }}</span>
                <form action="{{ route('warung.keluar') }}" method="POST">
                    @csrf
                    <button type="submit" class="tombol kecil abu">Ganti warung</button>
                </form>
            </div>

            <h1>Masuk ke {{ config('warungku.nama_toko') }}</h1>
            <p class="sub">Masuk sebagai admin, kasir, atau gudang</p>

            @if (session('success'))
                <div class="pesan sukses">
                    {{ session('success') }}
                    @if (session('username_admin_pertama'))
                        <br>Akun admin pertama: <strong>{{ session('username_admin_pertama') }}</strong>
                        (password = password warung).
                    @endif
                </div>
            @endif

            @if ($errors->any())
                <div class="pesan galat">{{ $errors->first() }}</div>
            @endif

            <form action="{{ route('warung.user.login.attempt') }}" method="POST">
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
        </div>

        {{-- Kanan: panel log login 10 terbaru --}}
        <div class="kartu panel-log">
            <h3>Log Login Terbaru</h3>
            <p class="redup kecil">10 aktivitas login terakhir di warung ini.</p>

            <div class="tabel-bungkus">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>User / Role</th>
                            <th>Jam</th>
                            <th>Tanggal</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td>
                                    @if ($log->role === 'warung')
                                        <strong>Akun Warung</strong>
                                        <span class="lencana hijau kecil">warung</span>
                                    @else
                                        <strong>{{ $log->user?->name ?? 'User dihapus' }}</strong>
                                        <span class="lencana {{ $log->role === 'admin' ? 'biru' : ($log->role === 'gudang' ? 'hijau' : 'abu') }}">
                                            {{ $log->role }}
                                        </span>
                                    @endif
                                </td>
                                <td>{{ $log->logged_in_at?->format('H:i') }}</td>
                                <td>{{ $log->logged_in_at?->format('d/m/Y') }}</td>
                                <td>{{ $log->ip }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="kosong">Belum ada aktivitas login.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
