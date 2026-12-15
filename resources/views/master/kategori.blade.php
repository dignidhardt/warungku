@extends('layouts.app')

@section('judul', 'Kategori')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Kategori</h2>
        </div>

        <a href="{{ route('master.data-warung') }}" class="tombol abu">Back</a>
    </div>

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judul' => 'Kategori',
            'ruteSimpan' => route('master.kategori.simpan'),
            'ruteUbah' => route('master.kategori.ubah', ['kategori' => '__ID__']),
            'ruteHapus' => route('master.kategori.hapus', ['kategori' => '__ID__']),
            'pakaiKode' => true,
            'pakaiProduk' => true,
        ])
    </div>
@endsection
