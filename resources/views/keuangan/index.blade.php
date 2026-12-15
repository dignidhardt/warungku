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
            <div class="pemisah-preset">
                <span class="garis-preset" aria-hidden="true"></span>
                <button type="submit" name="rentang" value="31-hari" class="tombol abu kecil">31 Hari</button>
                <button type="submit" name="rentang" value="bulan-ini" class="tombol abu kecil">Bulan ini</button>
                <button type="submit" name="rentang" value="hari-ini" class="tombol abu kecil">Hari ini</button>
                <button type="submit" name="rentang" value="minggu-ini" class="tombol abu kecil">Minggu ini</button>
                <button type="submit" name="rentang" value="7-hari" class="tombol abu kecil">7 Hari</button>
                <span class="garis-preset" aria-hidden="true"></span>
            </div>
            <div class="bidang bidang-tetap">
                <label for="sampai">Sampai</label>
                @include('partials.input-tanggal', ['id' => 'sampai', 'name' => 'sampai', 'value' => $sampaiInput])
            </div>
            <button type="submit" class="tombol tombol-lensa" aria-label="Tampilkan" title="Tampilkan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg></button>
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
