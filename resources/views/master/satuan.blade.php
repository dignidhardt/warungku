@extends('layouts.app')

@section('judul', 'Satuan')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Satuan</h2>
            <p>Satuan dasar dan satuan kemasan produk. Stok selalu disimpan dalam satuan dasar.</p>
        </div>
    </div>

    <div class="grid-dua">
        <div class="kartu">
            <h3>Satuan Kemasan</h3>
            <p class="kecil">Satuan kemasan (karung, dus, renceng). Boleh kosong kalau produk dijual per satuan dasar.</p>

            <form action="{{ route('master.satuan.simpan') }}" method="POST" class="baris-filter">
                @csrf
                <input type="hidden" name="tipe" value="kemasan">

                <div class="bidang cari">
                    <label for="nama-kemasan">Nama</label>
                    <input type="text" id="nama-kemasan" name="nama" value="{{ old('nama') }}" required
                           maxlength="50" placeholder="mis. karung">
                </div>

                <button type="submit" class="tombol">+ Tambah</button>
            </form>

            @if ($daftarKemasan->isEmpty())
                <p class="kosong">Belum ada satuan kemasan. Tambahkan dulu supaya form produk punya pilihan.</p>
            @else
                <div class="tabel-bungkus">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th class="tengah">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftarKemasan as $item)
                                <tr>
                                    <td><strong>{{ $item->nama }}</strong></td>
                                    <td class="tengah">
                                        <div class="flex" style="justify-content:center;">
                                            <form action="{{ route('master.satuan.ubah', $item) }}" method="POST"
                                                  class="flex" style="gap:6px; justify-content:center;">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="tipe" value="kemasan">
                                                <input type="text" name="nama" value="{{ $item->nama }}" required
                                                       maxlength="50" aria-label="Nama satuan kemasan"
                                                       style="height:30px; padding:0 8px; font-size:12px; border:1px solid #cbd5e1; border-radius:5px; width:140px;">
                                                <button type="submit" class="tombol kecil">Simpan</button>
                                            </form>

                                            <form action="{{ route('master.satuan.hapus', $item) }}" method="POST"
                                                  onsubmit="return confirm('Hapus satuan kemasan {{ $item->nama }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="tipe" value="kemasan">
                                                <button type="submit" class="tombol kecil merah">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="paginasi">
                    <span>Menampilkan {{ $daftarKemasan->firstItem() ?? 0 }}–{{ $daftarKemasan->lastItem() ?? 0 }} dari {{ $daftarKemasan->total() }} satuan kemasan</span>
                    <div class="tautan">{{ $daftarKemasan->links('pagination::warungku') }}</div>
                </div>
            @endif
        </div>

        <div class="kartu">
            <h3>Satuan Dasar</h3>
            <p class="kecil">Opsi satuan dasar produk (pcs, kg, liter). Stok selalu disimpan dalam satuan ini.</p>

            <form action="{{ route('master.satuan.simpan') }}" method="POST" class="baris-filter">
                @csrf

                <div class="bidang cari">
                    <label for="nama">Nama</label>
                    <input type="text" id="nama" name="nama" value="{{ old('nama') }}" required
                           maxlength="50" placeholder="mis. pcs, kg, liter">
                </div>

                <button type="submit" class="tombol">+ Tambah</button>
            </form>

            @if ($daftar->isEmpty())
                <p class="kosong">Belum ada satuan. Tambahkan dulu supaya form produk punya pilihan.</p>
            @else
                <div class="tabel-bungkus">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th class="tengah">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $item)
                                <tr>
                                    <td><strong>{{ $item->nama }}</strong></td>
                                    <td class="tengah">
                                        <div class="flex" style="justify-content:center;">
                                            <form action="{{ route('master.satuan.ubah', $item) }}" method="POST"
                                                  class="flex" style="gap:6px; justify-content:center;">
                                                @csrf
                                                @method('PUT')
                                                <input type="text" name="nama" value="{{ $item->nama }}" required
                                                       maxlength="50" aria-label="Nama satuan"
                                                       style="height:30px; padding:0 8px; font-size:12px; border:1px solid #cbd5e1; border-radius:5px; width:140px;">
                                                <button type="submit" class="tombol kecil">Simpan</button>
                                            </form>

                                            <form action="{{ route('master.satuan.hapus', $item) }}" method="POST"
                                                  onsubmit="return confirm('Hapus satuan {{ $item->nama }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="tombol kecil merah">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="paginasi">
                    <span>Menampilkan {{ $daftar->firstItem() ?? 0 }}–{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} satuan</span>
                    <div class="tautan">{{ $daftar->links('pagination::warungku') }}</div>
                </div>
            @endif
        </div>
    </div>
@endsection
