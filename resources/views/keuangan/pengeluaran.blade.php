@extends('layouts.app')

@section('judul', 'Pengeluaran')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pengeluaran</h2>
            <p>Log biaya operasional dan prive pemilik. Bisa dicatat langsung dari laman ini.</p>
        </div>
    </div>

    {{-- Form pencatatan pengeluaran (dipindah dari Inventaris). Lebarnya sama
         dengan container tabel di bawah karena keduanya memakai `.kartu`. --}}
    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
        <div class="kartu">
            <h3>Simpan Pengeluaran</h3>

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

    <div class="kartu">
        <h3>
            Riwayat Pengeluaran
            @if ($adaFilter)
                — {{ \Illuminate\Support\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y') }}
            @else
                — Semua
            @endif
        </h3>

        <form action="{{ route('keuangan.pengeluaran') }}" method="GET" class="baris-filter" style="margin-bottom:18px;">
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
