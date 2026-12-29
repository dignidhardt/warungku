@push('gaya')
<style>
    .modal-kotak .bidang .tanggal-field { width: 100%; }
</style>
@endpush

{{-- Satu form gabungan: baris rentang + baris cari. Jenis dipilih lewat
     dropdown Filter Jenis (hidden input `jenis`); input cari men-submit
     sendiri (debounce) tanpa tombol Cari. --}}
<form action="{{ route('keuangan.buku-kas') }}" method="GET" id="form-buku-kas" class="baris-filter filter-rentang baris-buku-kas">
    <input type="hidden" name="jenis" id="jenis-buku-kas" value="{{ $jenisBukuKas }}">

    <div class="bidang bidang-tetap">
        <label for="dari" class="label-sr">Dari</label>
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
        <label for="sampai" class="label-sr">Sampai</label>
        @include('partials.input-tanggal', ['id' => 'sampai', 'name' => 'sampai', 'value' => $sampaiInput])
    </div>

    <button type="submit" class="tombol tombol-lensa" aria-label="Tampilkan" title="Tampilkan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg></button>

    {{-- Baris cari TERPISAH di bawah baris filter tanggal (keputusan pemilik
         29 Des 2026): satu baris sendiri, tidak menyatu dengan rentang. --}}
    <div class="baris-cari-bukukas">
        <div class="bidang cari">
            <label for="cari" class="label-sr">Cari Transaksi</label>
            <input type="text" id="cari" name="cari" value="{{ $cari }}" placeholder="Cari transaksi" aria-label="Cari Transaksi">
        </div>

        <div class="dropdown-jenis-wrap">
            <button type="button" class="tombol" id="tombol-filter-jenis" aria-haspopup="listbox" aria-expanded="false">
                <svg class="ikon-corong" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16" aria-hidden="true" focusable="false"><path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"></path></svg><span>Filter Jenis</span><svg class="dropdown-jenis-panah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="14" height="14" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="dropdown-jenis-menu" id="menu-filter-jenis" role="listbox" hidden>
                @foreach (['semua' => 'Semua', 'pemasukan' => 'Pemasukan', 'pengeluaran' => 'Pengeluaran'] as $kunci => $label)
                    <button type="button" class="dropdown-jenis-item{{ $jenisBukuKas === $kunci ? ' aktif' : '' }}" role="option" aria-selected="{{ $jenisBukuKas === $kunci ? 'true' : 'false' }}" data-jenis="{{ $kunci }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @if ($cari !== '')
            <a href="{{ route('keuangan.buku-kas', ['jenis' => $jenisBukuKas, 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol abu">Reset</a>
        @endif
    </div>
</form>