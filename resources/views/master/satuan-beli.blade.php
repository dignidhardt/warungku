@extends('layouts.app')

@section('judul', 'Satuan Beli')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('master.data-warung'), 'label' => 'Back'])
            <div>
                <h2>Satuan Beli</h2>
            </div>
        </div>

        <div class="flex">
            <a href="{{ route('master.satuan-jual') }}" class="tombol abu">Satuan Jual</a>
        </div>
    </div>

    @include('partials.pesan-global')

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
