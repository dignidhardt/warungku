@extends('layouts.app')

@section('judul', 'Satuan Beli')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Satuan Beli</h2>
            <p>Satuan dasar produk yang dipakai saat membeli dan menyimpan stok (pcs, kg, liter). Stok selalu disimpan dalam satuan ini.</p>
        </div>

        <a href="{{ route('master.satuan-jual') }}" class="tombol abu">Satuan Jual</a>
    </div>

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judul' => 'Satuan Beli',
            'ruteSimpan' => route('master.satuan-beli.simpan'),
            'ruteUbah' => route('master.satuan-beli.ubah', ['id' => '__ID__']),
            'ruteHapus' => route('master.satuan-beli.hapus', ['id' => '__ID__']),
            'pakaiPrive' => false,
        ])
    </div>
@endsection
