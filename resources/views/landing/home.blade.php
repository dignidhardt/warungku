@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    {{-- Hero: satu-satunya isi Home untuk sementara. Pemilik meminta isi
         halaman dikosongkan dulu, jadi setelah hero tidak ada konten lain. --}}
    <section class="hero-landing">
        <div class="hero-landing-isi">
            @if (auth('pengguna')->check())
                {{-- Pengguna sudah login: sapaan singkat + pintasan ke tab
                     Warungku (rute dibuat di sesi S4; url() agar aman). --}}
                <h1>Halo, {{ auth('pengguna')->user()->nama }}</h1>
                <p>Satu akun untuk semua warungmu.</p>
                <div class="hero-landing-aksi">
                    {{-- href placeholder: rute /warungku baru dibuat di sesi S4. --}}
                    <a href="{{ url('/warungku') }}" class="tombol-putih">Buka Warungku</a>
                </div>
            @else
                <h1>Warungku</h1>
                <p>Satu akun untuk semua warungmu.</p>
                <div class="hero-landing-aksi">
                    {{-- href sengaja path placeholder (bukan route()): rute
                         /masuk & /daftar baru terdaftar di sesi S2 — pola sama
                         dengan komentar menu di layouts/landing.blade.php. --}}
                    <a href="{{ url('/masuk') }}" class="tombol-putih">Masuk</a>
                    <a href="{{ url('/daftar') }}" class="tombol-outline-putih">Daftar</a>
                </div>
            @endif
        </div>
    </section>
@endsection
