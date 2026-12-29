@extends('layouts.app')

@section('judul', 'Ubah Produk')

@section('konten')
    <div class="flex" style="align-items:center;gap:12px;margin-bottom:12px;">
        @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali'])
        <p class="kecil" style="margin:0;">{{ $produk->nama_produk }} · stok saat ini {{ $produk->stok }} pcs</p>
    </div>

    @include('partials.pesan-global')

    <div class="kartu kartu-bertabs">
        <h2 class="tab-judul-laman">Ubah Produk</h2>
        <div class="flex aksi-container-atas">
            <a href="{{ route('stok.show', $produk) }}" class="tombol abu">Detail</a>
        </div>
        @include('stok._form')
    </div>
@endsection
