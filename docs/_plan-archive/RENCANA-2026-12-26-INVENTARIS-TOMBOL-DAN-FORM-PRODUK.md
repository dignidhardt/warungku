# RENCANA — Inventaris: cabut tombol Pengeluaran/Pemasukan & form produk satu input per baris

**Status:** SELESAI (26 Des 2026, DEV — belum push, belum deploy Live)
**Lingkungan:** DEV saja (`warungku` lokal, app :8010). Tidak ada deploy ke Live, tidak ada `git push`, tidak ada migrasi/DB.
**Baseline git:** `cf7dcfd` (HEAD). Worktree kotor milik sesi/lain: `M CHANGELOG.md`, `M compose.yaml`, dan beberapa `docs/` untracked — tidak di-stage, tidak disentuh.

## 1. Keputusan pemilik (clarify 26 Des 2026)

| No | Pertanyaan | Keputusan |
|----|-----------|-----------|
| 1 | Daftar urutan menulis "Harga Beli" dua kali; Satuan Jual & Harga Jual tak disebut | Item ke-5 salah ketik → **Harga Jual**. Urutan final: Kode Barang → Kategori → Nama Produk → Supplier → **Harga Jual** → [Satuan Beli + Isi per Kemasan satu baris] → **Satuan Jual** (baris sendiri) → Harga Beli → Stok Awal → Batas Stok Menipis |
| 2 | Posisi Satuan Jual | Baris sendiri tepat SETELAH baris Satuan Beli + Isi per Kemasan, SEBELUM Harga Beli |
| 3 | Berlaku juga di Ubah Produk? | Ya, keduanya (partial `_form` dipakai bersama; di Ubah Produk "Stok Saat Ini" menempati posisi Stok Awal) |
| 4 | Lebar isian baris satu-input | Penuh selebar kartu |

Aturan umum: satu `.baris-form` = satu `.bidang` (satu input) per baris. Satu-satunya pengecualian: baris Satuan Beli + Isi per Kemasan (dua kolom).

## 2. Perubahan A — hapus tombol "Pengeluaran" & "Pemasukan" di laman Inventaris

Berkas: `resources/views/stok/index.blade.php:11-26` (blok `<div class="flex">` di dalam `.judul-halaman`).

Sebelum:
```blade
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
```

Sesudah: kedua cabang role dihapus seluruhnya; sisa:
```blade
        <div class="flex">
            <a href="{{ route('stok.riwayat') }}" class="tombol abu">Riwayat Stok</a>
            <a href="{{ route('pembelian.index') }}" class="tombol abu">Riwayat Pembelian</a>

            @if (auth()->user()->isAdmin())
                <a href="{{ route('stok.create') }}" class="tombol">+ Tambah Produk</a>
            @endif
        </div>
```

- Berlaku untuk SEMUA peran (admin & gudang) — permintaan menyebut tombolnya, bukan peran.
- Sidebar TIDAK diubah: admin tetap punya menu Keuangan → Pemasukan/Pengeluaran (`layouts/app.blade.php:93-94`), gudang tetap punya Pengeluaran (`:106`). Route & controller keuangan tidak disentuh.

## 3. Perubahan B — susunan form produk (Tambah & Ubah)

Berkas: `resources/views/stok/_form.blade.php:8-150` (markup saja; `name`/`id`/atribut validasi/teks bantuan/script barcode otomatis `:158-200` TIDAK berubah).

Urutan grup `.baris-form` final:

| Baris | Isi | Berkas asal (baris lama) |
|-------|-----|--------------------------|
| 1 | Kode Barang | `:31-39` (dari blok 1) |
| 2 | Kategori | `:9-29` |
| 3 | Nama Produk | `:43-47` |
| 4 | Supplier | `:49-68` |
| 5 | Harga Jual | `:118-125` |
| 6 | Satuan Beli + Isi per Kemasan (2 kolom) | `:72-84` + `:102-108` |
| 7 | Satuan Jual | `:86-98` |
| 8 | Harga Beli | `:110-115` |
| 9 | Stok Awal (create) / Stok Saat Ini disabled (edit) | `:127-140` (blok `@if ($produk->exists) … @else … @endif` tetap utuh) |
| 10 | Batas Stok Menipis | `:144-149` |

Tombol Simpan/Batal (`:152-155`) tetap di bawah.

CSS: **tidak diubah.** `.baris-form` (`public/css/warungku.css:400-404`) = `grid-template-columns: repeat(auto-fit, minmax(220px, 1fr))`; dengan satu anak, track kosong `auto-fit` runtuh dan anak mengisi penuh lebar kartu (diverifikasi empiris di gerbang browser). Baris 6 tetap otomatis dua kolom; di ≤720 px (`:2542`) tetap satu kolom. Aturan global ini dipakai juga oleh `warungku/index`, `master/supplier-form`, `pengguna/daftar`, `pengguna/lengkapi` → jangan disentuh.

Teks bantuan/peringatan yang menempel pada field (link "Kelola daftar …", pesan "Belum ada kategori/supplier", placeholder, bantuan isi kemasan) ikut pindah bersama field-nya, tidak diubah redaksinya.

## 4. Berkas yang disentuh

1. `resources/views/stok/index.blade.php` — hapus 2 tombol + cabang role.
2. `resources/views/stok/_form.blade.php` — susun ulang blok `.baris-form`.
3. `tests/Feature/StokTest.php` — relock 2 test + tambah test baru.
4. `CHANGELOG.md` — entri `[Belum Dirilis]` (stage hanya bullet job ini, per skill `changelog-maintenance`).

Tidak ada perubahan controller, route, model, migrasi, atau CSS.

## 5. Test yang di-relock & test baru (`tests/Feature/StokTest.php`)

Relock 1:1 (jangan hapus, jaga jumlah `public function test` = 42 + 2 baru):

- `test_inventaris_menautkan_ke_laman_pengeluaran_dan_pemasukan` (`:682-696`) → ganti maksud: header Inventaris TIDAK memuat tautan Pengeluaran/Pemasukan.
  **Pitfall**: sidebar admin & gudang MASIH memuat `href="route('keuangan.pengeluaran'/'pemasukan')"`, jadi `assertStringNotContainsString` pada seluruh HTML akan gagal palsu. Batasi ke blok header: potong substring mulai `class="judul-halaman"` sampai sebelum `<h2>Stok</h2>` (`stok/index.blade.php:35`), lalu assert di potongan itu: tidak ada `route('keuangan.pengeluaran')`, tidak ada `route('keuangan.pemasukan')`, tidak ada `>Pengeluaran</a>`, tidak ada `>Pemasukan</a>`; dan MASIH ada `route('stok.riwayat')` + `route('pembelian.index')` + `route('stok.create')`.
- `test_gudang_hanya_mendapat_tautan_pengeluaran_di_inventaris` (`:698-711`) → ganti nama/maksud: header Inventaris untuk gudang juga tanpa tautan Pengeluaran/Pemasukan (potongan header yang sama), dan gudang tetap bisa membuka `keuangan.pengeluaran` (200) lewat sidebar/route langsung; `route('stok.create')` tetap tidak ada di HTML gudang.

Test baru:

- `test_form_produk_satu_input_per_baris_dan_urutan_field`: GET `stok.create`, parse HTML dengan `DOMDocument`/`DOMXPath`, untuk tiap `div.baris-form` hitung anak `div.bidang`; harus ada 10 baris `.baris-form` (create: 10 grup), masing-masing 1 `.bidang`, kecuali satu baris berisi 2 `.bidang` yang memuat `#satuan` dan `#isi_kemasan`. Urutan posisi `strpos` id: `barcode` < `kategori_id` < `nama_produk` < `supplier_id` < `harga_jual` < `satuan` < `isi_kemasan` < `satuan_kemasan` < `harga_beli` < `stok` < `stok_minimal`.
- `test_form_ubah_produk_memakai_susunan_sama_dengan_stok_saat_ini`: GET `stok.edit`, urutan `barcode` < … < `harga_beli` < (teks `Stok Saat Ini`, tanpa `name="stok"`) < `stok_minimal`, dan struktur baris sama (tipe baris kemasan 2 bidang, sisanya 1).

Test lain yang dicek tidak terdampak (diverifikasi saat grep): `StokTest:531-553` & `PatchV3Test:194-216` hanya melarang FORM keuangan di Inventaris (tetap benar); `PatchV3Test:75-105` menguji sidebar (tidak diubah); `TransaksiHalamanTest::test_semua_view_dasar_bisa_dirender` merender kedua view (tetap jadi gerbang Blade).

## 6. Gerbang verifikasi (semua di DEV)

1. `git rev-parse --short HEAD` + `git status --short` diambil ulang tepat sebelum dispatch Coder (repo dipakai sesi paralel).
2. Dispatch Coder `quickcode-pipeline` dengan prompt `$SCRATCH/coder-prompt-inventaris-form-produk.txt` (daftar larangan penuh, anchor `file:line` di atas, daftar test relock, acceptance checklist 1:1).
3. Session Utama: `php -l` berkas yang diubah → `docker exec warungku-dev-app php artisan view:cache` lalu `view:clear`.
4. Test terfilter: `StokTest` (isolasi) → `PatchV3Test` → `TransaksiHalamanTest` (bila sesi paralel memakai `warungku_test`, buat DB uji terpisah `warungku_test_inventaris` + GRANT dan jalankan dengan `-e DB_DATABASE=warungku_test_inventaris`).
5. Suite penuh; bandingkan daftar test gagal dengan flake pra-ada (`PengaturanTemaTest` hero-landing; OTP `PenggunaAuthTest` bila kuota habis) — bandingkan nama test, bukan cuma jumlah.
6. Browser dev :8010 (akun pengguna sekali pakai via tinker `AuthController::buatAkun`-style + cookie jar curl → `/pilih` warung), ukur dengan DOM bukan screenshot:
   - `stok.index` (admin & gudang): `innerText` blok `.judul-halaman` tidak memuat kata "Pengeluaran"/"Pemasukan"; tombol Riwayat Stok/Riwayat Pembelian/(+ Tambah Produk admin) ada.
   - `stok.create` & `stok.edit`: tiap field `getBoundingClientRect()` — `top` naik sesuai urutan; `#satuan` dan `#isi_kemasan` satu baris (`top` sama ±2 px); field satu-input lain berbeda baris; lebar input ≈ lebar dalam kartu (penuh); di 390 px semua satu kolom, `scrollWidth == clientWidth`; simpan 1 produk uji via form (kode otomatis kategori tetap jalan) lalu hapus data uji dari DB dev.
7. Hapus pengguna/anggota sekali pakai (verifikasi count 0).
8. Commit hanya berkas job + bullet CHANGELOG (stage hunk sendiri via blob). **Tanpa push, tanpa deploy Live.** Arsipkan rencana ke `docs/_plan-archive/` pada commit penyelesaian.

## 7. Di luar scope

- Deploy Live / rsync ke Maine-S01 / `git push`.
- Perubahan sidebar, route keuangan, popup restok (`#modal-restok`), atau halaman master.
- Perubahan teks label/bantuan field.

## 8. Hasil eksekusi (26 Des 2026, DEV)

- Dikerjakan lewat Coder `nine/coder` (1 ronde utama + 1 ronde fix sempit: impor `DOMDocument`/`DOMXPath`).
- `php -l tests/Feature/StokTest.php` bersih; `view:cache` lalu `view:clear` OK.
- Test: `StokTest` 44/44 (262 assertion); `PatchV3Test`+`TransaksiHalamanTest` 16/16 (170 assertion); suite penuh 524 lulus, 2 gagal = flake pra-ada (`PengaturanTemaTest` hero-landing; `ubah_telepon_lewat_alur_otp` limit OTP di DB uji persisten — lulus saat dijalankan terisolasi).
- Browser dev :8010 (admin + gudang sementara):
  - Header Inventaris: hanya Riwayat Stok, Riwayat Pembelian, (+ Tambah Produk untuk admin); tidak ada Pengeluaran/Pemasukan. Gudang: hanya dua tautan riwayat, sidebar tetap punya Pengeluaran.
  - `stok.create` 1280px: 10 `.baris-form`, tiap baris 1 `.bidang` kecuali baris Satuan Beli+Isi per Kemasan (2 `.bidang`, `top` sama); tiap input satu kolom selebar dalam kartu (961px dari kartu 1007px padding 44px); 390px semua satu kolom, `scrollWidth == clientWidth`.
  - `stok.edit`: susunan sama, "Stok Saat Ini" di antara Harga Beli dan Batas Stok Menipis, tanpa `name="stok"`.
  - Skrip kode barang otomatis jalan (pilih kategori → barcode `KEB-001`).
  - Uji fungsional: simpan "Produk Uji E2E Form" (Stok Awal 3) → flash "berhasil ditambahkan", tercatat di `stok` + `stok_mutasis` + `pembelians` sumber `stok_awal`; lalu semua data uji (stok 17, pembelian 6, mutasi, pengguna 25, users 44, anggota_warung) dihapus — sisa 0.
- Tidak ada perubahan CSS/controller/route/migrasi. Tidak ada push/deploy.
