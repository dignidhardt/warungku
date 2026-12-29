@extends('layouts.app')

@section('judul', 'Tambah Produk')

@section('konten')
    <div class="flex" style="align-items:center;gap:12px;margin-bottom:12px;">
        @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali'])
        <p class="kecil" style="margin:0;">Stok awal akan dicatat sebagai mutasi masuk.</p>
    </div>

    @include('partials.pesan-global')

    <div class="kartu kartu-bertabs">
        <h2 class="tab-judul-laman">Tambah Produk</h2>
        @include('stok._form')
    </div>
@endsection
