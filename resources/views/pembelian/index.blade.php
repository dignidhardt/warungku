@extends('layouts.app')

@section('judul', 'Riwayat Pembelian')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Riwayat Pembelian</h2>
            <p>Pembelian ke pemasok pada periode ini. Pencatatan dilakukan di menu Inventaris.</p>
        </div>

        <a href="{{ route('stok.index') }}" class="tombol abu">Kembali ke Inventaris</a>
    </div>

    <div class="kartu">
        <h3>Riwayat Pembelian — {{ \Illuminate\Support\Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y') }}</h3>

        <form action="{{ route('pembelian.index') }}" method="GET" class="baris-filter" style="margin-bottom:18px;">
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
                        <th>No. Pembelian</th>
                        <th>Tanggal</th>
                        <th>Pemasok</th>
                        <th>Oleh</th>
                        <th class="angka">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pembelians as $item)
                        <tr>
                            <td>
                                <a href="{{ route('pembelian.show', $item) }}">{{ $item->nomor_pembelian }}</a>
                            </td>
                            <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td>{{ $item->supplier ?: '—' }}</td>
                            <td class="kecil">{{ $item->user->name ?? '—' }}</td>
                            <td class="angka">{{ uang($item->total) }}</td>
                            <td class="kanan">
                                <div class="flex" style="justify-content:flex-end;">
                                    <a href="{{ route('pembelian.show', $item) }}" class="tombol abu kecil">Detail</a>
                                    <form action="{{ route('pembelian.batal', $item) }}" method="POST"
                                          data-konfirmasi="Batalkan pembelian {{ $item->nomor_pembelian }}? Stok akan ditarik kembali."
                                          onsubmit="return confirm(this.dataset.konfirmasi)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tombol merah kecil">Batalkan</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong">Belum ada pembelian pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pembelians->links() }}
    </div>
@endsection
