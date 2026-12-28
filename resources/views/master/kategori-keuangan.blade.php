@extends('layouts.app')

@section('judul', $judul)

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            <div>
                <h2>{{ $judul }}</h2>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judul' => $judul,
            'ruteSimpan' => route($prefix.'.simpan'),
            'ruteUbah' => route($prefix.'.ubah', ['__ID__']),
            'ruteHapus' => route($prefix.'.hapus', ['__ID__']),
            'pakaiPrive' => $pakaiPrive,
        ])
    </div>
@endsection
