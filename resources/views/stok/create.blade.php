@extends('layouts.app')

@section('judul', 'Tambah Produk')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali'])
            <div>
                <h2>Tambah Produk</h2>
                <p>Stok awal akan dicatat sebagai mutasi masuk.</p>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        @include('stok._form')
    </div>
@endsection
