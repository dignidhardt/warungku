<div class="kartu tanpa-cetak">
    <form action="{{ route('keuangan.buku-kas') }}" method="GET" class="baris-filter">
        <input type="hidden" name="jenis" value="{{ $jenisBukuKas }}">
        <input type="hidden" name="dari" value="{{ $dariInput }}">
        <input type="hidden" name="sampai" value="{{ $sampaiInput }}">

        <div class="bidang cari">
            <label for="cari">Cari Transaksi</label>
            <input type="text" id="cari" name="cari" value="{{ $cari }}" placeholder="Kata kunci">
        </div>

        <button type="submit" class="tombol">Cari</button>

        @if ($cari !== '')
            <a href="{{ route('keuangan.buku-kas', ['jenis' => $jenisBukuKas, 'dari' => $dariInput, 'sampai' => $sampaiInput]) }}" class="tombol abu">Reset</a>
        @endif
    </form>
</div>

@if ($jenisBukuKas === 'pemasukan')
    @include('keuangan._tabel-pemasukan')
@elseif ($jenisBukuKas === 'pengeluaran')
    @include('keuangan._tabel-pengeluaran')
@else
    <div class="kartu">
        <h3>Rincian Arus Kas</h3>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                        <th class="angka">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($baris as $row)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($row['tanggal'])->translatedFormat('d M Y') }}</td>
                            <td>
                                {{ $row['keterangan'] }}
                                @if ($row['jenis'] === 'prive')
                                    <span class="lencana kuning">Prive</span>
                                @endif
                            </td>
                            <td class="angka {{ $row['masuk'] > 0 ? 'hijau' : 'merah' }}">
                                {{ uang($row['masuk'] > 0 ? $row['masuk'] : $row['keluar']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="kosong">Belum ada arus kas pada periode ini.</td>
                        </tr>
                    @endforelse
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
        </div>
    </div>
@endif
