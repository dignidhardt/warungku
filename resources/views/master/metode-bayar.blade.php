@extends('layouts.app')

@section('judul', 'Metode Bayar')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('master.data-warung'), 'label' => 'Back'])
            <div>
                <h2>Metode Bayar</h2>
            </div>
        </div>

        <div class="flex">
            <button type="button" class="tombol" id="btn-tambah-metode">+ Tambah Metode Pembayaran</button>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        <div class="kartu">
            <h3>Daftar Metode Bayar</h3>

            @if ($daftar->isEmpty())
                <p class="kosong">Belum ada metode bayar. Tambahkan dulu supaya kasir punya pilihan.</p>
            @else
                <div class="tabel-bungkus">
                    <table class="tabel tabel-metode">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Deskripsi</th>
                                <th class="tengah">Status</th>
                                <th class="kanan">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $item)
                                <tr data-kode="{{ $item->kode }}" class="{{ $item->aktif ? '' : 'nonaktif' }}">
                                    <td>
                                        <div class="metode-nama">
                                            <strong>{{ $item->nama }}</strong>
                                            @if ($item->is_default)
                                                <span class="lencana biru">Default</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="kecil">
                                        {{ $item->deskripsi ?: ($item->tipe === 'tunai' ? 'Pembayaran tunai di kasir.' : 'Pembayaran QRIS.') }}
                                    </td>
                                    <td class="tengah">
                                        @if ($item->is_default)
                                            <span class="lencana hijau">Aktif</span>
                                        @else
                                            <form action="{{ route('master.metode-bayar.toggle', $item) }}" method="POST" class="toggle-form">
                                                @csrf
                                                <button type="submit" class="toggle-switch {{ $item->aktif ? 'hidup' : '' }}"
                                                        aria-pressed="{{ $item->aktif ? 'true' : 'false' }}"
                                                        aria-label="{{ $item->aktif ? 'Nonaktifkan' : 'Aktifkan' }} {{ $item->nama }}"
                                                        title="{{ $item->aktif ? 'Aktif — tampil di Kasir' : 'Nonaktif — hilang dari Kasir' }}">
                                                    <span class="toggle-knob"></span>
                                                </button>
                                                <span class="toggle-label">{{ $item->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                            </form>
                                        @endif
                                    </td>
                                    <td class="kanan">
                                        @if (! $item->is_default)
                                            <div class="metode-aksi">
                                                <button type="button" class="tombol kecil abu btn-edit-metode"
                                                        data-id="{{ $item->id }}"
                                                        data-nama="{{ $item->nama }}"
                                                        data-tipe="{{ $item->tipe }}"
                                                        data-deskripsi="{{ $item->deskripsi }}"
                                                        data-gambar="{{ $item->gambar ? asset('storage/'.$item->gambar) : '' }}"
                                                        data-ubah="{{ route('master.metode-bayar.ubah', $item) }}">
                                                    Edit
                                                </button>

                                                @if ($item->kode !== 'tunai')
                                                    <form action="{{ route('master.metode-bayar.hapus', $item) }}" method="POST"
                                                          data-konfirmasi="Hapus metode {{ $item->nama }}? Transaksi lama tetap terbaca."
                                                          onsubmit="return confirm(this.dataset.konfirmasi)">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="tombol kecil merah">Hapus</button>
                                                    </form>
                                                @endif
                                            </div>
                                        @else
                                            <span class="kecil redup">—</span>
                                        @endif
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
    </div>

    {{-- Popup Tambah/Edit metode pembayaran. --}}
    <div class="modal-latar" id="modal-metode" hidden>
        <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-metode">
            <div class="modal-kepala">
                <h3 id="judul-modal-metode">Tambah Metode Pembayaran</h3>
                <button type="button" class="modal-tutup" id="btn-tutup-metode" aria-label="Tutup">&times;</button>
            </div>

            <form id="form-metode" action="{{ route('master.metode-bayar.simpan') }}" method="POST"
                  enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_method" id="metode-method" value="POST" disabled>

                <div class="bidang">
                    <label for="metode-nama">Nama</label>
                    <input type="text" id="metode-nama" name="nama" required maxlength="50"
                           placeholder="mis. QRIS Bank BRI">
                </div>

                <div class="bidang">
                    <label for="metode-tipe">Metode Bayar</label>
                    <select id="metode-tipe" name="tipe">
                        <option value="tunai">Tunai</option>
                        <option value="qris">QRIS</option>
                    </select>
                </div>

                <div class="bidang" id="bidang-gambar">
                    <label for="metode-gambar">Unggah gambar QRIS</label>

                    <div id="gambar-tersimpan" hidden>
                        <img id="pratinjau-gambar" src="" alt="Gambar QRIS tersimpan" class="pratinjau-metode">
                        <label class="cek-hapus-gambar">
                            <input type="checkbox" id="metode-hapus-gambar" name="hapus_gambar" value="1">
                            Hapus gambar
                        </label>
                    </div>

                    <input type="file" id="metode-gambar" name="gambar" accept="image/*">
                    <div class="bantuan">Gambar QRIS yang dipindai pembeli. Maksimal 2MB. Unggah gambar baru untuk mengganti.</div>
                </div>

                <div class="bidang">
                    <label for="metode-deskripsi">Deskripsi</label>
                    <textarea id="metode-deskripsi" name="deskripsi" maxlength="255" rows="3"
                              placeholder="Keterangan singkat metode ini"></textarea>
                </div>

                <div class="modal-aksi">
                    <button type="button" class="tombol abu" id="btn-batal-metode">Batal</button>
                    <button type="submit" class="tombol">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('skrip')
<script>
(function () {
    'use strict';

    const modal = document.getElementById('modal-metode');
    const form = document.getElementById('form-metode');
    const judul = document.getElementById('judul-modal-metode');
    const inputNama = document.getElementById('metode-nama');
    const inputTipe = document.getElementById('metode-tipe');
    const inputDeskripsi = document.getElementById('metode-deskripsi');
    const inputGambar = document.getElementById('metode-gambar');
    const bidangGambar = document.getElementById('bidang-gambar');
    const metodeMethod = document.getElementById('metode-method');
    const gambarTersimpan = document.getElementById('gambar-tersimpan');
    const pratinjauGambar = document.getElementById('pratinjau-gambar');
    const hapusGambar = document.getElementById('metode-hapus-gambar');

    const urlTambah = @json(route('master.metode-bayar.simpan'));

    if (!modal || !form) {
        return;
    }

    const aturGambar = function () {
        const qris = inputTipe.value === 'qris';
        bidangGambar.hidden = !qris;
        if (!qris) {
            inputGambar.value = '';
            hapusGambar.checked = false;
        }
    };

    // Tampilkan thumbnail gambar tersimpan (mode edit) atau sembunyikan.
    const aturGambarTersimpan = function (url) {
        if (url) {
            pratinjauGambar.src = url;
            gambarTersimpan.hidden = false;
        } else {
            pratinjauGambar.removeAttribute('src');
            gambarTersimpan.hidden = true;
        }
        hapusGambar.checked = false;
    };

    const buka = function (mode) {
        judul.textContent = mode === 'edit'
            ? 'Edit Metode Pembayaran'
            : 'Tambah Metode Pembayaran';
        modal.hidden = false;
        inputNama.focus();
    };

    const tutup = function () {
        modal.hidden = true;
        form.reset();
        inputTipe.value = 'tunai';
        aturGambarTersimpan('');
        aturGambar();
    };

    document.getElementById('btn-tambah-metode').addEventListener('click', function () {
        form.action = urlTambah;
        metodeMethod.disabled = true;
        metodeMethod.value = 'POST';
        inputNama.value = '';
        inputTipe.value = 'tunai';
        inputDeskripsi.value = '';
        aturGambarTersimpan('');
        aturGambar();
        buka('tambah');
    });

    document.querySelectorAll('.btn-edit-metode').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            form.action = tombol.dataset.ubah;
            metodeMethod.disabled = false;
            metodeMethod.value = 'PUT';
            inputNama.value = tombol.dataset.nama || '';
            inputTipe.value = tombol.dataset.tipe || 'tunai';
            inputDeskripsi.value = tombol.dataset.deskripsi || '';
            aturGambarTersimpan(tombol.dataset.gambar || '');
            aturGambar();
            buka('edit');
        });
    });

    document.getElementById('btn-tutup-metode').addEventListener('click', tutup);
    document.getElementById('btn-batal-metode').addEventListener('click', tutup);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) {
            tutup();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) {
            tutup();
        }
    });

    inputTipe.addEventListener('change', aturGambar);

    aturGambar();
})();
</script>
@endpush
