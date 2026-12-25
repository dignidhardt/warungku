@extends('layouts.app')

@section('judul', 'Inventaris')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Inventaris</h2>
        </div>

        <div class="flex">
            @if (auth()->user()->isAdmin())
                <a href="{{ route('keuangan.pengeluaran') }}" class="tombol kecil abu">Pengeluaran</a>
                <a href="{{ route('keuangan.pemasukan') }}" class="tombol kecil abu">Pemasukan</a>
            @elseif (auth()->user()->isGudang())
                {{-- Gudang hanya berhak atas pengeluaran; pemasukan khusus admin. --}}
                <a href="{{ route('keuangan.pengeluaran') }}" class="tombol kecil abu">Pengeluaran</a>
            @endif

            <a href="{{ route('stok.riwayat') }}" class="tombol abu">Riwayat Stok</a>
            <a href="{{ route('pembelian.index') }}" class="tombol abu">Riwayat Pembelian</a>

            @if (auth()->user()->isAdmin())
                <a href="{{ route('stok.create') }}" class="tombol">+ Tambah Produk</a>
            @endif
        </div>
    </div>

    @include('partials.pesan-global')

    {{-- Satu container: daftar stok sekaligus pintu restok (tambah/sesuaikan).
         "+ Stok" dan Tambah Produk dengan stok awal mencatat dokumen
         Pembelian; riwayatnya dibuka lewat tombol Riwayat Pembelian di header. --}}
    <div class="kartu">
        <h2>Stok</h2>

        <div class="baris-statistik">
            <div class="statistik merah">
                <div class="label">Stok Habis</div>
                <div class="nilai">{{ $totalHabis }} <span class="satuan">produk</span></div>
            </div>
            <div class="statistik kuning">
                <div class="label">Stok Menipis</div>
                <div class="nilai">{{ $totalMenipis }} <span class="satuan">produk</span></div>
            </div>
        </div>

        <form action="{{ route('stok.index') }}" method="GET" class="baris-filter filter-produk" style="margin-bottom:18px;">
            <div class="bidang bidang-cari">
                <label for="cari">Cari produk</label>
                <input type="text" id="cari" name="cari" value="{{ $keyword }}"
                       placeholder="Nama, barcode, atau kategori...">
            </div>

            <div class="bidang bidang-status">
                <label for="status">Status stok</label>
                <select id="status" name="status">
                    <option value="">Semua</option>
                    <option value="menipis" @selected($status === 'menipis')>Menipis</option>
                    <option value="habis" @selected($status === 'habis')>Habis</option>
                </select>
            </div>

            <button type="submit" class="tombol-ikon" aria-label="Cari" title="Cari">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
                    <path d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                </svg>
            </button>

            @if ($keyword !== '' || $status)
                <a href="{{ route('stok.index') }}" class="tombol abu">Reset</a>
            @endif
        </form>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Barcode</th>
                        <th>Nama Produk</th>
                        <th>Kategori</th>
                        <th class="angka">Harga Beli</th>
                        <th class="angka">Harga Jual</th>
                        <th class="tengah">Stok</th>
                        <th class="tengah">Status</th>
                        <th class="tengah">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($produk as $item)
                        <tr>
                            <td class="kecil">{{ $item->barcode }}</td>
                            <td>
                                <strong>{{ $item->nama_produk }}</strong>
                            </td>
                            <td>{{ $item->kategori }}</td>
                            <td class="angka">{{ uang($item->harga_beli) }}</td>
                            <td class="angka">{{ uang($item->harga_jual) }}</td>
                            <td class="tengah"><strong>{{ $item->stok }}</strong></td>
                            <td class="tengah">
                                @php
                                    $warna = ['aman' => 'hijau', 'menipis' => 'kuning', 'habis' => 'merah'][$item->status_stok];
                                @endphp
                                <span class="lencana {{ $warna }}">{{ $item->status_stok }}</span>
                            </td>
                            <td class="tengah">
                                <div class="flex" style="justify-content:center; flex-wrap:wrap;">
                                    <a href="{{ route('stok.show', $item) }}" class="tombol kecil abu">Detail</a>

                                    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
                                        <button type="button" class="tombol kecil btn-restok"
                                                data-mode="tambah"
                                                data-url="{{ route('stok.tambah', $item) }}"
                                                data-nama="{{ $item->nama_produk }}"
                                                data-produk="{{ $item->id }}"
                                                data-harga-beli="{{ $item->harga_beli }}">
                                            + Stok
                                        </button>

                                        <button type="button" class="tombol kecil abu btn-restok"
                                                data-mode="sesuaikan"
                                                data-url="{{ route('stok.sesuaikan', $item) }}"
                                                data-nama="{{ $item->nama_produk }}">
                                            Sesuaikan
                                        </button>
                                    @endif

                                    @if (auth()->user()->isAdmin())
                                        <a href="{{ route('stok.edit', $item) }}" class="tombol kecil">Ubah</a>

                                        <form action="{{ route('stok.destroy', $item) }}" method="POST"
                                              data-konfirmasi="Hapus produk {{ $item->nama_produk }}? Riwayat stoknya ikut terhapus."
                                              onsubmit="return confirm(this.dataset.konfirmasi)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol kecil merah">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="kosong">
                                Tidak ada produk yang cocok.
                                @if (auth()->user()->isAdmin())
                                    <a href="{{ route('stok.create') }}">Tambah produk baru</a>.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="paginasi">
            <span>Menampilkan {{ $produk->firstItem() ?? 0 }}–{{ $produk->lastItem() ?? 0 }} dari {{ $produk->total() }} produk</span>
            <div class="tautan">{{ $produk->links('pagination::warungku') }}</div>
        </div>
    </div>

    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
        {{-- Popup restok: satu form dipakai untuk dua mode (tambah stok /
             sesuaikan stok). Aksi & field yang tampil diatur JavaScript. --}}
        <div class="modal-latar" id="modal-restok" hidden>
            <div class="modal-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-modal-restok">
                <div class="modal-kepala">
                    <h3 id="judul-modal-restok">Tambah Stok</h3>
                    <button type="button" class="modal-tutup" id="btn-tutup-restok" aria-label="Tutup">&times;</button>
                </div>

                <form id="form-restok" action="" method="POST">
                    @csrf

                    <p class="kecil redup" id="restok-nama" style="margin-bottom:12px;"></p>

                    <div class="bidang" id="bidang-jumlah">
                        <label for="restok-jumlah">Jumlah Masuk</label>
                        <input type="number" id="restok-jumlah" name="jumlah" min="1">
                    </div>

                    <div class="bidang" id="bidang-satuan">
                        <label for="restok-satuan">Satuan</label>
                        <select id="restok-satuan" name="satuan">
                            {{-- Opsi diisi JavaScript sesuai produk yang dipilih:
                                 satuan dasar selalu ada, satuan jual (kemasan)
                                 ditambahkan bila produk punya isi kemasan. --}}
                        </select>
                        <div class="bantuan" id="restok-satuan-bantuan">
                            Pilih satuan jual untuk memasukkan jumlah dalam kemasan
                            (mis. 2 karung) — sistem mengubahnya ke satuan dasar.
                        </div>
                    </div>

                    <div class="bidang" id="bidang-harga-beli">
                        <label for="restok-harga-beli">Harga Beli per <span id="restok-satuan-harga">satuan</span> (Rp)</label>
                        <input type="text" id="restok-harga-beli" inputmode="numeric" autocomplete="off"
                               data-rupiah-bulat data-rupiah-asli="harga_beli">
                        <input type="hidden" name="harga_beli" data-rupiah-tujuan="harga_beli">
                    </div>

                    <div class="bidang" id="bidang-tanggal">
                        <label for="restok-tanggal">Tanggal</label>
                        @include('partials.input-tanggal', ['id' => 'restok-tanggal', 'name' => 'tanggal', 'value' => now()->toDateString(), 'required' => false])
                    </div>

                    <div class="bidang" id="bidang-stok-baru">
                        <label for="restok-stok-baru">Stok Baru</label>
                        <input type="number" id="restok-stok-baru" name="stok_baru" min="0">
                    </div>

                    <div class="bidang">
                        <label for="restok-keterangan">Keterangan</label>
                        <input type="text" id="restok-keterangan" name="keterangan" maxlength="255"
                               placeholder="mis. Kiriman supplier / rusak 2 pcs">
                    </div>

                    <div class="modal-aksi">
                        <button type="button" class="tombol abu" id="btn-batal-restok">Batal</button>
                        <button type="submit" class="tombol">Simpan</button>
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

    const modal = document.getElementById('modal-restok');
    const form = document.getElementById('form-restok');

    if (!modal || !form) {
        return;
    }

    const pilihanSatuan = @json($pilihanSatuan ?? []);

    const judul = document.getElementById('judul-modal-restok');
    const teksNama = document.getElementById('restok-nama');
    const bidangJumlah = document.getElementById('bidang-jumlah');
    const bidangSatuan = document.getElementById('bidang-satuan');
    const bidangHarga = document.getElementById('bidang-harga-beli');
    const bidangTanggal = document.getElementById('bidang-tanggal');
    const bidangStokBaru = document.getElementById('bidang-stok-baru');
    const inputJumlah = document.getElementById('restok-jumlah');
    const pilihSatuan = document.getElementById('restok-satuan');
    const inputHarga = document.getElementById('restok-harga-beli');
    const hiddenHarga = form.querySelector('[data-rupiah-tujuan="harga_beli"]');
    const teksSatuanHarga = document.getElementById('restok-satuan-harga');
    const inputTanggal = document.getElementById('restok-tanggal');
    const inputStokBaru = document.getElementById('restok-stok-baru');
    const inputKeterangan = document.getElementById('restok-keterangan');

    function perbaruiLabelHarga() {
        teksSatuanHarga.textContent = pilihSatuan.value || 'satuan';
    }

    pilihSatuan.addEventListener('change', perbaruiLabelHarga);

    // Isi pilihan satuan sesuai produk: satuan dasar, lalu satuan jual bila
    // produk punya kemasan. Hanya mengisi <option>; tampil/tidaknya field
    // diatur `aturMode()` supaya mode "sesuaikan" tidak ikut menampilkannya.
    function isiSatuan(idProduk) {
        pilihSatuan.innerHTML = '';

        const daftar = pilihanSatuan[idProduk] || [];

        daftar.forEach(function (satuan) {
            const opsi = document.createElement('option');
            opsi.value = satuan.nama;
            opsi.textContent = satuan.nama + (satuan.keterangan ? ' (' + satuan.keterangan + ')' : '');
            pilihSatuan.appendChild(opsi);
        });
    }

    function aturMode(mode) {
        const tambah = mode === 'tambah';

        judul.textContent = tambah ? 'Tambah Stok' : 'Sesuaikan Stok';
        bidangJumlah.hidden = !tambah;
        // Satuan hanya relevan saat menambah (konversi kemasan -> dasar);
        // penyesuaian memakai angka akhir satuan dasar.
        bidangSatuan.hidden = !tambah;
        bidangHarga.hidden = !tambah;
        bidangTanggal.hidden = !tambah;
        bidangStokBaru.hidden = tambah;

        inputJumlah.disabled = !tambah;
        inputJumlah.required = tambah;
        inputStokBaru.disabled = tambah;
        inputStokBaru.required = !tambah;
        pilihSatuan.disabled = !tambah;
        inputHarga.disabled = !tambah;
        inputHarga.required = tambah;
        hiddenHarga.disabled = !tambah;
        inputTanggal.disabled = !tambah;
        perbaruiLabelHarga();

        // Tambah: keterangan opsional. Sesuaikan: keterangan wajib (alasan).
        inputKeterangan.required = !tambah;
        inputKeterangan.placeholder = tambah
            ? 'mis. Kiriman supplier'
            : 'Wajib: alasan penyesuaian';
    }

    function buka(tombol) {
        const mode = tombol.dataset.mode || 'tambah';

        form.action = tombol.dataset.url;
        teksNama.textContent = 'Produk: ' + (tombol.dataset.nama || '');
        inputJumlah.value = '';
        inputStokBaru.value = '';
        inputKeterangan.value = '';
        inputHarga.value = tombol.dataset.hargaBeli ? String(tombol.dataset.hargaBeli) : '';
        inputHarga.dispatchEvent(new Event('input'));

        // Isi dulu pilihannya, baru tentukan mode: `aturMode()` yang terakhir
        // memutuskan field satuan tampil atau tidak.
        isiSatuan(tombol.dataset.produk);
        perbaruiLabelHarga();
        aturMode(mode);

        modal.hidden = false;
        (mode === 'tambah' ? inputJumlah : inputStokBaru).focus();
    }

    function tutup() {
        modal.hidden = true;
        form.reset();
    }

    document.querySelectorAll('.btn-restok').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            buka(tombol);
        });
    });

    document.getElementById('btn-tutup-restok').addEventListener('click', tutup);
    document.getElementById('btn-batal-restok').addEventListener('click', tutup);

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
})();
</script>
@endpush
