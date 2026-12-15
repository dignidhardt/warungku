<div class="baris-statistik">
    <div class="statistik hijau">
        <div class="label">Omzet Bersih</div>
        <div class="nilai">{{ uang($labaRugi['omzet_bersih']) }}</div>
        <div class="kecil">
            Penjualan {{ uang($labaRugi['penjualan']) }}
            @if ($labaRugi['retur'] > 0)
                − retur {{ uang($labaRugi['retur']) }}
            @endif
        </div>
    </div>

    <div class="statistik kuning">
        <div class="label">Laba Kotor</div>
        <div class="nilai">{{ uang($labaRugi['laba_kotor']) }}</div>
        <div class="kecil">Setelah harga pokok {{ uang($labaRugi['hpp']) }}</div>
    </div>

    <div class="statistik">
        <div class="label">Biaya Operasional</div>
        <div class="nilai">{{ uang($labaRugi['biaya_operasional']) }}</div>
        <div class="kecil">Tidak termasuk prive</div>
    </div>

    <div class="statistik {{ $labaRugi['laba_bersih'] >= 0 ? 'hijau' : 'merah' }}">
        <div class="label">Laba Bersih</div>
        <div class="nilai">{{ uang($labaRugi['laba_bersih']) }}</div>
        <div class="kecil">{{ $labaRugi['jumlah_transaksi'] }} nota</div>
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
                <a href="{{ route('stok.index') }}" class="tautan">Catat</a>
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
                <a href="{{ route('keuangan.pengeluaran') }}" class="tautan">Kelola</a>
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

<div class="kecil" style="margin-top: 12px;">
    <a href="{{ route('keuangan.tutup-buku') }}" class="tautan">Tutup Buku Hari Ini</a> — catat kas fisik dan simpan laporan kas harian.
</div>
