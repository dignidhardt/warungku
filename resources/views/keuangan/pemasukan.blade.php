@extends('layouts.app')

@section('judul', 'Pemasukan')

@push('gaya')
<style>
    .modal-kotak .bidang .tanggal-field { width: 100%; }
</style>
@endpush

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pemasukan</h2>
        </div>

        @if (auth()->user()->isAdmin())
            <button type="button" class="tombol-tambah-baris" id="tombol-tambah-pemasukan"
                    aria-label="Tambah Pemasukan" title="Tambah Pemasukan">＋</button>
        @endif
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        <div style="margin-bottom:18px;">
            @include('partials.filter-rentang', [
                'action' => route('keuangan.pemasukan'),
                'dariInput' => $dariInput,
                'sampaiInput' => $sampaiInput,
            ])
        </div>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Transaksi</th>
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
                            <td>{{ $item->nomor_transaksi ?: '—' }}</td>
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
                            <td colspan="6" class="kosong">Belum ada pemasukan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pemasukans->links() }}
    </div>

    @if (auth()->user()->isAdmin())
        <div class="modal-latar" id="modal-pemasukan"{{ $errors->any() ? '' : ' hidden' }}>
            <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-pemasukan">
                <div class="modal-kepala">
                    <h3 id="judul-modal-pemasukan">Simpan Pemasukan</h3>
                    <button type="button" class="modal-tutup" id="btn-tutup-pemasukan" aria-label="Tutup">&times;</button>
                </div>

                <form id="form-pemasukan" action="{{ route('stok.pemasukan.simpan') }}" method="POST">
                    @csrf

                    <div class="bidang">
                        <label for="kategori-pemasukan">Kategori</label>
                        <select id="kategori-pemasukan" name="kategori_id" required>
                            <option value=""></option>
                            @foreach ($kategori as $k)
                                <option value="{{ $k->id }}" @selected((int) old('kategori_id') === $k->id)>
                                    {{ $k->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="bidang">
                        <label for="keterangan-pemasukan">Keterangan</label>
                        <input type="text" id="keterangan-pemasukan" name="keterangan"
                               placeholder="Opsional" value="{{ old('keterangan') }}">
                    </div>

                    <div class="bidang">
                        <label for="tanggal-pemasukan">Tanggal</label>
                        @include('partials.input-tanggal', ['id' => 'tanggal-pemasukan', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => true])
                    </div>

                    <div class="bidang">
                        <label for="jumlah-pemasukan">Jumlah (Rp)</label>
                        <input type="text" id="jumlah-pemasukan" inputmode="numeric" autocomplete="off"
                               placeholder="Rp." data-rupiah-bulat data-rupiah-asli="jumlah"
                               value="{{ old('jumlah') ? 'Rp.' . number_format((int) old('jumlah'), 0, ',', '.') : '' }}">
                        <input type="hidden" name="jumlah" data-rupiah-tujuan="jumlah" value="{{ old('jumlah') }}">
                    </div>

                    <div class="modal-aksi">
                        <button type="button" class="tombol abu" id="btn-batal-pemasukan">Batal</button>
                        <button type="submit" class="tombol" aria-label="Simpan Pemasukan" title="Simpan Pemasukan">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('skrip')
<script>
(function () {
    'use strict';

    const modal = document.getElementById('modal-pemasukan');

    if (!modal) {
        return;
    }

    const tombolTambah = document.getElementById('tombol-tambah-pemasukan');
    const btnTutup = document.getElementById('btn-tutup-pemasukan');
    const btnBatal = document.getElementById('btn-batal-pemasukan');
    const pilihKategori = document.getElementById('kategori-pemasukan');

    function tutup() {
        modal.hidden = true;
    }

    tombolTambah.addEventListener('click', function () {
        modal.hidden = false;
        pilihKategori.focus();
    });

    btnTutup.addEventListener('click', tutup);
    btnBatal.addEventListener('click', tutup);

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            tutup();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) {
            tutup();
        }
    });
})();
</script>
@endpush
