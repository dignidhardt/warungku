@extends('layouts.app')

@section('judul', 'Pembelian')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pembelian Barang</h2>
            <p>Catat pembelian ke supplier. Stok bertambah dan harga beli produk ikut diperbarui.</p>
        </div>

        <div class="flex">
            <button type="button" id="tombol-pembelian-baru" class="tombol">+ Pembelian Baru</button>
        </div>
    </div>

    <div class="kartu">
        <form action="{{ route('pembelian.index') }}" method="GET" class="baris-filter">
            <div class="bidang cari">
                <label for="cari">Cari</label>
                <input type="text" id="cari" name="cari" value="{{ $cari }}" placeholder="Nomor pembelian atau supplier">
            </div>
            <button type="submit" class="tombol">Cari</button>
        </form>
    </div>

    <div class="kartu">
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>No. Pembelian</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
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
                                <a href="{{ route('pembelian.show', $item) }}" class="tombol abu kecil">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong">Belum ada pembelian tercatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pembelians->links() }}
    </div>

    {{-- Form pembelian baru dirender penuh di HTML awal (bukan fetch):
         inisialisasi input data-rupiah oleh rupiah.js hanya menjangkau
         markup yang sudah ada di dokumen. Dialog wajib terbuka otomatis
         saat validasi gagal / ada isian lama, ditandai lewat atribut
         data-buka-otomatis lalu dibaca skrip di bawah. --}}
    <dialog id="dialog-pembelian" class="modal-dialog"
            @if ($errors->any() || old('items')) data-buka-otomatis @endif>
        <div class="modal-dialog-kepala">
            <h3>Tambah Pembelian</h3>
            <button type="button" id="tutup-dialog-pembelian" class="tombol abu kecil"
                    aria-label="Tutup">&times;</button>
        </div>

        <div class="modal-dialog-isi">
            @include('pembelian._form-pembelian', ['produks' => $produks])
        </div>
    </dialog>
@endsection

@push('gaya')
<style>
    /* Dialog pembelian memakai palet & token CSS yang sudah ada. */
    #dialog-pembelian {
        display: flex;
        flex-direction: column;
        width: min(1100px, 94vw);
        max-height: 92vh;
        padding: 0;
        border: 1px solid var(--garis);
        border-radius: var(--radius);
        background: var(--putih);
        color: var(--teks);
    }

    #dialog-pembelian::backdrop { background: rgba(15, 23, 42, .4); }

    .modal-dialog-kepala {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 16px 22px;
        border-bottom: 1px solid var(--garis);
        flex: 0 0 auto;
    }

    .modal-dialog-kepala h3 {
        margin: 0;
        font-size: 18px;
        color: var(--teks);
    }

    .modal-dialog-isi {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 22px;
    }
</style>
@endpush

@push('skrip')
<script>
(function () {
    'use strict';

    const dialog = document.getElementById('dialog-pembelian');

    if (!dialog) return;

    const buka = function () {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        }
    };

    const tombolBuka = document.getElementById('tombol-pembelian-baru');
    const tombolTutup = document.getElementById('tutup-dialog-pembelian');

    if (tombolBuka) {
        tombolBuka.addEventListener('click', buka);
    }

    if (tombolTutup) {
        tombolTutup.addEventListener('click', function () {
            dialog.close();
        });
    }

    // Klik pada latar gelap (di luar panel) menutup dialog.
    dialog.addEventListener('click', function (e) {
        if (e.target === dialog) {
            dialog.close();
        }
    });

    // Buka otomatis saat validasi gagal atau ada isian lama dari partial.
    if (dialog.hasAttribute('data-buka-otomatis')) {
        buka();
    }
})();
</script>
@endpush
