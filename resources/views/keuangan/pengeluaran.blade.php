@extends('layouts.app')

@section('judul', 'Pengeluaran')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pengeluaran</h2>
        </div>
    </div>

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
        </div>
    @endif

    <div class="kartu">
        <h3>
            Riwayat Pengeluaran
            @if ($adaFilter)
                — {{ \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('d M Y') }}
            @endif
        </h3>

        <form action="{{ route('keuangan.pengeluaran') }}" method="GET" class="baris-filter kanan-atas" style="margin-bottom:18px;">
            <div class="bidang bidang-tetap">
                <label for="tanggal">Tanggal</label>
                @include('partials.input-tanggal', ['id' => 'tanggal', 'name' => 'tanggal', 'value' => $tanggal])
            </div>

            <button type="submit" class="tombol">Tampilkan</button>

            @if ($adaFilter)
                <a href="{{ route('keuangan.pengeluaran') }}" class="tombol abu">Semua</a>
            @endif
        </form>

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
@endsection
