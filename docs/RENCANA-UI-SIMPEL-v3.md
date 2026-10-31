# RENCANA-UI-SIMPEL-v3

**Status: Selesai — Fase 0–5.** Lanjutan v2 dan patch
"alur harian" (kategori keuangan, laman Pemasukan, tutup buku di Kasir,
pembelian di Pengeluaran) yang semuanya akan masuk satu commit patch v3.

Prinsip patch ini: **Keuangan (Pengeluaran/Pemasukan) jadi log murni**;
semua pintu input uang keluar/masuk yang tidak berasal dari kasir pindah ke
**Inventaris**. Laporan tidak kehilangan data apa pun.

## Keputusan pemilik (31 Okt 2026)

1. Form Simpan Pengeluaran pindah ke **container "Pembelian Barang" di
   Inventaris**.
2. Form Simpan Pemasukan pindah ke **Inventaris juga**, di dekat container
   Pembelian Barang.
3. Container "Pembelian Barang" isinya **form pembelian + tombol "Riwayat
   Pembelian"**.
4. WIP patch "alur harian" **tidak di-commit terpisah** — semua (WIP + v3)
   masuk satu commit patch v3.
5. Laman "Riwayat Stok" & "Riwayat Pembelian" **punya entri sidebar** di
   bawah Inventaris (sidebar tetap flat, tidak collapsible).

## Priority 0

### 1. Sidebar (`layouts/app.blade.php`)

- **Rename "Produk & Stok" → "Inventaris"** (blok Administrasi & blok
  Gudang). Judul laman `/stok` ikut: `<title>` dan `<h2>` jadi "Inventaris".
  Teks terkait: pesan laman Kasir ("Tambahkan produk di menu Inventaris"),
  deskripsi peran di form karyawan.
- **Pindah "Kategori Pengeluaran" & "Kategori Pemasukan"** dari blok
  Keuangan ke blok **Administrasi** (flat, sejajar menu lain).
- Susunan baru blok Administrasi (admin):
  Manajemen Karyawan · Inventaris · Riwayat Stok · Riwayat Pembelian ·
  Kategori Produk · Kategori Pengeluaran · Kategori Pemasukan · Satuan ·
  Metode Bayar · Pemasok.
- **Fix highlight dobel** (terverifikasi di browser): penyebabnya
  `routeIs('master.kategori*')` menelan `master.kategori-pengeluaran` dan
  `master.kategori-pemasukan`. Perbaikan: tautan "Kategori Produk" memakai
  pencocokan tepat `routeIs('master.kategori')` saja. Tautan Inventaris
  juga jadi tepat `routeIs('stok.index')` supaya laman Riwayat Stok tidak
  menyala dua menu; laman Riwayat Stok menyala pada entri "Riwayat Stok"
  (`routeIs('stok.riwayat')`), Riwayat Pembelian pada
  `routeIs('pembelian.index')` (rute aktual; lencana juga menyala di laman
  detail pembelian). Aturan: maksimal 1 menu menyala per laman.

### 2. Laman Kasir

- Kolom kiri (Pilih Produk + Keranjang) mengikuti konten, kolom kanan
  (Tutup Buku) statis. Fix: `.kasir-grid` jadi `align-items: stretch` dan
  kartu Tutup Buku meregang mengikuti tinggi kolom kiri (grid stretch,
  kolom kanan tetap sticky).

## Priority 1

### 1. Laman Pemasukan — log-only

- Hapus container "Simpan Pemasukan" dari `keuangan/pemasukan.blade.php`.
  Laman hanya log: Riwayat Pemasukan (filter bulan/tahun + pagination tetap).
- Rute `POST /keuangan/pemasukan` + `KeuanganController::simpanPemasukan`
  dihapus (kode mati). Rute delete log tetap.

### 2. Laman Pengeluaran — log-only

- Hapus container "Simpan Pengeluaran" dan route `POST /keuangan/pengeluaran`
  untuk pengeluaran biasa (form pindah ke Inventaris). Rute delete log tetap.
- Hapus container "Catat Pembelian Barang" (form pembelian) dan "Riwayat
  Pembelian" dari laman Pengeluaran.
- Log Riwayat Pengeluaran tetap, lencana Prive di log tetap.

### 3. Inventaris (`/stok`)

- Tombol **"Riwayat Stok"** di sebelah kiri tombol "+ Tambah Produk" (admin).
- Container **"Riwayat Stok"** pindah dari bawah `/stok` ke laman baru
  `/stok/riwayat` (view `stok/riwayat.blade.php`, `StokController::riwayat`)
  + entri sidebar.
- Grid 50–50: kolom kiri container "Stok", kolom kanan container
  **"Pembelian Barang"** (tumpuk di layar sempit).
- Container "Pembelian Barang" isinya: form pembelian (partial
  `pembelian/_form-pembelian` dipindah dari laman Pengeluaran, dirapikan
  untuk kolom sempit) + tombol **"Riwayat Pembelian"**.
- Di bawah container "Pembelian Barang" (kolom kanan): container
  **"Simpan Pengeluaran"** (form pindah dari laman Pengeluaran) dan
  container **"Simpan Pemasukan"** (form pindah dari laman Pemasukan).
- Laman baru **"Riwayat Pembelian"** (`/pembelian`, view
  `pembelian/index.blade.php` dihidupkan lagi, `PembelianController::index`):
  tabel riwayat pembelian (no. pembelian, tanggal, pemasok, total, detail,
  batalkan) + filter bulan/tahun + entri sidebar.
- Rute store pembelian: `POST /pembelian` (`PembelianController::store`,
  delegasi ke `PembelianService::simpan` yang sudah ada); store
  pengeluaran/pemasukan: `POST /stok/pengeluaran` & `POST /stok/pemasukan`
  delegasi ke `KeuanganController` (logika simpan tidak diubah, hanya
  pintu masuknya).

### 4. Master Data "Metode Bayar"

- Tabel baru `metode_bayars` (id, nama, kode, timestamps) + seeder 4 metode
  bawaan: tunai, qris, transfer, debit (kode lama dipertahankan supaya
  transaksi lama tetap terbaca).
- CRUD di `MasterDataController` + laman `master/metode-bayar.blade.php`.
- Sidebar: entri "Metode Bayar" di blok Administrasi.
- Laman Kasir: dropdown "Metode Bayar" diisi dari tabel (bukan array
  statis `Transaksi::daftarMetode()`). Validasi transaksi jadi dinamis
  (dari kode di DB). Label laporan/struk tetap dari kode.
- Kode metode tidak boleh diubah (hanya nama); transaksi lama tetap terbaca.

### 5. Prive di Kategori Pengeluaran

- Laman Kategori Pengeluaran: checkbox "Prive" di form Tambah dan di baris
  Aksi dihapus. Lencana Prive di tabel hanya tampil di baris bernama
  `prive`.
- Controller memaksa: `adalah_prive = (nama === 'prive')` saat simpan/ubah
  (seed "Prive" tetap satu-satunya kategori prive).

## Verifikasi

- Browser sweep dev :8010 per laman yang berubah; highlight sidebar dicek
  satu per satu; kasir grid dicek di viewport lebar & sempit.
- `make test` dibandingkan dengan baseline sebelum patch.

## Batasan (non-goals)

- Logika akuntansi (laba rugi, buku kas, tutup buku) tidak diubah — hanya
  tata letak, rute, dan pintu input.
- Tidak ada fitur utang/saldo kas awal baru.
