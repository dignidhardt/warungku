@extends('layouts.app')

@section('judul', 'Pengeluaran')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pengeluaran</h2>
            <p>Log biaya operasional dan prive pemilik. Pencatatan dilakukan di menu Inventaris.</p>
        </div>
    </div>

    <div class="kartu">
        <h3>Riwayat Pengeluaran — {{ \Illuminate\Support\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y') }}</h3>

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
                                      onsubmit="return confirm('Hapus pengeluaran {{ $item->kategori }} {{ uang($item->jumlah) }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada pengeluaran pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pengeluarans->links() }}
    </div>
@endsection
