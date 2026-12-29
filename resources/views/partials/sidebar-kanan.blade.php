@php
    $modeSidebar = $sidebarKanan['mode'] ?? 'realtime';
    $stokMenipis = $sidebarKanan['stokMenipis'] ?? collect();
    $terlarisBulanIni = $sidebarKanan['terlarisBulanIni'] ?? collect();
    $transaksiTerakhir = $sidebarKanan['transaksiTerakhir'] ?? collect();
@endphp

@if ($modeSidebar === 'kosong')
    <aside class="sidebar-kanan sidebar-kanan-kosong" id="sidebar-kanan" aria-label="Sidebar kanan"></aside>
@elseif ($modeSidebar === 'kasir')
    <aside class="sidebar-kanan sidebar-kanan-kasir" id="sidebar-kanan" aria-label="Aksi kasir">
        <a href="{{ route('keuangan.tutup-buku') }}" class="tombol">Tutup Buku</a>
        <a href="{{ route('transaksi.riwayat') }}" class="tombol abu">Riwayat Transaksi</a>
    </aside>
@elseif ($modeSidebar === 'buku-kas')
    <aside class="sidebar-kanan sidebar-kanan-bukukas" id="sidebar-kanan" aria-label="Tambah transaksi">
        <div class="jeda-sidebar-kanan" aria-hidden="true"></div>
        @if (auth()->user()->isAdmin())
            <a href="#" data-buka-modal="pemasukan">Tambah Pemasukan</a>
            <div class="pemisah-kanan" role="separator"></div>
        @endif
        @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
            <a href="#" data-buka-modal="pengeluaran">Tambah Pengeluaran</a>
        @endif
    </aside>
@elseif ($modeSidebar === 'inventaris')
    <aside class="sidebar-kanan sidebar-kanan-inventaris" id="sidebar-kanan" aria-label="Ringkasan stok">
        <div class="blok-kanan">
            <div class="judul-blok-kanan">Stok Habis</div>
            <div class="angka-blok-kanan angka-habis">{{ (int) ($sidebarKanan['stokHabis'] ?? 0) }} <span>produk</span></div>
        </div>
        <div class="pemisah-kanan" role="separator"></div>
        <div class="blok-kanan">
            <div class="judul-blok-kanan">Stok Menipis</div>
            <div class="angka-blok-kanan angka-menipis">{{ (int) ($sidebarKanan['stokMenipis'] ?? 0) }} <span>produk</span></div>
        </div>
    </aside>
@else
    <aside class="sidebar-kanan sidebar-kanan-realtime" id="sidebar-kanan" aria-label="Informasi realtime">
        <div class="blok-kanan">
            <div class="judul-blok-kanan">Stok Menipis</div>
            @forelse ($stokMenipis as $produk)
                <div class="entri-kanan">
                    <span class="nama" title="{{ $produk->nama_produk }}">{{ $produk->nama_produk }}</span>
                    <a href="{{ route('stok.index') }}" class="tombol-ikon kecil abu" aria-label="Buka Inventaris" title="Buka Inventaris">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg>
                    </a>
                </div>
            @empty
                <p class="entri-kanan teks-kanan">Tidak ada stok menipis.</p>
            @endforelse
        </div>

        <div class="pemisah-kanan" role="separator"></div>

        <div class="blok-kanan">
            <div class="judul-blok-kanan">Terlaris Bulan Ini</div>
            @forelse ($terlarisBulanIni as $item)
                <div class="entri-kanan">
                    <span class="nama" title="{{ $item['nama'] }}">{{ $item['nama'] }}</span>
                    <span class="teks-kanan">{{ $item['qty'] }}</span>
                    <a href="{{ route('transaksi.riwayat') }}" class="tombol-ikon kecil abu" aria-label="Buka Riwayat Transaksi" title="Buka Riwayat Transaksi">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg>
                    </a>
                </div>
            @empty
                <p class="entri-kanan teks-kanan">Belum ada penjualan bulan ini.</p>
            @endforelse
        </div>

        <div class="pemisah-kanan" role="separator"></div>

        <div class="blok-kanan">
            <div class="judul-blok-kanan">Transaksi Terakhir</div>
            @forelse ($transaksiTerakhir as $trx)
                <div class="entri-kanan">
                    <div class="isi-entri">
                        <span class="nama" title="{{ $trx->nomor_transaksi }}">{{ $trx->nomor_transaksi }}</span>
                        <span class="teks-kanan">{{ uang($trx->grand_total) }} · {{ $trx->created_at->isToday() ? $trx->created_at->format('H:i') : $trx->created_at->format('d M H:i') }}</span>
                    </div>
                    <a href="{{ route('transaksi.riwayat') }}" class="tombol-ikon kecil abu" aria-label="Buka Riwayat Transaksi" title="Buka Riwayat Transaksi">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg>
                    </a>
                </div>
            @empty
                <p class="entri-kanan teks-kanan">Belum ada transaksi.</p>
            @endforelse
        </div>
    </aside>
@endif
