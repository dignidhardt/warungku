<div class="flex tanpa-cetak aksi-cetak">
    <button type="button" class="tombol abu" onclick="window.print()">Cetak</button>
</div>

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
</div>

<div class="pesan info tanpa-cetak">
    <strong>Catatan.</strong> Baris bertanda <span class="lencana kuning">Prive</span> adalah pengambilan
    uang pribadi pemilik. Uang itu keluar dari laci, tapi tidak dianggap biaya usaha — karena itu tidak
    mengurangi laba di Laporan Laba Rugi.
</div>
