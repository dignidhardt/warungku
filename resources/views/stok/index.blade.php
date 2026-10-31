@extends('layouts.app')

@section('judul', 'Inventaris')

@push('gaya')
<style>
    /* Dua kolom 50–50: daftar stok di kiri, semua pintu input di kanan.
       Di layar sempit kolom ditumpuk supaya tabel tetap terbaca. */
    .inventaris-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
        align-items: start;
    }

    @media (max-width: 900px) {
        .inventaris-grid { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Inventaris</h2>
            <p>Diurutkan dari stok paling sedikit. {{ $produk->total() }} produk terdaftar.</p>
        </div>

        <div class="flex">
            <a href="{{ route('stok.riwayat') }}" class="tombol abu">Riwayat Stok</a>

            @if (auth()->user()->isAdmin())
                <a href="{{ route('stok.create') }}" class="tombol">+ Tambah Produk</a>
            @endif
        </div>
    </div>

    <div class="inventaris-grid">
        {{-- Kolom kiri: daftar produk. --}}
        <div class="kartu">
            <h2>Stok</h2>

            <div class="baris-statistik">
                <div class="statistik merah">
                    <div class="label">Stok Habis</div>
                    <div class="nilai">{{ $totalHabis }} <span class="satuan">produk</span></div>
                </div>
                <div class="statistik kuning">
                    <div class="label">Stok Menipis</div>
                    <div class="nilai">{{ $totalMenipis }} <span class="satuan">produk</span></div>
                </div>
            </div>

            <form action="{{ route('stok.index') }}" method="GET" class="baris-filter" style="margin-bottom:18px;">
                <div class="bidang cari">
                    <label for="cari">Cari produk</label>
                    <input type="text" id="cari" name="cari" value="{{ $keyword }}"
                           placeholder="Nama, barcode, atau kategori...">
                </div>

                <div class="bidang">
                    <label for="status">Status stok</label>
                    <select id="status" name="status">
                        <option value="">Semua</option>
                        <option value="menipis" @selected($status === 'menipis')>Menipis</option>
                        <option value="habis" @selected($status === 'habis')>Habis</option>
                    </select>
                </div>

                <button type="submit" class="tombol">Cari</button>

                @if ($keyword !== '' || $status)
                    <a href="{{ route('stok.index') }}" class="tombol abu">Reset</a>
                @endif
            </form>

            <div class="tabel-bungkus">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Barcode</th>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th class="angka">Harga Beli</th>
                            <th class="angka">Harga Jual</th>
                            <th class="tengah">Stok</th>
                            <th class="tengah">Status</th>
                            <th class="tengah">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($produk as $item)
                            <tr>
                                <td class="kecil">{{ $item->barcode }}</td>
                                <td>
                                    <strong>{{ $item->nama_produk }}</strong>
                                </td>
                                <td>{{ $item->kategori }}</td>
                                <td class="angka">{{ uang($item->harga_beli) }}</td>
                                <td class="angka">{{ uang($item->harga_jual) }}</td>
                                <td class="tengah"><strong>{{ $item->stok }}</strong></td>
                                <td class="tengah">
                                    @php
                                        $warna = ['aman' => 'hijau', 'menipis' => 'kuning', 'habis' => 'merah'][$item->status_stok];
                                    @endphp
                                    <span class="lencana {{ $warna }}">{{ $item->status_stok }}</span>
                                </td>
                                <td class="tengah">
                                    <div class="flex" style="justify-content:center;">
                                        <a href="{{ route('stok.show', $item) }}" class="tombol kecil abu">Detail</a>

                                        @if (auth()->user()->isAdmin())
                                            <a href="{{ route('stok.edit', $item) }}" class="tombol kecil">Ubah</a>

                                            <form action="{{ route('stok.destroy', $item) }}" method="POST"
                                                  onsubmit="return confirm('Hapus produk {{ $item->nama_produk }}? Riwayat stoknya ikut terhapus.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="tombol kecil merah">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="kosong">
                                    Tidak ada produk yang cocok.
                                    @if (auth()->user()->isAdmin())
                                        <a href="{{ route('stok.create') }}">Tambah produk baru</a>.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="paginasi">
                <span>Menampilkan {{ $produk->firstItem() ?? 0 }}–{{ $produk->lastItem() ?? 0 }} dari {{ $produk->total() }} produk</span>
                <div class="tautan">{{ $produk->links('pagination::warungku') }}</div>
            </div>
        </div>

        {{-- Kolom kanan: pembelian, pengeluaran, pemasukan. --}}
        <div>
            @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
            <div class="kartu">
                <div class="judul-panel" style="margin-bottom:16px;">
                    <h2 style="margin:0;">Pembelian Barang</h2>
                    <a href="{{ route('pembelian.index') }}" class="tombol abu kecil">Riwayat Pembelian</a>
                </div>

                @include('pembelian._form-pembelian', ['produks' => $produks])
            </div>
            @endif

            {{-- Form pengeluaran hanya untuk admin & gudang; kasir hanya bisa
                 melihat daftar produk (rutenya IsAdminOrGudang). --}}
            @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
            <div class="kartu">
                <h2>Simpan Pengeluaran</h2>

                <form action="{{ route('stok.pengeluaran.simpan') }}" method="POST">
                    @csrf

                    <div class="baris-filter">
                        <div class="bidang cari">
                            <label for="kategori_id">Kategori</label>
                            <select id="kategori_id" name="kategori_id" required>
                                <option value="">— pilih kategori —</option>
                                @foreach ($kategori as $k)
                                    <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                        {{ $k->nama }}{{ $k->adalah_prive ? ' (Prive)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="bidang">
                            <label for="tanggal-pengeluaran">Tanggal</label>
                            <input type="date" id="tanggal-pengeluaran" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required>
                        </div>

                        <div class="bidang">
                            <label for="jumlah-pengeluaran">Jumlah (Rp)</label>
                            <input type="number" id="jumlah-pengeluaran" name="jumlah" min="1" step="100" required>
                        </div>

                        <div class="bidang cari">
                            <label for="keterangan-pengeluaran">Keterangan</label>
                            <input type="text" id="keterangan-pengeluaran" name="keterangan" placeholder="Opsional, mis. listrik bulan ini">
                        </div>

                        <button type="submit" class="tombol">Simpan Pengeluaran</button>
                    </div>
                </form>
            </div>
            @endif

            @if (auth()->user()->isAdmin())
                <div class="kartu">
                    <h2>Simpan Pemasukan</h2>

                    <form action="{{ route('stok.pemasukan.simpan') }}" method="POST">
                        @csrf

                        <div class="baris-filter">
                            <div class="bidang cari">
                                <label for="kategori-pemasukan">Kategori</label>
                                <select id="kategori-pemasukan" name="kategori_id" required>
                                    <option value="">— pilih kategori —</option>
                                    @foreach ($kategoriPemasukan as $k)
                                        <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                            {{ $k->nama }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="bidang">
                                <label for="tanggal-pemasukan">Tanggal</label>
                                <input type="date" id="tanggal-pemasukan" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required>
                            </div>

                            <div class="bidang">
                                <label for="jumlah-pemasukan">Jumlah (Rp)</label>
                                <input type="number" id="jumlah-pemasukan" name="jumlah" min="1" step="100" required>
                            </div>

                            <div class="bidang cari">
                                <label for="keterangan-pemasukan">Keterangan</label>
                                <input type="text" id="keterangan-pemasukan" name="keterangan" placeholder="Opsional">
                            </div>

                            <button type="submit" class="tombol">Simpan Pemasukan</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
