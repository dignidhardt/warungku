@extends('layouts.app')

@section('judul', 'Kategori')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('master.data-warung'), 'label' => 'Back'])
            <div>
                <h2>Kategori</h2>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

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
