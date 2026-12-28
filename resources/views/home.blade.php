@extends('layouts.app')

@section('judul', 'Beranda')

@section('konten')
    <div class="judul-halaman sambutan-beranda">
        <div>
            <h2>Selamat Datang, {{ auth()->user()->name }}</h2>
        </div>
    </div>

    @include('partials.pesan-global')
@endsection
