@extends('layouts.app')

@section('judul', $judulHalaman)

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>{{ $judulHalaman }}</h2>
        </div>

        @if ($tab === 'buku-kas')
            <div class="flex tanpa-cetak">
                <a href="{{ route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol kecil{{ $jenisBukuKas === 'pemasukan' ? ' aktif' : '' }}">Pemasukan</a>
                <a href="{{ route('keuangan.buku-kas', ['jenis' => 'pengeluaran', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol kecil{{ $jenisBukuKas === 'pengeluaran' ? ' aktif' : '' }}">Pengeluaran</a>
                <a href="{{ route('keuangan.buku-kas', ['jenis' => 'semua', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol kecil{{ $jenisBukuKas === 'semua' ? ' aktif' : '' }}">Semua</a>
            </div>
        @endif
    </div>

    @include('partials.pesan-global')

    @php
        $ruteFilter = match ($tab) {
            'laba-rugi' => route('keuangan.laba-rugi'),
            'buku-kas' => route('keuangan.buku-kas'),
            default => route('keuangan.index'),
        };
    @endphp

    {{-- Satu filter rentang bersama untuk halaman keuangan. --}}
    <div class="kartu tanpa-cetak">
        @include('partials.filter-rentang', [
            'action' => $ruteFilter,
            'dariInput' => $dariInput,
            'sampaiInput' => $sampaiInput,
        ])
    </div>

    @if ($tab === 'ringkasan')
        @include('keuangan._ringkasan')
    @elseif ($tab === 'laba-rugi')
        @include('keuangan._laba-rugi')
    @else
        @include('keuangan._buku-kas')
    @endif
@endsection
