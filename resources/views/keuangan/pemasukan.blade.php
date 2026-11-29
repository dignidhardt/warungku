@extends('layouts.app')

@section('judul', 'Pemasukan')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pemasukan</h2>
            <p>Log uang masuk di luar penjualan kasir. Bisa dicatat langsung dari laman ini.</p>
        </div>
    </div>

    {{-- Form pencatatan pemasukan (dipindah dari Inventaris, khusus admin).
         Lebarnya sama dengan container tabel di bawah. --}}
    @if (auth()->user()->isAdmin())
        <div class="kartu">
            <h3>Simpan Pemasukan</h3>

            <form action="{{ route('stok.pemasukan.simpan') }}" method="POST">
                @csrf

                <div class="baris-filter">
                    <div class="bidang cari">
                        <label for="kategori-pemasukan">Kategori</label>
                        <select id="kategori-pemasukan" name="kategori_id" required>
                            <option value="">— pilih kategori —</option>
                            @foreach ($kategori as $k)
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

    <div class="kartu">
        <h3>
            Riwayat Pemasukan
            @if ($adaFilter)
                — {{ \Illuminate\Support\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y') }}
            @else
                — Semua
            @endif
        </h3>

        <form action="{{ route('keuangan.pemasukan') }}" method="GET" class="baris-filter" style="margin-bottom:18px;">
            <div class="bidang">
                <label for="bulan">Bulan</label>
                <select id="bulan" name="bulan">
                    @foreach (range(1, 12) as $b)
                        <option value="{{ $b }}" @selected($bulan === $b)>
                            {{ \Illuminate\Support\Carbon::create(2000, $b, 1)->translatedFormat('F') }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="bidang">
                <label for="tahun">Tahun</label>
                <select id="tahun" name="tahun">
                    @foreach ($daftarTahun as $t)
                        <option value="{{ $t }}" @selected($tahun === (int) $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="tombol">Tampilkan</button>

            @if ($adaFilter)
                <a href="{{ route('keuangan.pemasukan') }}" class="tombol abu">Semua</a>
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
                    @forelse ($pemasukans as $item)
                        <tr>
                            <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td>{{ $item->kategori }}</td>
                            <td class="kecil">{{ $item->keterangan ?: '—' }}</td>
                            <td class="angka">{{ uang($item->jumlah) }}</td>
                            <td class="kanan">
                                <form action="{{ route('keuangan.pemasukan.hapus', $item) }}" method="POST"
                                      data-konfirmasi="Hapus pemasukan {{ $item->kategori }} {{ uang($item->jumlah) }}?"
                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada pemasukan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pemasukans->links() }}
    </div>
@endsection
