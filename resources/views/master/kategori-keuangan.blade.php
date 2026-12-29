@extends('layouts.app')

@section('judul', $judul)

@section('konten')
    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        @include('master._tabel-inline', [
            'judulLaman' => '{{ $judul }}',
            'judul' => $judul,
            'ruteSimpan' => route($prefix.'.simpan'),
            'ruteUbah' => route($prefix.'.ubah', ['__ID__']),
            'ruteHapus' => route($prefix.'.hapus', ['__ID__']),
            'pakaiPrive' => $pakaiPrive,
        ])
    </div>
@endsection
