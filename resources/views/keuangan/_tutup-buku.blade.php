{{-- Kartu tutup buku yang dipakai di laman Kasir. Filter tanggal dan tabel
     riwayat sengaja tidak ikut: kasir hanya perlu menutup buku hari ini. --}}
<div class="kartu">
    <h3>Tutup Buku {{ $tanggal->translatedFormat('d F Y') }}</h3>

    <div class="baris-statistik" style="margin-bottom: 16px;">
        <div class="statistik">
            <div class="label">Seharusnya Ada</div>
            <div class="nilai">{{ uang($kasSeharusnya) }}</div>
            <div class="kecil">Penjualan tunai − retur − pengeluaran − prive</div>
        </div>
    </div>

    <div class="kartu mb-0" style="margin-bottom: 16px;">
        <h3>Dari mana angkanya</h3>
        @foreach ($rincian['total'] as $label => $nilai)
            <div class="baris-data">
                <div>{{ $label }}</div>
                <div class="angka">{{ uang($nilai) }}</div>
            </div>
        @endforeach
    </div>

    <form action="{{ route('keuangan.tutup-buku.simpan') }}" method="POST">
        @csrf
        <input type="hidden" name="tanggal" value="{{ $tanggal->toDateString() }}">

        <div class="bidang">
            <label for="kas_fisik">Uang Fisik (Rp)</label>
            <input type="text" id="kas_fisik" name="kas_fisik" inputmode="numeric"
                   data-rupiah required autofocus
                   value="{{ old('kas_fisik') }}">
        </div>

        <div class="bidang">
            <label for="catatan">Catatan / Alasan Selisih</label>
            <input type="text" id="catatan" name="catatan"
                   placeholder="Wajib diisi kalau uang tidak cocok" value="{{ old('catatan') }}">
        </div>

        <div class="flex" style="margin-top: 12px;">
            <button type="submit" class="tombol">Simpan Tutup Buku</button>
        </div>
    </form>
</div>
