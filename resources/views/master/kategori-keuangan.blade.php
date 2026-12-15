@extends('layouts.app')

@section('judul', $judul)

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>{{ $judul }}</h2>
        </div>

        <a href="{{ route('master.data-warung') }}" class="tombol abu">Back</a>
    </div>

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
