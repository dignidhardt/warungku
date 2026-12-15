@extends('layouts.app')

@section('judul', 'Satuan Jual')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Satuan Jual</h2>
        </div>

        <div class="flex">
            <a href="{{ route('master.data-warung') }}" class="tombol abu">Back</a>
            <a href="{{ route('master.satuan-beli') }}" class="tombol abu">Satuan Beli</a>
        </div>
    </div>

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judul' => 'Satuan Jual',
            'ruteSimpan' => route('master.satuan-jual.simpan'),
            'ruteUbah' => route('master.satuan-jual.ubah', ['id' => '__ID__']),
            'ruteHapus' => route('master.satuan-jual.hapus', ['id' => '__ID__']),
            'pakaiPrive' => false,
        ])
    </div>
@endsection
