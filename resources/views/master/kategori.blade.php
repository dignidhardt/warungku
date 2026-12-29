@extends('layouts.app')

@section('judul', 'Kategori')

@section('konten')
    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judulLaman' => 'Kategori',
            'judul' => 'Kategori',
            'ruteSimpan' => route('master.kategori.simpan'),
            'ruteUbah' => route('master.kategori.ubah', ['kategori' => '__ID__']),
            'ruteHapus' => route('master.kategori.hapus', ['kategori' => '__ID__']),
            'pakaiKode' => true,
            'pakaiProduk' => true,
        ])
    </div>
@endsection
