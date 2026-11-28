{{--
    Tabel master data dengan kontrol inline.

    Dipakai oleh Satuan Jual, Satuan Beli, Kategori Pengeluaran, dan
    Kategori Pemasukan supaya keempat laman punya kontrol yang sama:

    - Kolom "No." paling kiri = ID database (stabil walau nama berubah).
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
@endphp

<div class="kartu">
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
               data-hapus="{{ $ruteHapus }}">
            <thead>
                <tr>
                    <th class="kolom-no">No.</th>
                    <th>Nama</th>
                    <th class="kolom-edit">Edit</th>
                    <th class="tengah kolom-hapus">Hapus</th>
                </tr>
            </thead>
            <tbody id="isi-tabel">
                @foreach ($daftar as $item)
                    <tr data-id="{{ $item->id }}">
                        <td class="kolom-no">{{ $item->id }}</td>
                        <td class="kolom-nama">
                            <strong class="teks-nama">{{ $item->nama }}</strong>
                            @if ($pakaiPrive && strtolower($item->nama) === 'prive')
                                <span class="lencana kuning">Prive</span>
                            @endif
                        </td>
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
            || e.target.classList.contains('input-baru')) {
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
        const nilai = e.target.value.trim();

        if (nilai === '') {
            pesan('Nama tidak boleh kosong.', true);
            return;
        }

        kunciBaris(baris);

        try {
            const hasil = await kirim('PUT', ruteUbah.replace('__ID__', id), { nama: nilai });
            baris.querySelector('.teks-nama').textContent = hasil.item.nama;
            e.target.value = hasil.item.nama;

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

            pesan(hasil.message);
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
            const hasil = await kirim('DELETE', ruteHapus.replace('__ID__', id), {});
            baris.remove();
            pesan(hasil.message);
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
        baris.innerHTML =
            '<td class="kolom-no">—</td>' +
            '<td class="kolom-nama">' +
                '<input type="text" class="input-inline input-baru" maxlength="' + maksPanjang + '" ' +
                'placeholder="Nama baru…" aria-label="Nama baru">' +
            '</td>' +
            '<td class="kolom-edit"><span class="kecil redup">tekan Enter untuk menyimpan</span></td>' +
            '<td class="tengah kolom-hapus">' +
                '<button type="button" class="tombol-minus batal-baru" aria-label="Batal" title="Batal">−</button>' +
            '</td>';

        isi.appendChild(baris);
        baris.querySelector('.input-baru').focus();
    });

    isi.addEventListener('keydown', async function (e) {
        if (e.key !== 'Enter' || !e.target.classList.contains('input-baru')) {
            return;
        }

        e.preventDefault();

        const input = e.target;
        const baris = input.closest('tr');
        const nilai = input.value.trim();

        // Auto-repeat Enter di baris baru bisa membuat dua POST; selama
        // baris ini masih terkirim, Enter berikutnya diabaikan.
        if (sedangKirim.has(baris)) {
            return;
        }

        if (nilai === '') {
            pesan('Nama tidak boleh kosong.', true);
            return;
        }

        kunciBaris(baris);

        try {
            const hasil = await kirim('POST', ruteSimpan, { nama: nilai });

            baris.dataset.id = hasil.item.id;
            baris.classList.remove('baris-baru');
            baris.innerHTML =
                '<td class="kolom-no">' + hasil.item.id + '</td>' +
                '<td class="kolom-nama"><strong class="teks-nama"></strong></td>' +
                '<td class="kolom-edit"><input type="text" class="input-inline" maxlength="' + maksPanjang + '" aria-label="Ubah nama"></td>' +
                '<td class="tengah kolom-hapus"><button type="button" class="tombol-minus" aria-label="Hapus" title="Hapus">−</button></td>';

            baris.querySelector('.teks-nama').textContent = hasil.item.nama;
            // Kategori pengeluaran menandai baris "Prive" dengan lencana;
            // baris baru yang baru tersimpan harus ikut menampilkannya.
            if (hasil.item.prive) {
                const lencana = document.createElement('span');
                lencana.className = 'lencana kuning';
                lencana.textContent = 'Prive';
                baris.querySelector('.kolom-nama').appendChild(lencana);
            }
            const inputEdit = baris.querySelector('.input-inline');
            inputEdit.value = hasil.item.nama;
            pesan(hasil.message);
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
