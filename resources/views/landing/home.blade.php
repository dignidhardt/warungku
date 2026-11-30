@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    {{-- Hero: satu-satunya isi Home untuk sementara. Pemilik meminta isi
         halaman dikosongkan dulu, jadi setelah hero tidak ada konten lain. --}}
    <section class="hero-landing">
        <div class="hero-landing-isi">
            <h1>Warungku</h1>
            <p>Satu akun untuk semua warungmu.</p>
            <div class="hero-landing-aksi">
                <a href="{{ url('/masuk') }}" class="tombol-putih">Masuk</a>
                <a href="{{ url('/daftar') }}" class="tombol-outline-putih">Daftar</a>
            </div>
        </div>
    </section>
@endsection
