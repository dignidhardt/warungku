@extends('layouts.app')

@section('judul', $judulHalaman)

@section('konten')
    @include('partials.pesan-global')

    @if ($tab === 'buku-kas')
        {{-- Buku Kas: judul laman jadi tab di kartu form gabungan
             (filter rentang + cari menyatu dalam satu form). --}}
        <div class="kartu kartu-bertabs tanpa-cetak">
            <h2 class="tab-judul-laman">{{ $judulHalaman }}</h2>
            @include('keuangan._buku-kas-form')
        </div>

        @include('keuangan._buku-kas-tabel')
    @else
        {{-- Ringkasan & Laba Rugi: judul laman jadi tab di kartu filter. --}}
        <div class="kartu kartu-bertabs tanpa-cetak">
            <h2 class="tab-judul-laman">{{ $judulHalaman }}</h2>
            @include('partials.filter-rentang', [
                'action' => route($tab === 'laba-rugi' ? 'keuangan.laba-rugi' : 'keuangan.index'),
                'dariInput' => $dariInput,
                'sampaiInput' => $sampaiInput,
            ])
        </div>

        @if ($tab === 'ringkasan')
            @include('keuangan._ringkasan')
        @else
            @include('keuangan._laba-rugi')
        @endif
    @endif
@endsection
