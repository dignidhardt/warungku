{{--
    Renderer tabel Buku Kas yang SATU untuk ketiga jenis (Semua/Pemasukan/
    Pengeluaran). Kontrak baris ternormalisasi dari controller:
      tanggal (Carbon|string Y-m-d H:i:s), nomor (?string), kategori (string),
      keterangan (?string), jumlah (int, nilai tampil),
      arah ('masuk'|'keluar'|null — null = netral, dipakai tab Pemasukan/
      Pengeluaran), prive (bool), aksi (null|'hapus-pemasukan'|
      'hapus-pengeluaran'|'detail-pembelian'), model (untuk aksi),
      jenisSumber (string, untuk pesan konfirmasi hapus).
    Pagination dipertahankan per jenis di controller (pemasukans 25,
    riwayat 20, baris Semua tanpa pagination).
--}}
<div class="kartu">
    @if ($jenisBukuKas === 'semua')
        <h3>Rincian Arus Kas</h3>
    @endif

    <div class="tabel-bungkus">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Transaksi</th>
                    <th>Kategori</th>
                    <th>Keterangan</th>
                    <th class="angka">Jumlah</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($barisBukuKas as $row)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($row['tanggal'])->translatedFormat('d M Y') }}</td>
                        <td>
                            @if (($row['aksi'] ?? null) === 'detail-pembelian')
                                <a href="{{ route('pembelian.show', $row['model']) }}">{{ $row['nomor'] ?: '—' }}</a>
                            @else
                                {{ $row['nomor'] ?: '—' }}
                            @endif
                        </td>
                        <td>
                            @if (($row['aksi'] ?? null) === 'detail-pembelian')
                                <span class="lencana abu">Pembelian</span>
                            @else
                                {{ $row['kategori'] }}
                                @if (! empty($row['prive']))
                                    <span class="lencana kuning">Prive</span>
                                @endif
                            @endif
                        </td>
                        <td class="kecil">{{ $row['keterangan'] ?: '—' }}</td>
                        <td class="angka {{ ($row['arah'] ?? null) === 'masuk' ? 'hijau' : (($row['arah'] ?? null) === 'keluar' ? 'merah' : '') }}">{{ uang($row['jumlah']) }}</td>
                        <td class="kanan">
                            @if (($row['aksi'] ?? null) === 'hapus-pemasukan')
                                <form action="{{ route('keuangan.pemasukan.hapus', $row['model']) }}" method="POST"
                                      data-konfirmasi="Hapus pemasukan {{ $row['kategori'] }} {{ uang($row['jumlah']) }}?"
                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            @elseif (($row['aksi'] ?? null) === 'hapus-pengeluaran')
                                <form action="{{ route('keuangan.pengeluaran.hapus', $row['model']) }}" method="POST"
                                      data-konfirmasi="Hapus pengeluaran {{ $row['kategori'] }} {{ uang($row['jumlah']) }}?"
                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            @elseif (($row['aksi'] ?? null) === 'detail-pembelian')
                                <a href="{{ route('pembelian.show', $row['model']) }}" class="tombol abu kecil">Detail</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="kosong">{{ $pesanKosongBukuKas }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($jenisBukuKas === 'semua')
        <div class="flex aksi-cetak aksi-cetak-bawah tanpa-cetak">
            <button type="button" class="tombol abu tombol-pdf" onclick="window.print()" aria-label="Cetak" title="Cetak">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                    <path d="M14 2v4h4"></path>
                    <text x="12" y="17" text-anchor="middle" font-size="6.5" font-weight="700" fill="currentColor" stroke="none">PDF</text>
                </svg>
            </button>
        </div>
    @endif

    @if ($paginasiBukuKas !== null && $paginasiBukuKas->hasPages())
        <div class="paginasi">
            <div class="tautan">{{ $paginasiBukuKas->links('pagination::warungku') }}</div>
        </div>
    @endif
</div>
