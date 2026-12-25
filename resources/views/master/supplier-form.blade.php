@extends('layouts.app')

@section('judul', $supplier->exists ? 'Ubah Supplier' : 'Tambah Supplier')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('master.supplier'), 'label' => 'Kembali'])
            <div>
                <h2>{{ $supplier->exists ? 'Ubah Supplier' : 'Tambah Supplier' }}</h2>
                <p>
                    @if ($supplier->exists)
                        Kode supplier: <strong>{{ $supplier->kode }}</strong>
                    @else
                        Kode supplier dibuat otomatis (SUP-001, SUP-002, dst).
                    @endif
                </p>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        <div class="kartu">
            <form action="{{ $supplier->exists ? route('master.supplier.update', $supplier) : route('master.supplier.store') }}"
                  method="POST">
                @csrf
                @if ($supplier->exists)
                    @method('PUT')
                @endif

                <div class="baris-form">
                    <div class="bidang">
                        <label for="nama">Nama Pemasok</label>
                        <input type="text" id="nama" name="nama" required
                               value="{{ old('nama', $supplier->nama) }}" placeholder="mis. Toko Sembako Jaya">
                    </div>

                    <div class="bidang">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email"
                               value="{{ old('email', $supplier->email) }}" placeholder="nama@gmail.com">
                        <div class="bantuan">Hanya email Gmail (domain gmail.com). Boleh dikosongkan.</div>
                    </div>
                </div>

                <div class="baris-form">
                    <div class="bidang">
                        <label for="telepon">Telepon</label>
                        {{-- Ditampilkan ternormalisasi (formatTelepon) supaya
                             bentuknya sama dengan tabel pemasok. `old()` tetap
                             diutamakan agar ketikan terakhir tidak hilang saat
                             validasi gagal. --}}
                        <input type="text" id="telepon" name="telepon"
                               value="{{ old('telepon', $supplier->telepon ? formatTelepon($supplier->telepon) : '') }}"
                               placeholder="mis. 0812-3456-7890">
                    </div>

                    <div class="bidang">
                        <label for="alamat">Alamat</label>
                        <input type="text" id="alamat" name="alamat"
                               value="{{ old('alamat', $supplier->alamat) }}" placeholder="mis. Pasar Indomaret, Block C">
                    </div>
                </div>

                <div class="flex">
                    <button type="submit" class="tombol">
                        {{ $supplier->exists ? 'Simpan Perubahan' : 'Simpan Pemasok' }}
                    </button>
                    <a href="{{ route('master.supplier') }}" class="tombol abu">Batal</a>
                </div>
            </form>
        </div>
    </div>
@endsection
