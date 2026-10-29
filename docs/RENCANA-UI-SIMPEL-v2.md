# RENCANA-UI-SIMPEL-v2

**Status: Rencana — belum ada perubahan kode.**

Lanjutan v1 (restyle warna hitam-putih-toska sudah terpasang, commit `f0e2d22`).
V2 menyederhanakan **struktur laman** bagian keuangan dari **5 → 3 laman**,
berdasarkan riwayat diskusi ChatGPT:
`https://chatgpt.com/share/6ae3934b-0bfc-83ec-b275-da7690cf17ad`.
Prinsip: hilangkan duplikasi tampilan, bukan informasi — semua data, riwayat,
fungsi, dan laporan tetap bisa diakses.

## Keputusan pemilik (30 Okt 2026)

1. **3 laman**: Keuangan (tab Ringkasan · Laba Rugi · Buku Kas), Pembelian,
   Pengeluaran. Opsi 2 laman ditolak (mencampur pencatatan pembelian stok
   dengan biaya operasional).
2. Form pembelian baru jadi **modal/panel di laman Pembelian**; detail
   pembelian tetap halaman tersendiri.
3. Laman Keuangan memakai **satu route `/keuangan?tab=…`**; rute lama
   `/keuangan/laba-rugi` dan `/keuangan/buku-kas` **redirect** ke tab
   masing-masing (query `bulan`/`tahun` ikut) — satu filter periode bersama.
4. Lencana abu netral: **sudah dicapai v1** (`.lencana.kuning` di
   `warungku.css` sudah abu) — cukup diverifikasi, tidak ada kerja baru.

## Struktur akhir

Sidebar admin bagian Keuangan jadi 3 tautan:

- **Keuangan** → `/keuangan?tab=ringkasan|laba-rugi|buku-kas`
- **Pembelian** → `/pembelian` (form baru lewat modal)
- **Pengeluaran** → `/keuangan/pengeluaran`

Tata letak tab: kerangka header dengan satu filter bulan–tahun bersama;
tab di-render server-side (berpindah tab tanpa JS). Tab Ringkasan memuat
KPI utama + maksimum 3–5 transaksi terbaru per kategori; rincian penuh tetap
di tab Laba Rugi dan Buku Kas.

## Fase

### Fase 0 — Persiapan

- [ ] Screenshot baseline halaman keuangan ×4 + pembelian ×3 (dev :8010)
      untuk pembanding.
- [ ] Buat partial `pembelian/_form-pembelian.blade.php` dari isi
      `create.blade.php` (pemisahan view, tanpa mengubah isi form).

### Fase 1 — Keuangan 3-tab

- [ ] `KeuanganController::index`: param `tab` (default `ringkasan`),
      data dihitung hanya untuk tab aktif; lempar ke `keuangan.index`
      yang berisi ketiga bagian tab. `LaporanService` tidak diubah.
- [ ] Rute `/keuangan/laba-rugi` dan `/keuangan/buku-kas` → redirect
      `302` ke `/keuangan?tab=…` + query asli.
- [ ] Sidebar: 5 tautan keuangan dipadatkan jadi 3, status `aktif` mengikuti
      `tab` aktif.
- [ ] Tombol "Laba Rugi"/"Buku Kas" lama diganti jadi tab; tab Ringkasan
      tampil KPI (omzet bersih, laba kotor, biaya operasional, laba bersih,
      jumlah nota) + pesan info prive (tetap) + terbaru maksimal 3–5
      (sekarang sudah 5, biarkan).
- [ ] Tab Laba Rugi & Buku Kas: semua laporan asli tetap utuh (perhitungan,
      cetak, catatan prive). Tombol cetak tidak hilang.

### Fase 2 — Pembelian (modal)

- [ ] Tombol "+ Pembelian Baru" membuka elemen `<dialog>`; isinya partial
      dari Fase 0. `route('pembelian.create')` tetap ada sebagai fallback
      (tanpa JS / deep-link) supaya fungsi tetap bisa jalan.
- [ ] Validasi gagal → index dirender ulang dengan `old()` + modal
      **terbuka otomatis** (bila `$errors->any()` atau ada `old('items')`).
- [ ] JS form (baris barang, satuan, supplier otomatis, subtotal) pindah
      tetap di partial; panggilan `Rupiah` dire-init pada isi modal —
      `rupiah.js` sudah punya init per-wadah (`akar`), bukan hanya sekali
      di seluruh dokumen.
- [ ] Detail pembelian (show) tidak berubah, hanya restyle ringan bila perlu.

### Fase 3 — Padatkan Pengeluaran & Ringkasan

- [ ] Pengeluaran (sudah 1 laman form + riwayat): rapikan layout saja
      (form lebih ringkas, tabel riwayat tetap).
- [ ] Perbaiki typo label jenis: "Operasional (bbiaya usaha)" →
      "Operasional (biaya usaha)".
- [ ] Ringkasan: baris tombol "Catat Pengeluaran/Pembelian" diganti tautan
      cepat di panel terkait; tetap ada akses ke Tutup Buku.

### Fase 4 — Verifikasi akuntansi (check, bukan perubahan)

- [ ] Prive mengurangi kas, bukan biaya usaha (sudah benar — pesan info
      di Ringkasan + label di Buku Kas) — konfirmasi masih tampil di tab Baru.
- [ ] HPP diakui di Laba Rugi; pembelian persediaan bukan beban langsung
      (tidak disentuh, cukup konfirmasi).
- [ ] Uang masuk/keluar berlabel arus kas periode, bukan saldo akhir
      (tanpa saldo awal) — pastikan label tidak menyesatkan.
- [ ] Semua pembelian dianggap tunai (tidak ada fitur utang) — Buku Kas
      boleh memuatnya; tak ada perubahan logika.

### Fase 5 — Verifikasi & serah

- [ ] Browser sweep dev :8010 — semua halaman keuangan ×3 tab, pembelian
      (termasuk modal), pengeluaran: cek computed style & overflow
      horizontal, console tanpa error; uji modal di viewport 360px HP.
- [ ] `make test` — bandingkan test hijau/gagal dengan baseline; uji
      keuangan yang memakai rute lama perlu di-update ke rute/redirect baru.
- [ ] `scripts/uji-keuangan.sh` (alur HTTP end-to-end) — sesuaikan url.
- [ ] Commit + entri CHANGELOG (Diubah).
- [ ] Eksekusi kode tetap didelegasikan ke harness Opencode CLI (kebiasaan
      pemilik); verifikasi browser dan test dijalankan sendiri setelahnya.

## Batasan (non-goals)

- Tidak mengubah skema basis data, model, service, maupun business logic.
- Tidak menambah fitur (utang supplier, saldo kas awal, dsb. di luar rencana).
- Laporan penjualan (`/laporan` + export excel/pdf), tutup buku, kasir,
  produk & stok, karyawan, master data — tidak disentuh.
- Tidak menghapus data, laporan, atau fungsi apa pun.

## Risiko yang diawasi

- **JS rupiah di dalam modal** — harga beli, subtotal, dan total harus
  diuji manual; jangan anggap init statis cukup.
- **`old()` validasi di modal** — modal wajib buka otomatis; kalau tidak,
  data isian sebenarnya tidak hilang — modal wajib otomatis terbuka.
- **Test yang tersentuh** — beberapa test keuangan memakai rute lama;
  update keduanya, termasuk uji redirect (302 dengan query terbawa).
- **`withQueryString`** — pagination riwayat pengeluaran harus membawa
  `bulan`/`tahun` (sudah begitu, jaga).
- **Modal di HP (360px)** — tinggi konten melebihi layar harus scrollable.
