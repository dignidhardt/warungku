{{--
    Tabel master data dengan kontrol inline.

    Dipakai oleh Satuan Jual, Satuan Beli, Kategori Pengeluaran, dan
    Kategori Pemasukan supaya keempat laman punya kontrol yang sama:

    - Kolom "No." paling kiri = nomor urut tampil pada halaman ini.
    - Kolom "Nama" = nilai sekarang.
    - Kolom "Edit" = input inline berisi nilai sekarang; Enter menyimpan
      (AJAX) dan langsung mengganti nama.
    - Kolom "Hapus" = tombol kotak merah minus (−); diklik langsung
      menghapus, tanpa dialog konfirmasi.
    - Tombol (＋) di paling bawah daftar menambah baris kosong; baris itu
      tersimpan sebagai data baru setelah Enter ditekan (AJAX).

    Variabel yang harus dikirim pemanggil:
    - $daftar      : paginator model (butuh properti id & nama)
    - $cari        : kata kunci pencarian (server-side, membaca nama)
    - $ruteSimpan  : URL POST tambah
    - $ruteUbah    : template URL PUT, berisi "__ID__"
    - $ruteHapus   : template URL DELETE, berisi "__ID__"
    - $judul       : judul tabel, mis. "Satuan Jual"
    - $pakaiPrive  : (opsional) tandai baris "Prive" pada kategori pengeluaran
--}}
@php
    $pakaiPrive = $pakaiPrive ?? false;
    $pakaiKode = $pakaiKode ?? false;
    $pakaiProduk = $pakaiProduk ?? false;
@endphp

<div class="kartu kartu-bertabs">
    <h2 class="tab-judul-laman">{{ $judulLaman ?? $judul }}</h2>
    <h3>Daftar {{ $judul }}</h3>

    <form action="{{ url()->current() }}" method="GET" class="baris-filter baris-cari">
        <div class="bidang cari">
            <label for="cari-master" class="sr-only">Cari {{ $judul }}</label>
            <input type="search" id="cari-master" name="cari" value="{{ $cari }}"
                   placeholder="Cari nama {{ strtolower($judul) }}…">
        </div>
        @if ($cari !== '')
            <a href="{{ url()->current() }}" class="tombol abu kecil">Reset</a>
        @endif
    </form>

    <div class="pesan-notif" id="notif-master" role="status" aria-live="polite" hidden></div>

    <div class="tabel-bungkus">
        <table class="tabel tabel-inline" id="tabel-inline"
               data-simpan="{{ $ruteSimpan }}"
               data-ubah="{{ $ruteUbah }}"
               data-hapus="{{ $ruteHapus }}"
               data-pakai-kode="{{ $pakaiKode ? '1' : '0' }}"
               data-pakai-produk="{{ $pakaiProduk ? '1' : '0' }}">
            <thead>
                <tr>
                    <th class="kolom-no">No.</th>
                    <th>Nama</th>
                    @if ($pakaiKode)
                        <th class="kolom-kode">Kode Barang</th>
                    @endif
                    @if ($pakaiProduk)
                        <th class="tengah kolom-produk">Produk</th>
                    @endif
                    <th class="kolom-edit">Edit</th>
                    <th class="tengah kolom-hapus">Hapus</th>
                </tr>
            </thead>
            <tbody id="isi-tabel" data-awal-nomor="{{ ($daftar->firstItem() ?? 1) - 1 }}">
                @foreach ($daftar as $item)
                    <tr data-id="{{ $item->id }}">
                        <td class="kolom-no">{{ ($daftar->firstItem() ?? 1) + $loop->index }}</td>
                        <td class="kolom-nama">
                            <strong class="teks-nama">{{ $item->nama }}</strong>
                            @if ($pakaiPrive && strtolower($item->nama) === 'prive')
                                <span class="lencana kuning">Prive</span>
                            @endif
                        </td>
                        @if ($pakaiKode)
                            <td class="kolom-kode">
                                <input type="text" class="input-inline input-kode" value="{{ $item->kode_barang }}"
                                       maxlength="3" placeholder="Otomatis" pattern="[A-Za-z0-9]{3}"
                                       aria-label="Kode barang {{ $item->nama }}">
                            </td>
                        @endif
                        @if ($pakaiProduk)
                            <td class="tengah kolom-produk">{{ $item->produk_count ?? 0 }}</td>
                        @endif
                        <td class="kolom-edit">
                            <input type="text" class="input-inline" value="{{ $item->nama }}"
                                   maxlength="50" aria-label="Ubah nama {{ $item->nama }}">
                        </td>
                        <td class="tengah kolom-hapus">
                            <button type="button" class="tombol-minus" aria-label="Hapus {{ $item->nama }}"
                                    title="Hapus">−</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="baris-tambah">
        <button type="button" class="tombol-tambah-baris" id="tambah-baris"
                aria-label="Tambah {{ strtolower($judul) }} baru" title="Tambah">＋</button>
    </div>

    @if ($daftar->hasPages())
        <div class="paginasi">
            <span>Menampilkan {{ $daftar->firstItem() ?? 0 }}–{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} {{ strtolower($judul) }}</span>
            <div class="tautan">{{ $daftar->links('pagination::warungku') }}</div>
        </div>
    @endif
</div>

@push('skrip')
<script>
(function () {
    'use strict';

    const tabel = document.getElementById('tabel-inline');
    if (!tabel) {
        return;
    }

    const isi = document.getElementById('isi-tabel');
    const tombolTambah = document.getElementById('tambah-baris');
    const kotakNotif = document.getElementById('notif-master');
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const ruteSimpan = tabel.dataset.simpan;
    const ruteUbah = tabel.dataset.ubah;
    const ruteHapus = tabel.dataset.hapus;
    const pakaiKode = tabel.dataset.pakaiKode === '1';
    const pakaiProduk = tabel.dataset.pakaiProduk === '1';
    const maksPanjang = 50;

    let timerNotif = null;

    /* Baris yang sedang menyimpan/menghapus. Dipakai supaya Enter
       berulang (auto-repeat) atau klik minus berkali-kali tidak
       mengirim request dobel: satu baris hanya boleh punya satu
       permintaan berjalan pada satu waktu. */
    const sedangKirim = new WeakSet();

    function kunciBaris(baris) {
        sedangKirim.add(baris);
        baris.querySelectorAll('input, button').forEach(function (el) {
            el.disabled = true;
        });
    }

    function bukaBaris(baris) {
        sedangKirim.delete(baris);
        baris.querySelectorAll('input, button').forEach(function (el) {
            el.disabled = false;
        });
    }

    /* Disable sempat memblur input; kembalikan fokus ke input baris itu
       (kolom Edit, atau input baris baru) supaya pengguna bisa langsung
       mengetik lagi. Tidak melakukan apa-apa bila baris sudah dilepas. */
    function fokusBaris(baris) {
        if (!baris.isConnected) {
            return;
        }

        const input = baris.querySelector('.kolom-edit .input-inline')
            || baris.querySelector('.input-baru');

        if (input) {
            input.focus();
        }
    }

    /* Nilai yang dikirim untuk satu baris: nama + (opsional) kode barang. */
    function ambilNilai(baris) {
        const inputNama = baris.querySelector('.kolom-edit .input-inline')
            || baris.querySelector('.kolom-nama .input-baru');
        const data = { nama: inputNama ? inputNama.value.trim() : '' };

        if (pakaiKode) {
            const inputKode = baris.querySelector('.kolom-kode .input-kode');
            data.kode_barang = inputKode ? inputKode.value.trim() : '';
        }

        return data;
    }

    /* Pasang isi kolom kode pada baris yang sudah tersimpan. */
    function tulisSelBaris(baris, item) {
        baris.querySelector('.teks-nama').textContent = item.nama;
        const inputNama = baris.querySelector('.kolom-edit .input-inline');
        if (inputNama) {
            inputNama.value = item.nama;
        }
        if (pakaiKode) {
            const inputKode = baris.querySelector('.kolom-kode .input-kode');
            if (inputKode && item.kode_barang) {
                inputKode.value = item.kode_barang;
            }
        }
    }

    /* Tulis ulang kolom "No." dengan nomor urut 1..n ditambah basis
       halaman (`data-awal-nomor`). Baris kosong (＋) dilewati. */
    function renumber() {
        const awal = parseInt(isi.dataset.awalNomor || '0', 10) || 0;
        let nomor = awal;

        isi.querySelectorAll('tr').forEach(function (baris) {
            if (baris.classList.contains('baris-baru')) {
                return;
            }

            const sel = baris.querySelector('.kolom-no');
            if (!sel) {
                return;
            }

            nomor += 1;
            sel.textContent = nomor;
        });
    }

    function pesan(teks, galat) {
        if (!kotakNotif) {
            return;
        }

        kotakNotif.textContent = teks;
        kotakNotif.classList.toggle('galat', !!galat);
        kotakNotif.hidden = false;

        clearTimeout(timerNotif);
        timerNotif = setTimeout(function () {
            kotakNotif.hidden = true;
        }, 3500);
    }

    async function kirim(method, url, data) {
        const jawab = await fetch(url, {
            method: method,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(data)
        });

        let body = {};
        try {
            body = await jawab.json();
        } catch (e) {
            body = {};
        }

        if (!jawab.ok) {
            const galat = body.errors ? Object.values(body.errors)[0][0] : (body.message || 'Gagal menyimpan.');
            throw new Error(galat);
        }

        return body;
    }

    /* Enter di input "Edit" menyimpan nama baru untuk baris itu.
       Baris baru (＋) ditangani listener terpisah di bawah, jadi di sini
       input ber-class `input-baru` sengaja dilewati. */
    isi.addEventListener('keydown', async function (e) {
        if (e.key !== 'Enter' || !e.target.classList.contains('input-inline')
            || e.target.closest('.baris-baru')) {
            return;
        }

        e.preventDefault();

        const baris = e.target.closest('tr');

        // Satu baris = satu permintaan. Auto-repeat/Enter dobel diabaikan
        // selama permintaan sebelumnya belum selesai.
        if (sedangKirim.has(baris)) {
            return;
        }

        const id = baris.dataset.id;
        const nilai = ambilNilai(baris);

        if (nilai.nama === '') {
            pesan('Nama tidak boleh kosong.', true);
            return;
        }

        kunciBaris(baris);

        try {
            const hasil = await kirim('PUT', ruteUbah.replace('__ID__', id), nilai);
            tulisSelBaris(baris, hasil.item);

            // Lencana "Prive" mengikuti nama: hilang saat diganti, muncul
            // saat nama baru adalah "Prive".
            const selNama = baris.querySelector('.kolom-nama');
            const lencanaLama = selNama.querySelector('.lencana');
            if (lencanaLama) {
                lencanaLama.remove();
            }
            if (hasil.item.prive) {
                const lencana = document.createElement('span');
                lencana.className = 'lencana kuning';
                lencana.textContent = 'Prive';
                selNama.appendChild(lencana);
            }

            renumber();
        } catch (galat) {
            pesan(galat.message, true);
        } finally {
            bukaBaris(baris);
            fokusBaris(baris);
        }
    });

    /* Klik minus langsung menghapus tanpa konfirmasi. */
    isi.addEventListener('click', async function (e) {
        if (!e.target.classList.contains('tombol-minus')) {
            return;
        }

        const baris = e.target.closest('tr');

        if (e.target.classList.contains('batal-baru')) {
            baris.remove();
            return;
        }

        // Cegah DELETE dobel: klik kedua diabaikan selama request pertama
        // belum selesai.
        if (sedangKirim.has(baris)) {
            return;
        }

        const id = baris.dataset.id;

        kunciBaris(baris);

        try {
            await kirim('DELETE', ruteHapus.replace('__ID__', id), {});
            baris.remove();
            renumber();
        } catch (galat) {
            pesan(galat.message, true);
        } finally {
            bukaBaris(baris);
        }
    });

    /* (＋) menambah baris kosong; Enter di baris itu menyimpan data baru. */
    tombolTambah.addEventListener('click', function () {
        // Hanya satu baris kosong pada satu waktu.
        const lama = document.querySelector('.baris-baru');
        if (lama) {
            lama.querySelector('.input-baru').focus();
            return;
        }

        const baris = document.createElement('tr');
        baris.className = 'baris-baru';

        const selKode = pakaiKode
            ? '<td class="kolom-kode">' +
                '<input type="text" class="input-inline input-kode" maxlength="3" ' +
                'placeholder="AAA" aria-label="Kode barang baru">' +
              '</td>'
            : '';
        const selProduk = pakaiProduk ? '<td class="tengah kolom-produk">—</td>' : '';

        baris.innerHTML =
            '<td class="kolom-no">—</td>' +
            '<td class="kolom-nama">' +
                '<input type="text" class="input-inline input-baru" maxlength="' + maksPanjang + '" ' +
                'placeholder="Nama baru…" aria-label="Nama baru">' +
            '</td>' +
            selKode +
            selProduk +
            '<td class="kolom-edit"><span class="kecil redup">tekan Enter untuk menyimpan</span></td>' +
            '<td class="tengah kolom-hapus">' +
                '<button type="button" class="tombol-minus batal-baru" aria-label="Batal" title="Batal">−</button>' +
            '</td>';

        isi.appendChild(baris);
        baris.querySelector('.input-baru').focus();
    });

    isi.addEventListener('keydown', async function (e) {
        const barisBaru = e.target.closest('.baris-baru');

        if (e.key !== 'Enter' || !barisBaru
            || !(e.target.classList.contains('input-baru') || e.target.classList.contains('input-kode'))) {
            return;
        }

        e.preventDefault();

        const baris = barisBaru;
        const nilai = ambilNilai(baris);

        // Auto-repeat Enter di baris baru bisa membuat dua POST; selama
        // baris ini masih terkirim, Enter berikutnya diabaikan.
        if (sedangKirim.has(baris)) {
            return;
        }

        if (nilai.nama === '') {
            pesan('Nama tidak boleh kosong.', true);
            return;
        }

        kunciBaris(baris);

        try {
            const hasil = await kirim('POST', ruteSimpan, nilai);

            baris.dataset.id = hasil.item.id;
            baris.classList.remove('baris-baru');

            const selKode = pakaiKode
                ? '<td class="kolom-kode"><input type="text" class="input-inline input-kode" maxlength="3" placeholder="Otomatis" pattern="[A-Za-z0-9]{3}" aria-label="Kode barang"></td>'
                : '';
            const selProduk = pakaiProduk ? '<td class="tengah kolom-produk">0</td>' : '';

            baris.innerHTML =
                '<td class="kolom-no"></td>' +
                '<td class="kolom-nama"><strong class="teks-nama"></strong></td>' +
                selKode +
                selProduk +
                '<td class="kolom-edit"><input type="text" class="input-inline" maxlength="' + maksPanjang + '" aria-label="Ubah nama"></td>' +
                '<td class="tengah kolom-hapus"><button type="button" class="tombol-minus" aria-label="Hapus" title="Hapus">−</button></td>';

            tulisSelBaris(baris, hasil.item);
            renumber();
            // Kategori pengeluaran menandai baris "Prive" dengan lencana;
            // baris baru yang baru tersimpan harus ikut menampilkannya.
            if (hasil.item.prive) {
                const lencana = document.createElement('span');
                lencana.className = 'lencana kuning';
                lencana.textContent = 'Prive';
                baris.querySelector('.kolom-nama').appendChild(lencana);
            }
        } catch (galat) {
            pesan(galat.message, true);
        } finally {
            bukaBaris(baris);
            fokusBaris(baris);
        }
    });
})();
</script>
@endpush
