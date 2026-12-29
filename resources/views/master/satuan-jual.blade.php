@extends('layouts.app')

@section('judul', 'Satuan Jual')

@section('konten')
    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judulLaman' => 'Satuan Jual',
            'judul' => 'Satuan Jual',
            'ruteSimpan' => route('master.satuan-jual.simpan'),
            'ruteUbah' => route('master.satuan-jual.ubah', ['id' => '__ID__']),
            'ruteHapus' => route('master.satuan-jual.hapus', ['id' => '__ID__']),
            'pakaiPrive' => false,
        ])
    </div>
@endsection
