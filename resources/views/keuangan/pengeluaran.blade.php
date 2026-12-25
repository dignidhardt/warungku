@extends('layouts.app')

@section('judul', 'Pengeluaran')

@section('konten')
    @php
        $labelDari = \Illuminate\Support\Carbon::parse($dariInput)->translatedFormat('d M Y');
        $labelSampai = \Illuminate\Support\Carbon::parse($sampaiInput)->translatedFormat('d M Y');
        $labelRentang = $dariInput === $sampaiInput ? $labelDari : $labelDari.' – '.$labelSampai;
    @endphp

    <div class="judul-halaman">
        <div>
            <h2>Pengeluaran</h2>
        </div>
    </div>

    @include('partials.pesan-global')

    {{-- Form pencatatan pengeluaran (dipindah dari Inventaris). Pola sama
         dengan Pemasukan: Keterangan paling lebar. --}}
    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
        <div class="kartu">
            <h3>Simpan Pengeluaran</h3>

            <form action="{{ route('stok.pengeluaran.simpan') }}" method="POST">
                @csrf

                <div class="baris-filter">
                    <div class="bidang bidang-sempit">
                        <label for="kategori_id">Kategori</label>
                        <select id="kategori_id" name="kategori_id" required>
                            <option value=""></option>
                            @foreach ($kategori as $k)
                                <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                    {{ $k->nama }}{{ $k->adalah_prive ? ' (Prive)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="bidang bidang-lebar">
                        <label for="keterangan-pengeluaran">Keterangan</label>
                        <input type="text" id="keterangan-pengeluaran" name="keterangan" placeholder="Opsional, mis. listrik bulan ini">
                    </div>

                    <div class="bidang bidang-tetap">
                        <label for="tanggal-pengeluaran">Tanggal</label>
                        @include('partials.input-tanggal', ['id' => 'tanggal-pengeluaran', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => true])
                    </div>

                    <div class="bidang bidang-jumlah">
                        <label for="jumlah-pengeluaran">Jumlah (Rp)</label>
                        <input type="text" id="jumlah-pengeluaran" inputmode="numeric" autocomplete="off"
                               placeholder="Rp." data-rupiah-bulat data-rupiah-asli="jumlah"
                               value="{{ old('jumlah') ? 'Rp.' . number_format((int) old('jumlah'), 0, ',', '.') : '' }}">
                        <input type="hidden" name="jumlah" data-rupiah-tujuan="jumlah" value="{{ old('jumlah') }}">
                    </div>

                    <button type="submit" class="tombol-ikon" aria-label="Simpan Pengeluaran" title="Simpan Pengeluaran">
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
                                        <path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16c-1.66 0-3-1.34-3-3s1.34-3 3-3 3 1.34 3 3-1.34 3-3 3zm3-10H5V5h10v4z"/>
                                    </svg>
                    </button>
                </div>
            </form>
            <p class="kecil" style="margin-top: 8px;">Pembelian barang dicatat lewat Inventaris (+ Stok / + Tambah Produk) — jangan dicatat lagi di sini.</p>
        </div>
    @endif

    <div class="kartu">
        <h3>Riwayat Pengeluaran — {{ $labelRentang }}</h3>

        <div style="margin-bottom:18px;">
            @include('partials.filter-rentang', [
                'action' => route('keuangan.pengeluaran'),
                'dariInput' => $dariInput,
                'sampaiInput' => $sampaiInput,
            ])
        </div>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kategori</th>
                        <th>Keterangan</th>
                        <th class="angka">Jumlah</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pengeluarans as $item)
                        <tr>
                            <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td>
                                {{ $item->kategori }}
                                @if ($item->adalah_prive)
                                    <span class="lencana kuning">Prive</span>
                                @endif
                            </td>
                            <td class="kecil">{{ $item->keterangan ?: '—' }}</td>
                            <td class="angka">{{ uang($item->jumlah) }}</td>
                            <td class="kanan">
                                <form action="{{ route('keuangan.pengeluaran.hapus', $item) }}" method="POST"
                                      data-konfirmasi="Hapus pengeluaran {{ $item->kategori }} {{ uang($item->jumlah) }}?"
                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada pengeluaran.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pengeluarans->links() }}
    </div>

    <div class="kartu">
        <h3>Pembelian Barang — {{ $labelRentang }}</h3>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Pembelian</th>
                        <th>Pemasok</th>
                        <th>Keterangan</th>
                        <th class="angka">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pembelianRentang as $item)
                        <tr>
                            <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td><a href="{{ route('pembelian.show', $item) }}">{{ $item->nomor_pembelian }}</a></td>
                            <td>{{ $item->supplier ?: '—' }}</td>
                            <td class="kecil">{{ $item->keterangan ?: '—' }}</td>
                            <td class="angka">{{ uang($item->total) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada pembelian pada rentang ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($pembelianRentang->isNotEmpty())
            <p class="kecil" style="margin-top: 10px;">Total pembelian: {{ uang($pembelianRentang->sum('total')) }}</p>
        @endif

        <p class="kecil" style="margin-top: 6px;">
            Daftar ini baca-saja dan tidak menambah Pengeluaran — supaya biaya tidak terhitung dua kali di Laba Rugi.
            <a href="{{ route('pembelian.index') }}">Buka Riwayat Pembelian</a>.
        </p>
    </div>
@endsection
