@extends('layouts.app')

@section('judul', 'Satuan Beli')

@section('konten')
    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judulLaman' => 'Satuan Beli',
            'judul' => 'Satuan Beli',
            'ruteSimpan' => route('master.satuan-beli.simpan'),
            'ruteUbah' => route('master.satuan-beli.ubah', ['id' => '__ID__']),
            'ruteHapus' => route('master.satuan-beli.hapus', ['id' => '__ID__']),
            'pakaiPrive' => false,
        ])
    </div>
@endsection
