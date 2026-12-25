# Rencana — Riwayat Pembelian jadi sub-laman Inventaris + tiap tambah stok tercatat sebagai Pembelian + audit relasi laman keuangan

Status: SELESAI — dieksekusi commit `dfd3971` (25 Des 2026); test terkait 119/119, suite penuh 523 lulus (1 gagal pra-ada `PengaturanTemaTest`); E2E browser dev `:8010` admin terverifikasi.
Tanggal: 25 Des 2026
Branch: `Warungku-simplified` — HEAD `ee2c9cd`. Working tree berisi perubahan sesi lain
(`ChatbotController.php`, `ChatbotService.php`, `compose.yaml`, `chatbot/_panel.blade.php`,
`routes/web.php`, `ChatbotTest.php`) — TIDAK disentuh; staging hanya berkas job ini.

Belum ada perubahan kode sama sekali. Dokumen ini hasil telusur kode + baca data live (read-only).

## 1. Keputusan yang sudah dikunci pemilik

1. "Riwayat Pembelian" jadi sub-laman Inventaris; tombol masuknya di sebelah "Riwayat Stok".
2. Tiap tambah stok harus langsung muncul di Riwayat Pembelian — termasuk Tambah Produk dengan
   stok awal (keluhan pemilik: "pas nambahin di Inventaris lewat Tambah Produk, entrinya tidak
   muncul di Riwayat Pembelian dan Pengeluaran").
3. Telusuri laman lain yang berpotensi punya masalah relasi sejenis.

## 2. Bukti lapangan (data live Maine-S01, dibaca 25 Des, hanya SELECT)

- `pembelians=0`, `pembelian_items=0`, `pengeluarans=1` (Gaji Karyawan Rp1.000.000, 25 Des),
  `stok`=3 produk, `stok_mutasis`=10 baris.
- Isi `stok_mutasis`: id1 Produk Live `masuk 20 "Stok awal produk"`; id2–5 penjualan; id6 Taro
  `masuk 10 "Stok awal produk"`; id7 Taro `masuk 10 "Penambahan stok"`; id8 penjualan; id9 Taro
  `masuk 50 "Sumber"`; id10 Apel `masuk 50 "Stok awal produk"`.
- Artinya: 4 penambahan stok nyata milik pemilik (2× stok awal lewat Tambah Produk, 2× lewat
  "+ Stok") semuanya hanya meninggalkan `stok_mutasis`. Tidak satu pun menjadi dokumen Pembelian
  atau baris Pengeluaran. Persis keluhan pemilik.

## 3. Peta relasi sekarang (hasil telusur kode)

| Peristiwa | Riwayat Stok | Riwayat Pembelian | Pengeluaran | Buku Kas | Laba Rugi | Tutup Buku |
|---|---|---|---|---|---|---|
| Penjualan (transaksi aktif) | keluar | – | – | masuk | omzet & HPP | penjualan tunai |
| Retur penjualan | masuk (barang kembali) | – | – | keluar | kurangi omzet; HPP TIDAK dikoreksi (F11) | retur tunai |
| Pembatalan transaksi | masuk kembali | – | – | dikecualikan | – | – |
| "+ Stok" (restok Inventaris) | masuk | **tidak ada** (F1) | – | – | – | – |
| Tambah Produk, stok awal > 0 | masuk "Stok awal produk" | **tidak ada** (F1) | – | – | – | – |
| Sesuaikan stok naik | "penyesuaian" tapil `+` | – | – | – | – | – |
| Sesuaikan stok turun | "penyesuaian" tampil `+` juga (F8) | – | – | – | – | – |
| Pembelian (POST `/pembelian`, tanpa form UI) | masuk | YA | – | keluar | info aset, bukan biaya | tidak dihitung (F5) |
| Pembatalan pembelian | keluar | dokumen DIHAPUS (F10) | – | baris hilang | – | – |
| Pengeluaran manual | – | – | YA | keluar | biaya operasional / prive | operasional & prive |
| Pemasukan manual | – | – | – | **tidak ada** (F6) | – | **tidak dihitung** (F6) |
| Hapus produk | mutasi ikut terhapus (cascade) | item RESTRICT → 500 (F7) | – | – | – | – |

## 4. Temuan (F1–F12), semuanya terverifikasi di kode

**F1 — Dua jalur tambah stok tidak pernah membuat dokumen Pembelian.**
`StokController::tambah` (baris 312–335) → `TransaksiService::tambahStok` hanya menambah
`stok` + `StokMutasi` masuk, tanpa Pembelian, tanpa harga beli (keterangan default
"Penambahan stok"). `StokController::store` (203–224) membuat produk stok 0 lalu
`tambahStok(..., 'Stok awal produk')` (217–219). Satu-satunya pembuat Pembelian,
`PembelianController::store`, tidak punya form di UI (grep `pembelian.store` di
`resources/views` = 0; form dihapus menurut komentar `stok/index.blade.php:30-33` dan
CHANGELOG "Dihapus"). Karena itu laman `/pembelian` praktis mati.
Catatan: `TransaksiService::tambahStok` juga dipakai `DatabaseSeeder.php:196` (data contoh).

**F2 — Popup "+ Stok" tidak punya harga beli dan tanggal.** Modal
`resources/views/stok/index.blade.php:164-210` hanya: jumlah, satuan, keterangan (mode
sesuaikan: stok baru). Tanpa harga, dokumen Pembelian tidak bisa dibuat jujur (total =
qty × harga).

**F3 — Laman Pengeluaran tidak pernah tahu ada pembelian.** `KeuanganController::pengeluaran`
hanya query `Pengeluaran`; master kategori (`SeedMasterWarung::KATEGORI_PENGELUARAN`,
baris 41–49: Transportasi, Gaji Karyawan, Sewa Tempat, Perawatan, Perlengkapan Toko,
Lainnya, Prive) tidak punya "Pembelian". Pembelian hanya muncul di Buku Kas
(`LaporanService::bukuKasRentang`, baris ~199) dan kartu Ringkasan.

**F4 — Tidak ada penjaga dobel hitung.** Laba Rugi sengaja tidak menghitung Pembelian
sebagai biaya (penjelasan `_laba-rugi.blade.php:79-80`; HPP dari harga beli item terjual,
`LaporanService.php:117-127`), tetapi kalau pemilik mencatat kulakan sebagai Pengeluaran
manual, Laba Rugi menghitungnya dua kali (HPP + biaya operasional). Tidak ada peringatan.

**F5 — Tutup Buku tidak menghitung pembelian tunai maupun Pemasukan.** Rumus
`TutupBukuService.php:27` = penjualan tunai − retur tunai − pengeluaran tunai − prive
(baris 48–73). Uang laci yang dipakai kulakan membuat "kas fisik" lebih kecil dari
"kas seharusnya" → selisih palsu. `pembelians` tidak punya kolom metode bayar.

**F6 — Pemasukan berdiri sendiri.** Docblock `KeuanganController::pemasukan` (121–126):
"Sengaja tidak diintegrasikan ke laba rugi/buku kas pada tahap ini."
`LaporanService::bukuKasRentang` hanya memuat Penjualan, Retur, Pembelian, Pengeluaran
(baris 189–215). Pemasukan manual tidak tampak di Buku Kas maupun Tutup Buku.

**F7 — Hapus produk akan 500 begitu ada riwayat pembelian.** FK
`pembelian_items.stok_id` = restrictOnDelete (`database/migrations/2026_10_19_000010_create_pembelians_table.php:25-38`),
`StokController::destroy` (277–285) tanpa penjagaan. Riwayat Stok malah cascade (hilang
diam-diam). Setelah 1B aktif, semua produk yang pernah ditambah stoknya punya riwayat
pembelian → tombol Hapus langsung meledak.

**F8 — Arah penyesuaian stok hilang.** `stok_mutasis.jumlah` unsigned; `sesuaikanStok`
menyimpan `abs(selisih)`. View `stok/riwayat.blade.php:51` menulis
`jenis === 'keluar' ? '−' : '+'` → penyesuaian TURUN (mis. 10 → 6) tampil "+4" kuning.
Arah hanya bisa direka dari `stok_sesudah` baris sebelumnya.

**F9 — Konversi harga beli kemasan salah di `PembelianService::simpan`.**
`qty` item disimpan dalam satuan dasar (lewat `keSatuanDasar`), tetapi `harga_beli` item +
`produk.harga_beli` disimpan harga input kemasan, dan `subtotal = qty input × harga input`.
Contoh "2 karung @10.000, isi 25": item qty=50, harga_beli=10.000, subtotal=20.000 →
qty × harga ≠ subtotal; `produk.harga_beli` jadi 10.000/kg padahal 400/kg → HPP dan nilai
persediaan (dihitung `stok × harga_beli`, `DashboardController.php:41-50`) salah 25×.
Test yang ada (`KeuanganTest::test_pembelian_mengubah_qty_ke_satuan_dasar`, 115–141) hanya
meng-assert stok.

**F10 — Pembatalan pembelian menghapus dokumen.** `PembelianService::batalkan` memanggil
`$pembelian->delete()`, padahal docblock-nya mengklaim jejak dipertahankan. Buku Kas ikut
kehilangan baris; Riwayat Stok menyisakan mutasi keluar "Pembatalan pembelian".

**F11 — Retur tidak mengurangi HPP.** `LaporanService.php:114-127`: omzet dikurangi
`dikembalikan`, tetapi HPP dihitung dari seluruh qty item nota (120–125) → laba kotor
bulan ber-retur selalu lebih kecil dari kenyataan. Barang retur masuk kembali ke stok
(`ReturService.php:124-131`).

**F12 — Tautan basi.** `_ringkasan.blade.php`: kartu Pengeluaran Terbaru "Catat" →
`stok.index` (padahal formnya di laman Pengeluaran, baris 54–58); kartu Pembelian Terbaru
"Kelola" → `keuangan.pengeluaran`, padahal riwayat pembelian di `/pembelian` (78–85).
`home.blade.php:128-131`: tombol "Catat pembelian" → `stok.index` (tidak ada form pembelian
di sana).

## 5. Rencana perubahan — Tahap 1 (inti, sesuai permintaan pemilik)

### 1A. Navigasi: Riwayat Pembelian jadi sub-laman Inventaris

- `resources/views/layouts/app.blade.php`: hapus entri sidebar `Riwayat Pembelian` di blok
  admin (baris ~100) dan gudang (~107); menu `Inventaris` menyala juga untuk `pembelian.*`
  (`routeIs('stok.index') || routeIs('stok.riwayat') || routeIs('pembelian.*')`), supaya
  tetap tepat satu menu aktif.
- `resources/views/stok/index.blade.php`: tombol `Riwayat Pembelian` (`tombol abu`, href
  `route('pembelian.index')`) tepat setelah `Riwayat Stok` (baris 20) — terlihat admin dan
  gudang. Komentar baris 30–33 diperbarui (bukan lagi "dari sidebar").
- `resources/views/pembelian/index.blade.php`: panah kembali
  (`partials.tombol-kembali`, label "Kembali ke Inventaris") di kiri judul, pola sama
  `stok/riwayat`. Judul halaman tetap "Riwayat Pembelian".
- `PembelianController::destroy` → redirect `pembelian.index` (tetap di daftar riwayat).
- Docblock `PembelianController` (baris 14–19) diperbarui: pintu input sekarang "+ Stok" dan
  "+ Tambah Produk" di Inventaris.

### 1B. Satu pintu: semua barang masuk berharga = satu dokumen `Pembelian`

Semua dalam satu transaksi DB; produk dikunci `lockForUpdate`.

1. Migrasi baru `add_sumber_to_pembelians_table`: kolom
   `sumber varchar(20) NOT NULL DEFAULT 'manual'` setelah `supplier`.
   Nilai: `manual` (POST `/pembelian`) | `restok` ("+ Stok") | `stok_awal` (Tambah Produk).
   Tidak ada kolom lain di Tahap 1. `Pembelian::$fillable` ditambah `sumber`.
2. `PembelianService`:
   - Method baru `catatStokMasuk(Stok $produk, int $qtyMasukan, int $hargaBeliMasukan, ?string $satuan, string $tanggal, ?string $keterangan, ?User $oleh, string $sumber): Pembelian`:
     header (`nomorBaru()`, supplier dari `nama_supplier` produk — pola `simpan`), 1 item,
     `stok += qtyDasar`, `harga_beli = hargaDasar`, `StokMutasi` masuk dengan keterangan
     `'Pembelian '.$nomor` (format sama seperti sekarang → test lama tidak pecah; keterangan
     asli tersimpan di header `pembelians.keterangan`).
   - Satu helper privat bersama `simpan` untuk baris item — sekaligus memperbaiki **F9**:
     `qty` = satuan dasar; `harga_beli` = harga per satuan dasar
     (`(int) round($hargaMasukan / $isiKemasan)` bila `satuan` = kemasan);
     `subtotal = $qtyMasukan * $hargaMasukan` (uang yang benar-benar keluar).
   - Docblock `batalkan` disamakan dengan kode (menghapus dokumen) — perilaku tidak diubah
     di Tahap 1 (F10 → Tahap 2).
3. `StokController::store` (Tambah Produk): `DB::transaction` membungkus `Stok::create` +
   bila `stok > 0` → `catatStokMasuk($produk, stok, harga_beli, null, today,
   'Stok awal produk', user, 'stok_awal')`. Stok awal 0 → tidak ada Pembelian.
4. `StokController::tambah` ("+ Stok"): validasi ditambah `harga_beli` (required, integer,
   min:0) dan `tanggal` (nullable, date; default hari ini); panggil `catatStokMasuk(...,
   'restok')`. `TransaksiService::tambahStok` tetap ada (dipakai seeder) tetapi tidak
   dipanggil controller lagi.
5. `StokController::sesuaikan` (opname): TIDAK membuat Pembelian (default D1) — tetap
   `sesuaikanStok`; perbaikan arah (F8) → Tahap 2.
6. Popup `stok/index.blade.php` (modal 164–210, JS 216–321):
   - Bidang baru **Harga Beli** (input rupiah `data-rupiah-bulat` + hidden `harga_beli`),
     prefill dari `data-harga-beli` (atribut baru di tombol `+ Stok`, baris 111–117).
   - Bidang baru **Tanggal** (default hari ini), hanya mode tambah.
   - `aturMode()`: sembunyikan + disable harga & tanggal saat mode `sesuaikan`.
   - Label harga mengikuti dropdown satuan: "Harga Beli per {satuan}".
   - `buka()`: reset lalu isi harga = `dataset.hargaBeli`, tanggal = hari ini.
7. `pembelian/show.blade.php`: baris kecil "Asal: Tambah stok (Inventaris) / Stok awal
   produk / Form pembelian" dari kolom `sumber`.

### 1C. Laman Pengeluaran menampilkan pembelian — opsi A (tanpa baris ganda)

- `KeuanganController::pengeluaran`: tambah query `Pembelian` pada rentang yang sama
  (`pembelianRentang`, dengan `items`), urut `tanggal` lalu `id`.
- `keuangan/pengeluaran.blade.php`: kartu kedua di bawah "Riwayat Pengeluaran" —
  "Pembelian Barang — {{ $labelRentang }}" — kolom Tanggal, No. Pembelian (link
  `pembelian.show`), Pemasok, Keterangan, Total; empty state "Belum ada pembelian pada
  rentang ini."; baca-saja (tanpa Hapus/Batalkan — aksi tetap di `/pembelian`).
- TIDAK menulis baris ke `pengeluarans` → Laba Rugi, Tutup Buku, Buku Kas tidak berubah
  (Buku Kas sudah memuat Pembelian). Dengan begitu F4 tidak terwujud (tidak ada dobel hitung).
- Catatan kecil di bawah form Simpan Pengeluaran: "Pembelian barang dicatat lewat Inventaris
  (+ Stok / + Tambah Produk) — jangan dicatat lagi di sini."

### 1D. Hapus produk aman (konsekuensi 1B — F7)

`StokController::destroy`: sebelum delete, cek
`PembelianItem::where('stok_id', $stok->id)->exists()` → `back()->with('error', "Produk
'…' punya riwayat pembelian; tidak bisa dihapus.")`. Produk tanpa riwayat pembelian tetap
terhapus seperti sekarang. (Alternatif ditolak: melonggarkan FK → riwayat pembelian
kehilangan nama barang.)

### 1E. Tautan basi (F12)

- `_ringkasan.blade.php`: Pengeluaran Terbaru "Catat" → `keuangan.pengeluaran`; Pembelian
  Terbaru "Kelola" → `pembelian.index` ("Catat" tetap → `stok.index`).
- `home.blade.php:128-131`: label "Catat pembelian" → "Tambah stok" (href tetap
  `stok.index`).

## 6. Tahap 2 — temuan audit yang butuh keputusan terpisah (TIDAK dikerjakan kecuali disetujui)

| Temuan | Usulan | Rekomendasi |
|---|---|---|
| F5 Tutup Buku | tambah kolom `pembelians.metode_bayar` ('tunai'/'non_tunai') + field di popup; masukkan "Pembelian tunai" ke rumus kas seharusnya | kerjakan bila pemilik sering kulakan dari uang laci |
| F6 Pemasukan | masukkan Pemasukan ke Buku Kas + Tutup Buku; Laba Rugi tetap tidak | perlu jadwal sendiri (mengubah doktrin "sengaja tidak diintegrasikan") |
| F8 arah opname | simpan selisih bertanda (mis. kolom `selisih` signed) lalu `−`/`+` benar di Riwayat Stok | disarankan, migrasi kecil |
| F10 pembatalan pembelian | soft-cancel (`dibatalkan_pada`) ATAU tetap hapus + docblock benar | minimal docblock (masuk 1B) |
| F11 HPP retur | kurangi HPP sebesar qty retur × harga_beli item | laporan bisa salah di bulan ber-retur |
| F4 pencegahan | peringatan di form Pengeluaran bila memilih kategori Lainnya bernominal besar? | cukup catatan kecil (sudah di 1C) |
| F6b Pemasukan kategori | master `KATEGORI_PEMASUKAN` = 'Penjualan', 'Lainnya', 'Prive' — 'Penjualan' membingungkan karena Pemasukan bukan penjualan | rapikan label di Tahap 2 |

## 7. Test yang disentuh (1:1 — tidak ada test dihapus)

- `tests/Feature/StokTest.php`
  - `test_admin_bisa_menambah_produk_dan_stok_awal_tercatat` (59–90): tambah asersi
    Pembelian `sumber=stok_awal`, item qty 7 / harga 3000 / subtotal 21000, mutasi
    keterangan `'Pembelian '.nomor`.
  - `test_penambahan_stok_menambah_dan_mencatat_mutasi` (191–208): kirim `harga_beli`;
    assert Pembelian `sumber=restok` + item + `produk.harga_beli` terbarui.
  - Test baru (di file yang sama): tanpa `harga_beli` → 422; satuan kemasan → harga per
    satuan dasar benar; sesuaikan naik → tidak membuat Pembelian; Tambah Produk stok 0 →
    tidak membuat Pembelian; hapus produk ber-pembelian → ditolak dengan pesan (bukan 500);
    popup memuat bidang Harga Beli + Tanggal dan tombol `Riwayat Pembelian` di sebelah
    `Riwayat Stok`.
  - `test_inventaris_tidak_lagi_memuat_form_pembelian_pengeluaran_pemasukan` (504–514):
    tetap; komentarnya disesuaikan.
- `tests/Feature/KeuanganTest.php`
  - `test_pembelian_mengubah_qty_ke_satuan_dasar` (115–141): tambah asersi F9 — item
    harga_beli 400, subtotal 20000, `produk.harga_beli` 400.
  - Test baru: laman Pengeluaran memuat kartu "Pembelian Barang" berisi nomor pembelian
    pada rentang + TIDAK menambah baris `pengeluarans`; pembelian tidak menambah
    `biaya_operasional` Laba Rugi.
- `tests/Feature/PatchV3Test.php`
  - baris 87 `'pembelian.index' => 'Riwayat Pembelian'` → `'pembelian.index' => 'Inventaris'`;
  - test Inventaris (sekitar 165–190): asersi diganti → Inventaris memuat
    `route('stok.riwayat')` DAN `route('pembelian.index')`.
- `tests/Feature/PatchFixTest.php`
  - `test_sidebar_gudang_sesuai_hak_akses` (340+): `'Riwayat Pembelian'` pindah dari daftar
    wajib ke daftar terlarang; komentar disesuaikan.

## 8. Verifikasi

1. Migrasi Dev → kolom `pembelians.sumber` ada; `php artisan view:clear && view:cache`.
2. Suite: `StokTest`, `KeuanganTest`, `PatchV3Test`, `PatchFixTest` lalu suite penuh; flake
   pra-ada yang diketahui (PengaturanTemaTest, hero-landing, OTP throttle) dicatat, bukan
   regresi.
3. Browser Dev `:8010` (admin + gudang):
   - Inventaris: tombol `Riwayat Pembelian` di sebelah `Riwayat Stok`; masuk → judul Riwayat
     Pembelian, menu Inventaris menyala (satu-satunya), panah kembali ada.
   - "+ Stok" Taro 3 pcs @10.000 → Riwayat Pembelian menampilkan BLI-… total 30.000; Riwayat
     Stok menampilkan "Pembelian BLI-…"; produk.harga_beli 10.000.
   - Tambah Produk dengan stok awal 5 → muncul di Riwayat Pembelian (`sumber=stok_awal`).
   - Sesuaikan stok → tidak muncul di Riwayat Pembelian.
   - Pengeluaran: kartu "Pembelian Barang" memuat baris tadi; Riwayat Pengeluaran tidak
     bertambah; Laba Rugi: Biaya Operasional tidak berubah.
   - Hapus produk ber-pembelian → pesan penolakan, bukan 500.
4. Data live: hanya SELECT untuk laporan; deploy live setelah izin terpisah.

## 9. Risiko & rollback

- Migrasi hanya 1 kolom dengan default → `migrate:rollback` aman.
- Tidak ada backfill: 4 mutasi lama tidak diubah menjadi Pembelian (default; membuat pembelian
  surut tanpa harga asli = mengarang angka).
- Perubahan terisolasi di view/controller/service; rollback = `git revert` commit job ini.
- Data uji di Dev aman; live belum tersentuh.

## 10. Keputusan yang menunggu pemilik (default diusulkan)

| # | Pertanyaan | Default usulan |
|---|---|---|
| D1 | "Sesuaikan stok" yang naik ikut dicatat sebagai Pembelian? | TIDAK — opname = koreksi hitungan, bukan uang keluar; tetap di Riwayat Stok saja |
| D2 | Popup "+ Stok" tambah field Harga Beli (wajib) + Tanggal? | YA — harga prefill harga beli produk, per satuan yang dipilih; harga beli produk diperbarui seperti perilaku Pembelian sekarang |
| D3 | Tandai asal pembelian (`sumber` manual/restok/stok_awal)? | YA — 1 kolom + label kecil di detail |
| D4 | Laman Pengeluaran: kartu "Pembelian Barang" baca-saja (opsi A) vs baris Pengeluaran tertaut (opsi B)? | A — opsi B membuat Laba Rugi dobel hitung (HPP + biaya) dan butuh kolom+pengecualian di banyak laporan |
| D5 | Tombol Hapus pada produk ber-riwayat pembelian? | DITOLAK dengan pesan jelas |
| D6 | Blokir harga beli yang melebihi harga jual saat restok? | TIDAK — harga beli tetap diperbarui (fakta), perilaku sama seperti sekarang |
| D7 | Temuan Tahap 2 (F5/F6/F8/F10/F11) dikejar sekarang? | TIDAK — terpisah; F7 & F12 sudah masuk Tahap 1 |

Sumber bukti (file:baris) ada di bagian 4; semua angka/hasil di dokumen ini dari pembacaan
kode dan query SELECT, bukan asumsi.
