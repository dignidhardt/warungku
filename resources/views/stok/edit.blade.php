@extends('layouts.app')

@section('judul', 'Ubah Produk')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali'])
            <div>
                <h2>Ubah Produk</h2>
                <p>{{ $produk->nama_produk }} · stok saat ini {{ $produk->stok }} pcs</p>
            </div>
        </div>
        <div class="flex">
            <a href="{{ route('stok.show', $produk) }}" class="tombol abu">Detail</a>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        @include('stok._form')
    </div>
@endsection
