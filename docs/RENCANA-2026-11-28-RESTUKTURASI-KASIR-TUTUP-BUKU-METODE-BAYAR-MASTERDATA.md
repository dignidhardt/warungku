# RENCANA — Restrukturisasi Kasir, Tutup Buku, Metode Bayar, Master Data (P0–P2)

Tanggal: 2026-11-28 · Pipeline: heavycode (4 sesi berurutan, satu tree) · B0 = `cff640c`
Baseline test: `docker exec -e APP_ENV=testing -e DB_DATABASE=warungku_test -e CACHE_STORE=array warungku-dev-app php artisan test` → **125 passed / 586 assertions / 0 fail**.

## Keputusan pengguna (klarifikasi 28 Nov 2026)
1. WIP tree (tombol Retur riwayat + edit docs) → di-commit terpisah sebelum B0 (`b94dd94`).
2. **Diskon per-produk**, input di container Keranjang.
3. **Kembalian** muncul otomatis saat Tunai; struk tidak lagi redirect otomatis — dibuka dari Riwayat.
4. **iPaymu**: akun sama dengan KSB; slot `IPAYMU_VA` / `IPAYMU_API_KEY` / `IPAYMU_BASE_URL` sudah disiapkan di `.env.docker` (untracked) + `.env.docker.example` — user isi sendiri via nano.
5. **QRIS (Default)**: konfirmasi sukses via **polling status iPaymu** otomatis (localhost tak bisa menerima callback).

## Keputusan default orchestrator (bantah bila tak setuju)
- Klik kode transaksi di Tutup Buku → laman Struk yang sudah ada (`transaksi.struk`).
- Telepon yang panjangnya tidak cocok pola (12 digit `0XXX-XXXX-XXXX` / 13 digit `+62-XXX-XXXX-XXXX`) disimpan apa adanya.
- Metode custom boleh dihapus; Tunai boleh diedit/di-toggle; **QRIS (Default) terkunci penuh** (tanpa edit/toggle/hapus).
- Kolom `metode_bayar` string di `transaksis` dipertahankan untuk data lama; referensi baru tetap string kode (slug unik).
- Container Pembelian Barang dihapus dari Inventaris; input pembelian hilang dari UI (riwayat pembelian tetap).
- `.env.docker` di-untrack (cff640c) agar kredensial tidak pernah masuk git.

## Migrasi skema (4 file baru)
1. `metode_bayars`: +`tipe` (tunai|qris), +`gambar` (path nullable), +`deskripsi` (nullable), +`aktif` (bool default 1), +`is_default` (bool default 0). Pastikan baris **Tunai** (tipe tunai) & **QRIS (Default)** (tipe qris, is_default 1) ada — idempoten, jangan duplikat.
2. `tutup_bukus`: +`alasan_selisih` (string nullable), +`rincian` (JSON nullable — snapshot penjualan tunai/retur/pengeluaran/prive saat disimpan), +`daftar_kode_transaksi` (JSON nullable).
3. `suppliers`: +`email` (nullable). Validasi: bila diisi harus format email **dan** domain `gmail.com`.
4. `stok`: +`satuan_id` (FK satuans, nullable, nullOnDelete) + backfill by nama; +`satuan_kemisan_id` (FK satuan_kemisans, nullable, nullOnDelete) + backfill. Kolom string lama dipertahankan sebagai salinan tampilan (pola `kategori`). Semua kode pembaca beralih ke relasi ID.

## Sesi (berurutan di tree utama; checkpoint B1-1..B1-4)

### S1 — Metode Bayar & iPaymu (P0.3 + mesin QRIS)
- Rombak total laman Metode Bayar: container "Daftar Metode Bayar", tombol "Tambah Metode Pembayaran" kanan atas, card grid (gambar/ikon, nama, deskripsi), **toggle aktif** (aktif = hijau = tampil di Kasir; nonaktif = abu), tombol **Edit** (popup sama dengan Tambah, terisi data). Popup fields: Nama, Metode Bayar (Tunai/QRIS), Unggah gambar QRIS (hanya saat QRIS), Deskripsi. Upload ke disk `public` (`metode-bayar/`).
- Hapus field "Kode Metode Bayar" dari UI (kolom DB dipertahankan utk legacy).
- QRIS (Default): tanpa tombol edit/toggle/hapus, badge "Default", gambar = teks "QRIS". Tunai: gambar ikon uang kertas (CSS/inline SVG).
- `Transaksi::daftarMetode()` hanya mengembalikan metode **aktif**.
- `app/Services/IpaymuService.php` + `config/ipaymu.php`: signature & endpoint **dicermati dari** `~/Documents/koperasisubangberdaya-dev/backend/main/rest_api/ipaymu/{api.php,config.php,create_payment_qris.php,helper.php,README.md}` — buat QRIS (channel qris) + cek status transaksi. Test pakai `Http::fake`; **dilarang hit iPaymu sungguhan**.
- Tabel staging `qris_orders` (id, nomor_draft unique, metode_kode, jumlah, keranjang JSON, ipaymu_ref, qris_url, status pending|paid|gagal|expired, user_id, timestamps) + `QrisController`: `POST /transaksi/qris` (buat draft + order iPaymu, kembalikan qris_url), `GET /transaksi/qris/{draft}/status` (polling; bila paid → buat transaksi via `TransaksiService` **sekali, idempoten**, kembalikan status+struk_url). Jumlah = grand total server-side, tidak bisa dimanipulasi client.
- Scope: `database/migrations/*metode*|*qris*`, `app/Models/{MetodeBayar,QrisOrder}.php`, `app/Services/IpaymuService.php`, `config/ipaymu.php`, `app/Http/Controllers/{MasterDataController,QrisController}.php`, `app/Models/Transaksi.php` (hanya `daftarMetode()`), `resources/views/master/metode-bayar.blade.php`, `routes/web.php`, `public/css/warungku.css`, `tests/Feature/{MasterDataTest,IpaymuTest}.php`, `.env.docker.example`.

### S2 — Kasir & Tutup Buku (P0.1, P0.2)
- Kasir: container **Keranjang** (posisi bekas Tutup Buku) = list produk dibeli: nama, qty, diskon per-item (input), total item (harga×qty−diskon), subtotal. Container **Transaksi** (posisi bekas Keranjang) = Grand Total, **Metode Bayar** (kotak dinamis dari metode aktif: Tunai ikon uang kertas, QRIS teks QRIS, corner halus, left-aligned; metode custom aktif ikut muncul), **Uang Diterima** (terkunci abu; hanya aktif saat Tunai), **Kembalian** muncul otomatis saat Tunai, tombol **Simpan**. Hapus teks "Pilih produk, masukkan jumlah, lalu simpan transaksi."
- Tombol gerbang **"Tutup Buku"** di kanan-atas samping "Riwayat Transaksi", warna sama dengan header → laman baru `GET /tutup-buku`.
- QRIS Default: Simpan → `POST /transaksi/qris` → popup QRIS dari gateway + polling otomatis; sukses → tutup popup + notifikasi sukses (struk via Riwayat). QRIS custom: popup gambar metode + tombol **Batal**/**Berhasil**; hanya "Berhasil" yang menyimpan.
- `TransaksiService::simpanPenjualan`: menerima diskon per item (validasi ≤ subtotal item), grand total = subtotal − Σ diskon. Bayar tunai ≥ grand total.
- Laman Tutup Buku: container center-aligned, judul "Tutup Buku {Hari, DD Bulan YYYY}", ukuran = patokan standarisasi (P1). Tanpa teks rumus. Label "Dari mana angkanya" → **"Rincian"** (Penjualan Tunai, Retur Tunai, Pengeluaran Operasional, Prive — dari `TutupBukuService`). Field **Alasan Selisih** dan **Catatan** terpisah. Simpan → POST existing + snapshot: rincian JSON, daftar kode transaksi hari itu (tiap kode = link ke `transaksi.struk`), kas_fisik, kas_seharusnya, alasan_selisih (**wajib bila selisih ≠ 0**, otomatis kosong bila pas), catatan (boleh kosong).
- Scope: `resources/views/transaksi/index.blade.php`, `resources/views/keuangan/tutup-buku.blade.php` (baru), `app/Http/Controllers/{TransaksiController,KeuanganController}.php`, `app/Services/{TransaksiService,TutupBukuService}.php`, `app/Models/Transaksi.php`, `database/migrations/*tutup_buku*`, `routes/web.php`, `public/css/warungku.css`, `tests/Feature/{TransaksiTest,KeuanganTest}.php`.

### S3 — Satuan, Kategori Keuangan, Pemasok (P0.4, 9, 10, 11)
- "Satuan Kemasan" → **Satuan Jual**; "Satuan Dasar" → **Satuan Beli**; dipisah 2 laman (`/master/satuan-jual`, `/master/satuan-beli`; `/master/satuan` lama → redirect 302; redirect `satuan-kemasan` mengarah ke satuan-jual). Satuan default tiap container dipertahankan.
- Kontrol tabel (dipakai juga oleh Kategori Pengeluaran & Kategori Pemasukan): kolom **No.** (ID) paling kiri, Nama, **Edit** (input inline; Enter menyimpan, mengganti Nama), **Hapus** (tombol kotak merah minus, langsung menghapus tanpa konfirmasi), tambah via tombol **(＋)** di paling bawah list → baris kosong baru → **Enter** menyimpan. **Search bar** membaca nama. Kolom "Aksi" & input-bar atas + tombol "Tambah" dihapus.
- Referensi beralih ke ID: form produk & pembaca lain memakai `satuan_id`/`satuan_kemisan_id` (string lama tetap di-update sebagai salinan tampilan).
- Pemasok: kolom **Email** di antara Nama dan Telepon (validasi gmail-only); tombol "Ubah" dihapus → **tombol pena** di samping tiap nilai (Nama, Telepon, Email, Alamat); klik pena → nilai jadi input → Enter/blur menyimpan per field (AJAX).
- Scope: `database/migrations/*supplier*|*stok*|*satuan*`, `app/Models/{Satuan,SatuanKemasan,Supplier,Stok}.php`, `app/Http/Controllers/{MasterDataController,SupplierController,StokController,TransaksiController}.php` (bagian terkait), `resources/views/master/{satuan-jual,satuan-beli,kategori-keuangan,supplier,supplier-form}.blade.php`, `resources/views/stok/_form-sederhana.blade.php` + form produk, `routes/web.php`, `public/css/warungku.css`, `tests/Feature/{MasterDataTest,StokTest}.php`.

### S4 — Inventaris, Keuangan, Data Warung, Telepon, Standarisasi (P0.5–8, P1, P2)
- Inventaris: container **Simpan Pengeluaran** pindah ke laman Pengeluaran, **Simpan Pemasukan** ke laman Pemasukan (lebar sama dengan container table di laman itu); container **Pembelian Barang** dihapus total.
- Pemasukan & Pengeluaran: default tabel menampilkan **semua entri**; filter bulan tetap tersedia via query param.
- Riwayat Stok: link dihapus dari sidebar (semua blok peran); akses via tombol "Riwayat Stok" di Inventaris (sudah ada).
- Sidebar: 7 entri (Kategori Produk, Kategori Pengeluaran, Kategori Pemasukan, Satuan Jual, Satuan Beli, Metode Bayar, Pemasok) digabung satu tombol **"Data Warung"** → laman `/master/data-warung` berisi container list-tree tombol ke 7 laman itu.
- **Standarisasi ukuran container** (P1): semua container utama laman Data Warung, Kategori Produk, Kategori Pengeluaran, Kategori Pemasukan, Satuan Beli, Satuan Jual, Metode Bayar, Pemasok mengikuti ukuran container Tutup Buku (S2) dan center-aligned.
- **Telepon** (P2): helper `formatTelepon()` — normalisasi digit; `62…` 13 digit → `+62-XXX-XXXX-XXXX`; `0…` 12 digit → `0XXX-XXXX-XXXX`; panjang lain disimpan apa adanya. Terapkan saat simpan (Pemasok) dan di tampilan.
- Scope: `resources/views/stok/index.blade.php`, `resources/views/keuangan/{pengeluaran,pemasukan}.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/master/data-warung.blade.php` (baru), `app/Http/Controllers/{KeuanganController,SupplierController,StokController}.php` (bagian terkait), helper telepon (`app/Support/helpers.php` + composer autoload files), `routes/web.php`, `public/css/warungku.css`, `tests/Feature/{StokTest,KeuanganTest,MasterDataTest}.php`.

## Gerbang
- Test suite penuh per checkpoint (orchestrator jalankan sendiri, regression-aware vs baseline 125/586).
- Reviewer per checkpoint: patch `B1-(N-1) → B1-N` + status sesi sebelumnya; patch QA penuh `B0 → I1`.
- QA final `MISMATCH_VERDICT`. Lalu E2E browser (login `identifier`, kasir, tutup buku, metode bayar) + laporan.

## Priority 3 — dijawab sebagai SARAN (bukan kode) oleh orchestrator di akhir: popup Gmail (API Gmail/URL mailto), OTP WhatsApp saat daftar (belum ada laman daftar), AI Assistant per-pengguna.
