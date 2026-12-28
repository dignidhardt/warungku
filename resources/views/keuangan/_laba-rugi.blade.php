<div class="kartu">
    <h3>Perhitungan</h3>

    <div class="tabel-bungkus">
        <table class="tabel tabel-laporan">
            <tbody>
                <tr>
                    <td>Penjualan</td>
                    <td class="angka">{{ uang($data['penjualan']) }}</td>
                </tr>
                @if ($data['retur'] > 0)
                    <tr>
                        <td class="indent">Retur penjualan</td>
                        <td class="angka merah">{{ uang($data['retur']) }}</td>
                    </tr>
                @endif
                <tr class="tebal">
                    <td>Omzet bersih</td>
                    <td class="angka">{{ uang($data['omzet_bersih']) }}</td>
                </tr>

                <tr>
                    <td class="indent">Harga pokok penjualan</td>
                    <td class="angka merah">{{ uang($data['hpp']) }}</td>
                </tr>
                <tr class="tebal">
                    <td>Laba kotor</td>
                    <td class="angka">{{ uang($data['laba_kotor']) }}</td>
                </tr>

                @forelse ($data['per_kategori'] as $kategori => $jumlah)
                    <tr>
                        <td class="indent">{{ $kategori }}</td>
                        <td class="angka merah">{{ uang($jumlah) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="indent">Belum ada biaya operasional</td>
                        <td class="angka">—</td>
                    </tr>
                @endforelse

                <tr class="tebal">
                    <td>Total biaya operasional</td>
                    <td class="angka merah">{{ uang($data['biaya_operasional']) }}</td>
                </tr>

                <tr class="tebal {{ $data['laba_bersih'] >= 0 ? 'hijau' : 'merah' }}">
                    <td>LABA BERSIH</td>
                    <td class="angka">{{ uang($data['laba_bersih']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="flex aksi-cetak aksi-cetak-bawah tanpa-cetak">
        <button type="button" class="tombol abu tombol-pdf" onclick="window.print()" aria-label="Cetak" title="Cetak">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                <path d="M14 2v4h4"></path>
                <text x="12" y="17" text-anchor="middle" font-size="6.5" font-weight="700" fill="currentColor" stroke="none">PDF</text>
            </svg>
        </button>
        <a href="{{ route('laporan.excel', ['dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol hijau tombol-ekspor" aria-label="Export Excel" title="Export Excel">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                <path d="M14 2v4h4"></path>
                <path d="M8 10.5h8v9H8z"></path>
                <path d="M12 10.5v9M8 15h8"></path>
            </svg>
        </a>
        <a href="{{ route('laporan.pdf', ['dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol merah tombol-ekspor" aria-label="Export PDF" title="Export PDF">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                <path d="M14 2v4h4"></path>
                <text x="12" y="17" text-anchor="middle" font-size="6.5" font-weight="700" fill="currentColor" stroke="none">PDF</text>
            </svg>
        </a>
    </div>
</div>
