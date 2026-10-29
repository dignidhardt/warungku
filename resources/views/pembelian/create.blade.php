@extends('layouts.app')

@section('judul', 'Tambah Pembelian')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Tambah Pembelian</h2>
            <p>Stok akan bertambah dan harga beli produk ikut diperbarui.</p>
        </div>
    </div>

    @include('pembelian._form-pembelian', ['produks' => $produks])
@endsection
