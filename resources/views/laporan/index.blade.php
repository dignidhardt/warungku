@extends('layouts.app')

@section('judul', 'Laporan')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Laporan Penjualan</h2>
            <p>Ringkasan omzet, laba kotor, dan produk terlaris.</p>
        </div>

        <div class="flex">
            <a href="{{ route('laporan.excel', ['bulan' => $bulanSelected, 'tahun' => $tahunSelected]) }}" class="tombol hijau tombol-ekspor" aria-label="Export Excel" title="Export Excel">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                    <path d="M14 2v4h4"></path>
                    <path d="M8 10.5h8v9H8z"></path>
                    <path d="M12 10.5v9M8 15h8"></path>
                </svg>
            </a>
            <a href="{{ route('laporan.pdf', ['bulan' => $bulanSelected, 'tahun' => $tahunSelected]) }}" class="tombol merah tombol-ekspor" aria-label="Export PDF" title="Export PDF">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                    <path d="M14 2v4h4"></path>
                    <text x="12" y="17" text-anchor="middle" font-size="6.5" font-weight="700" fill="currentColor" stroke="none">PDF</text>
                </svg>
            </a>
        </div>
    </div>

    <div class="kartu">
        <form action="{{ route('laporan.index') }}" method="GET" class="baris-filter">
            <div class="bidang">
                <label for="bulan">Bulan</label>
                <select id="bulan" name="bulan">
                    @foreach ($namaBulan as $angka => $nama)
                        <option value="{{ $angka }}" @selected((int) $bulanSelected === $angka)>{{ $nama }}</option>
                    @endforeach
                </select>
            </div>

            <div class="bidang">
                <label for="tahun">Tahun</label>
                <select id="tahun" name="tahun">
                    @foreach ($daftarTahun as $tahun)
                        <option value="{{ $tahun }}" @selected((int) $tahunSelected === (int) $tahun)>{{ $tahun }}</option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="tombol">Tampilkan</button>
        </form>
    </div>

    <div class="baris-statistik">
        <div class="statistik hijau">
            <div class="label">Omzet {{ $namaBulan[(int) $bulanSelected] }} {{ $tahunSelected }}</div>
            <div class="nilai">{{ uang($ringkasan['omzet']) }}</div>
        </div>
        <div class="statistik kuning">
            <div class="label">Laba Kotor</div>
            <div class="nilai">{{ uang($ringkasan['laba']) }}</div>
        </div>
        <div class="statistik">
            <div class="label">Jumlah Nota</div>
            <div class="nilai">{{ $ringkasan['jumlah_transaksi'] }} <span class="satuan">nota</span></div>
        </div>
        <div class="statistik">
            <div class="label">Item Terjual</div>
            <div class="nilai">{{ $ringkasan['jumlah_item'] }} <span class="satuan">pcs</span></div>
        </div>
    </div>

    <div class="pesan info">
        Omzet hari ini ({{ now()->translatedFormat('d F Y') }}):
        <strong>{{ uang($hariIni['omzet']) }}</strong>
        dari {{ $hariIni['jumlah_transaksi'] }} nota.
        Transaksi yang dibatalkan tidak dihitung.
    </div>

    <div class="baris-statistik">
        <div class="kartu mb-0" style="min-width: 320px;">
            <h3>Produk Terlaris</h3>

            @if ($produkTerlaris->isEmpty())
                <p class="redup">Belum ada penjualan pada periode ini.</p>
            @else
                <div class="tabel-bungkus">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th class="tengah">Terjual</th>
                                <th class="angka">Omzet</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($produkTerlaris as $i => $item)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ $item['nama'] }}</td>
                                    <td class="tengah"><strong>{{ $item['qty'] }}</strong> pcs</td>
                                    <td class="angka">{{ uang($item['omzet']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="kartu">
        <h3>Rincian Transaksi</h3>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>No. Nota</th>
                        <th>Tanggal</th>
                        <th>Kasir</th>
                        <th>Item</th>
                        <th class="angka">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transaksi as $trx)
                        <tr>
                            <td>
                                <a href="{{ route('transaksi.struk', $trx) }}">{{ $trx->nomor_transaksi }}</a>
                            </td>
                            <td>{{ $trx->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $trx->kasir->name ?? '—' }}</td>
                            <td class="kecil">
                                @foreach ($trx->items as $item)
                                    {{ $item['nama'] ?? 'Produk' }} (x{{ $item['qty'] ?? 0 }}){{ ! $loop->last ? ', ' : '' }}
                                @endforeach
                            </td>
                            <td class="angka">{{ uang($trx->grand_total) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada transaksi pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($transaksi->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="4" class="kanan">Total</td>
                            <td class="angka">{{ uang($ringkasan['omzet']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
