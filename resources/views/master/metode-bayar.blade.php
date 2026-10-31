@extends('layouts.app')

@section('judul', 'Metode Bayar')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Metode Bayar</h2>
            <p>Opsi metode pembayaran di laman Kasir. Kode tidak bisa diubah setelah dibuat.</p>
        </div>
    </div>

    <div class="kartu">
        <h3>Tambah Metode Bayar</h3>

        <form action="{{ route('master.metode-bayar.simpan') }}" method="POST" class="baris-filter">
            @csrf

            <div class="bidang cari">
                <label for="nama">Nama</label>
                <input type="text" id="nama" name="nama" value="{{ old('nama') }}" required
                       maxlength="50" placeholder="mis. Kartu debit">
            </div>

            <div class="bidang">
                <label for="kode">Kode</label>
                <input type="text" id="kode" name="kode" value="{{ old('kode') }}" required
                       maxlength="20" placeholder="mis. debit">
                <div class="bantuan">Huruf kecil, angka, garis bawah, atau tanda hubung.</div>
            </div>

            <button type="submit" class="tombol">+ Tambah</button>
        </form>
    </div>

    <div class="kartu">
        <h3>Daftar Metode Bayar</h3>

        @if ($daftar->isEmpty())
            <p class="kosong">Belum ada metode bayar. Tambahkan dulu supaya kasir punya pilihan.</p>
        @else
            <div class="tabel-bungkus">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Kode</th>
                            <th class="tengah">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftar as $item)
                            <tr>
                                <td><strong>{{ $item->nama }}</strong></td>
                                <td><code>{{ $item->kode }}</code></td>
                                <td class="tengah">
                                    <div class="flex" style="justify-content:center;">
                                        <form action="{{ route('master.metode-bayar.ubah', $item) }}" method="POST"
                                              class="flex" style="gap:6px; justify-content:center;">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="nama" value="{{ $item->nama }}" required
                                                   maxlength="50" aria-label="Nama metode bayar"
                                                   style="height:30px; padding:0 8px; font-size:12px; border:1px solid #cbd5e1; border-radius:5px; width:150px;">
                                            <button type="submit" class="tombol kecil">Simpan</button>
                                        </form>

                                        <form action="{{ route('master.metode-bayar.hapus', $item) }}" method="POST"
                                              onsubmit="return confirm('Hapus metode {{ $item->nama }}? Transaksi lama tetap terbaca.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol merah kecil">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="paginasi">
                <span>Menampilkan {{ $daftar->firstItem() ?? 0 }}–{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} metode</span>
                <div class="tautan">{{ $daftar->links('pagination::warungku') }}</div>
            </div>
        @endif
    </div>
@endsection
