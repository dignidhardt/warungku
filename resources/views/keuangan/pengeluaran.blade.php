@extends('layouts.app')

@section('judul', 'Pengeluaran')

@push('gaya')
<style>
    .modal-kotak .bidang .tanggal-field { width: 100%; }
</style>
@endpush

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pengeluaran</h2>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
            <button type="button" class="tombol-tambah-baris" id="tombol-tambah-pengeluaran"
                    aria-label="Tambah Pengeluaran" title="Tambah Pengeluaran">＋</button>
        @endif
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        <div style="margin-bottom:18px;">
            @include('partials.filter-rentang', [
                'action' => route('keuangan.pengeluaran'),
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
                    @forelse ($riwayat as $baris)
                        <tr>
                            <td>{{ $baris['tanggal']->translatedFormat('d M Y') }}</td>
                            @if ($baris['jenis'] === 'pengeluaran')
                                <td>{{ $baris['nomor'] ?: '—' }}</td>
                                <td>
                                    {{ $baris['kategori'] }}
                                    @if ($baris['adalah_prive'])
                                        <span class="lencana kuning">Prive</span>
                                    @endif
                                </td>
                                <td class="kecil">{{ $baris['keterangan'] ?: '—' }}</td>
                                <td class="angka">{{ uang($baris['jumlah']) }}</td>
                                <td class="kanan">
                                    <form action="{{ route('keuangan.pengeluaran.hapus', $baris['model']) }}" method="POST"
                                          data-konfirmasi="Hapus pengeluaran {{ $baris['kategori'] }} {{ uang($baris['jumlah']) }}?"
                                          onsubmit="return confirm(this.dataset.konfirmasi)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tombol merah kecil">Hapus</button>
                                    </form>
                                </td>
                            @else
                                <td><a href="{{ route('pembelian.show', $baris['model']) }}">{{ $baris['nomor'] }}</a></td>
                                <td><span class="lencana abu">Pembelian</span></td>
                                <td class="kecil">{{ $baris['keterangan'] }}</td>
                                <td class="angka">{{ uang($baris['jumlah']) }}</td>
                                <td class="kanan">
                                    <a href="{{ route('pembelian.show', $baris['model']) }}" class="tombol abu kecil">Detail</a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong">Belum ada pengeluaran.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($riwayat->hasPages())
            <div class="paginasi">
                <div class="tautan">{{ $riwayat->links('pagination::warungku') }}</div>
            </div>
        @endif
    </div>

    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
        <div class="modal-latar" id="modal-pengeluaran"{{ $errors->any() ? '' : ' hidden' }}>
            <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-pengeluaran">
                <div class="modal-kepala">
                    <h3 id="judul-modal-pengeluaran">Simpan Pengeluaran</h3>
                    <button type="button" class="modal-tutup" id="btn-tutup-pengeluaran" aria-label="Tutup">&times;</button>
                </div>

                <form id="form-pengeluaran" action="{{ route('stok.pengeluaran.simpan') }}" method="POST">
                    @csrf

                    <div class="bidang">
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

                    <div class="bidang">
                        <label for="keterangan-pengeluaran">Keterangan</label>
                        <input type="text" id="keterangan-pengeluaran" name="keterangan"
                               placeholder="Opsional, mis. listrik bulan ini" value="{{ old('keterangan') }}">
                    </div>

                    <div class="bidang">
                        <label for="tanggal-pengeluaran">Tanggal</label>
                        @include('partials.input-tanggal', ['id' => 'tanggal-pengeluaran', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => true])
                    </div>

                    <div class="bidang">
                        <label for="jumlah-pengeluaran">Jumlah (Rp)</label>
                        <input type="text" id="jumlah-pengeluaran" inputmode="numeric" autocomplete="off"
                               placeholder="Rp." data-rupiah-bulat data-rupiah-asli="jumlah"
                               value="{{ old('jumlah') ? 'Rp.' . number_format((int) old('jumlah'), 0, ',', '.') : '' }}">
                        <input type="hidden" name="jumlah" data-rupiah-tujuan="jumlah" value="{{ old('jumlah') }}">
                    </div>

                    <div class="modal-aksi">
                        <button type="button" class="tombol abu" id="btn-batal-pengeluaran">Batal</button>
                        <button type="submit" class="tombol" aria-label="Simpan Pengeluaran" title="Simpan Pengeluaran">Simpan</button>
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

    const modal = document.getElementById('modal-pengeluaran');

    if (!modal) {
        return;
    }

    const tombolTambah = document.getElementById('tombol-tambah-pengeluaran');
    const btnTutup = document.getElementById('btn-tutup-pengeluaran');
    const btnBatal = document.getElementById('btn-batal-pengeluaran');
    const pilihKategori = document.getElementById('kategori_id');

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
