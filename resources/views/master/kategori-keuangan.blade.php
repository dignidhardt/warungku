@extends('layouts.app')

@section('judul', $judul)

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>{{ $judul }}</h2>
            <p>Opsi kategori untuk pencatatan {{ $pakaiPrive ? 'pengeluaran' : 'pemasukan' }}.</p>
        </div>
    </div>

    <div class="kartu">
        <h3>Tambah {{ $judul }}</h3>

        <form action="{{ route($prefix.'.simpan') }}" method="POST" class="baris-filter">
            @csrf

            <div class="bidang cari">
                <label for="nama">Nama</label>
                <input type="text" id="nama" name="nama" value="{{ old('nama') }}" required
                       maxlength="60" placeholder="mis. Transportasi">
            </div>

            <button type="submit" class="tombol">+ Tambah</button>
        </form>
    </div>

    <div class="kartu">
        <h3>Daftar {{ $judul }}</h3>

        @if ($daftar->isEmpty())
            <p class="kosong">Belum ada {{ strtolower($judul) }}. Tambahkan dulu supaya form punya pilihan.</p>
        @else
            <div class="tabel-bungkus">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th class="tengah">Dipakai</th>
                            <th class="tengah">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftar as $item)
                            <tr>
                                <td>
                                    <strong>{{ $item->nama }}</strong>
                                    @if ($pakaiPrive && strtolower($item->nama) === 'prive')
                                        <span class="lencana kuning">Prive</span>
                                    @endif
                                </td>
                                <td class="tengah">{{ $pakaiPrive ? $item->pengeluaran_count : $item->pemasukan_count }}</td>
                                <td class="tengah">
                                    <div class="flex" style="justify-content:center;">
                                        <form action="{{ route($prefix.'.ubah', $item) }}" method="POST"
                                              class="flex" style="gap:6px; justify-content:center;">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="nama" value="{{ $item->nama }}" required
                                                   maxlength="60" aria-label="Nama kategori"
                                                   style="height:30px; padding:0 8px; font-size:12px; border:1px solid #cbd5e1; border-radius:5px; width:150px;">
                                            <button type="submit" class="tombol kecil">Simpan</button>
                                        </form>

                                        <form action="{{ route($prefix.'.hapus', $item) }}" method="POST"
                                              onsubmit="return confirm('Hapus kategori {{ $item->nama }}?')">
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
                <span>Menampilkan {{ $daftar->firstItem() ?? 0 }}–{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} kategori</span>
                <div class="tautan">{{ $daftar->links('pagination::warungku') }}</div>
            </div>
        @endif
    </div>
@endsection
