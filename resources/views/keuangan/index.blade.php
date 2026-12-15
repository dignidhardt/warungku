@extends('layouts.app')

@section('judul', 'Keuangan')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Keuangan</h2>
        </div>

        <nav class="baris-tab tanpa-cetak">
            <a href="{{ route('keuangan.index', ['tab' => 'ringkasan', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}"
               class="{{ $tab === 'ringkasan' ? 'aktif' : '' }}">Ringkasan</a>
            <a href="{{ route('keuangan.index', ['tab' => 'laba-rugi', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}"
               class="{{ $tab === 'laba-rugi' ? 'aktif' : '' }}">Laba Rugi</a>
            <a href="{{ route('keuangan.index', ['tab' => 'buku-kas', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}"
               class="{{ $tab === 'buku-kas' ? 'aktif' : '' }}">Buku Kas</a>
        </nav>
    </div>

    {{-- Satu filter rentang bersama untuk ketiga tab; tab ikut dikirim
         supaya memindah rentang tidak memindahkan tab. --}}
    <div class="kartu tanpa-cetak">
        <form action="{{ route('keuangan.index') }}" method="GET" class="baris-filter filter-rentang">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="bidang bidang-tetap">
                <label for="dari">Dari</label>
                @include('partials.input-tanggal', ['id' => 'dari', 'name' => 'dari', 'value' => $dariInput])
            </div>
            <span class="pemisah-rentang" aria-hidden="true"></span>
            <div class="bidang bidang-tetap">
                <label for="sampai">Sampai</label>
                @include('partials.input-tanggal', ['id' => 'sampai', 'name' => 'sampai', 'value' => $sampaiInput])
            </div>
            <button type="submit" class="tombol">Tampilkan</button>
        </form>
    </div>

    @if ($tab === 'ringkasan')
        @include('keuangan._ringkasan')
    @elseif ($tab === 'laba-rugi')
        @include('keuangan._laba-rugi')
    @else
        @include('keuangan._buku-kas')
    @endif
@endsection

@push('gaya')
<style>
    /* Tab keuangan memakai pola visual sidebar: tint toska saat aktif. */
    .baris-tab {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }

    .baris-tab a {
        display: block;
        padding: 8px 14px;
        border: 1px solid transparent;
        border-radius: var(--radius);
        font-size: 14px;
        color: var(--teks-lembut);
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
    }

    .baris-tab a:hover {
        background: var(--latar);
    }

    .baris-tab a.aktif {
        background: var(--tint);
        border-color: var(--toska);
        color: var(--toska-gelap);
        font-weight: 600;
    }
</style>
@endpush
