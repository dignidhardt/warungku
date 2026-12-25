@php
    $infoOmzet = 'Penjualan '.uang($labaRugi['penjualan']).($labaRugi['retur'] > 0 ? ' − retur '.uang($labaRugi['retur']) : '');
    $infoLabaKotor = 'Setelah harga pokok '.uang($labaRugi['hpp']);
    $infoBiaya = 'Tidak termasuk prive';
    $infoLabaBersih = $labaRugi['jumlah_transaksi'].' nota';
@endphp
<div class="baris-statistik">
    <div class="statistik hijau">
        <div class="label">Omzet Bersih</div>
        <div class="baris-nilai">
            <div class="nilai">{{ uang($labaRugi['omzet_bersih']) }}</div>
            <span class="tanda-info" tabindex="0" role="note" aria-label="{{ $infoOmzet }}" data-info="{{ $infoOmzet }}">!</span>
        </div>
    </div>

    <div class="statistik kuning">
        <div class="label">Laba Kotor</div>
        <div class="baris-nilai">
            <div class="nilai">{{ uang($labaRugi['laba_kotor']) }}</div>
            <span class="tanda-info" tabindex="0" role="note" aria-label="{{ $infoLabaKotor }}" data-info="{{ $infoLabaKotor }}">!</span>
        </div>
    </div>

    <div class="statistik">
        <div class="label">Biaya Operasional</div>
        <div class="baris-nilai">
            <div class="nilai">{{ uang($labaRugi['biaya_operasional']) }}</div>
            <span class="tanda-info" tabindex="0" role="note" aria-label="{{ $infoBiaya }}" data-info="{{ $infoBiaya }}">!</span>
        </div>
    </div>

    <div class="statistik {{ $labaRugi['laba_bersih'] >= 0 ? 'hijau' : 'merah' }}">
        <div class="label">Laba Bersih</div>
        <div class="baris-nilai">
            <div class="nilai">{{ uang($labaRugi['laba_bersih']) }}</div>
            <span class="tanda-info" tabindex="0" role="note" aria-label="{{ $infoLabaBersih }}" data-info="{{ $infoLabaBersih }}">!</span>
        </div>
    </div>
</div>

@if ($labaRugi['prive'] > 0)
    <div class="pesan info">
        <strong>Prive bulan ini: {{ uang($labaRugi['prive']) }}</strong> —
        uang yang diambil pemilik untuk keperluan pribadi. Tidak dihitung biaya usaha, jadi tidak
        mengurangi laba di atas, tapi tetap mengurangi uang di laci.
        <a href="{{ route('keuangan.index', ['tab' => 'buku-kas', 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}">Lihat di Buku Kas</a>.
    </div>
@endif

<div class="baris-statistik">
    <div class="kartu mb-0 kartu-terbaru" style="min-width: 320px;">
        <div class="judul-panel">
            <h3>Pengeluaran Terbaru</h3>
            <div class="kecil">
                <a href="{{ route('keuangan.pengeluaran') }}" class="tautan">Catat</a>
                ·
                <a href="{{ route('keuangan.pengeluaran') }}" class="tautan">Kelola</a>
            </div>
        </div>

        @forelse ($pengeluaranTerbaru as $item)
            <div class="baris-data">
                <div>
                    <strong>{{ $item->kategori }}</strong>
                    <div class="kecil">
                        {{ $item->tanggal->translatedFormat('d M Y') }}
                        @if ($item->adalah_prive) — Prive @endif
                    </div>
                </div>
                <div class="angka">{{ uang($item->jumlah) }}</div>
            </div>
        @empty
            <p class="redup">Belum ada pengeluaran tercatat.</p>
        @endforelse
    </div>

    <div class="kartu mb-0 kartu-terbaru" style="min-width: 320px;">
        <div class="judul-panel">
            <h3>Pembelian Terbaru</h3>
            <div class="kecil">
                <a href="{{ route('stok.index') }}" class="tautan">Catat</a>
                ·
                <a href="{{ route('pembelian.index') }}" class="tautan">Kelola</a>
            </div>
        </div>

        @forelse ($pembelianTerbaru as $item)
            <div class="baris-data">
                <div>
                    <strong>{{ $item->supplier ?: 'Tanpa supplier' }}</strong>
                    <div class="kecil">{{ $item->nomor_pembelian }} — {{ $item->tanggal->translatedFormat('d M Y') }}</div>
                </div>
                <div class="angka">{{ uang($item->total) }}</div>
            </div>
        @empty
            <p class="redup">Belum ada pembelian tercatat.</p>
        @endforelse
    </div>
</div>
