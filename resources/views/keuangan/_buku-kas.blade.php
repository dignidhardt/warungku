<div class="baris-statistik">
    <div class="statistik hijau">
        <div class="label">Uang Masuk</div>
        <div class="nilai">{{ uang($totalMasuk) }}</div>
    </div>
    <div class="statistik merah">
        <div class="label">Uang Keluar</div>
        <div class="nilai">{{ uang($totalKeluar) }}</div>
    </div>
    <div class="statistik {{ ($totalMasuk - $totalKeluar) >= 0 ? 'hijau' : 'merah' }}">
        <div class="label">Selisih (saldo periode)</div>
        <div class="nilai">{{ uang($totalMasuk - $totalKeluar) }}</div>
    </div>
</div>

<div class="kartu">
    <h3>Rincian Arus Kas</h3>

    <div class="tabel-bungkus">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Keterangan</th>
                    <th class="angka">Masuk</th>
                    <th class="angka">Keluar</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($baris as $row)
                    <tr>
                        <td class="kecil">{{ \Illuminate\Support\Carbon::parse($row['tanggal'])->format('d/m H:i') }}</td>
                        <td>
                            {{ $row['keterangan'] }}
                            @if ($row['jenis'] === 'prive')
                                <span class="lencana kuning">Prive</span>
                            @endif
                        </td>
                        <td class="angka">{{ $row['masuk'] > 0 ? uang($row['masuk']) : '—' }}</td>
                        <td class="angka">{{ $row['keluar'] > 0 ? uang($row['keluar']) : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="kosong">Belum ada arus kas pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if ($baris->isNotEmpty())
                <tfoot>
                    <tr>
                        <td colspan="2" class="kanan">Total</td>
                        <td class="angka">{{ uang($totalMasuk) }}</td>
                        <td class="angka">{{ uang($totalKeluar) }}</td>
                    </tr>
                </tfoot>
            @endif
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
    </div>
</div>
