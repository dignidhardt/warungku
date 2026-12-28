# Rencana UI Lanjutan 8 Laman — 28 Des 2026

Baseline: branch `Warungku-simplified`, HEAD `f02774d`, dev `:8010`.
Rencana ini ditulis **sebelum** ada perubahan kode. Eksekusi nanti lewat
`quickcode-pipeline` (Coder `nine/coder` via Commandcode/9Router); Tina
(orchestrator) tidak coding langsung. Deploy live tidak termasuk rencana ini —
persetujuan terpisah setelah verifikasi dev.

## Keputusan yang sudah terkunci (klarifikasi 28 Des)

| # | Keputusan |
|---|---|
| Q1 | Empat container Beranda di Ringkasan **mengikuti filter tanggal Ringkasan** (nilai dari `labaRugiRentang(dari, sampai)`; seri grafik harian dari bulan tanggal Dari — perilaku lama `DashboardController`) |
| Q2 | `/laporan` → **404 total**: rute `laporan.index` dihapus, menu sidebar Laporan dicabut. `exportExcel`/`exportPdf` tetap hidup |
| Q3 | Tombol Save to PDF/Excel di Laba Rugi mengunduh **isi laporan penjualan lama** (`LaporanExport` + `laporan.pdf`), memakai rentang `dari`/`sampai` Laba Rugi |
| Q4 | Tab "Semua" Buku Kas = **semua arus kas lama** (`LaporanService::bukuKasRentang`: penjualan, retur, pembelian, pengeluaran manual, prive, pemasukan manual), ditampilkan dalam tabel gaya Pemasukan/Pengeluaran |
| Q5 | Laman Pemasukan & Pengeluaran **dihapus total** (halaman + rute GET + menu). Isinya (tabel + modal tambah) pindah jadi tab di Buku Kas. Route Buku Kas dibuka untuk gudang (pindah dari grup `IsAdmin` ke `IsAdminOrGudang`) supaya gudang tetap bisa mencatat pengeluaran |

## Strategi paralel (anti-konflik, waktu sesingkat mungkin)

Penyebab konflik klasik di repo ini adalah 5 berkas bersama: `routes/web.php`,
`resources/views/layouts/app.blade.php`, `public/css/warungku.css`,
`app/Http/Controllers/KeuanganController.php`, dan file test. Karena itu:

- Worker W1–W6 mengerjakan **berkas yang disjoint** dan dilarang menyentuh
  berkas bersama, dilarang `git add/commit`, dilarang menjalankan test DB
  (tabrakan database test bila paralel), dilarang migrasi/docker.
- Berkas bersama hanya diubah **integrator (Tina)** setelah worker selesai,
  dengan diff presisi yang sudah ditulis di bagian "Pekerjaan integrator".
- Kontrak data antar-worker ditulis eksplisit di rencana ini (nama variabel
  view, kunci array, nama route) supaya tidak ada miskonsepsi.
- W1, W2, W3, W4, W5, W6 jalan **paralel**; integrasi + pemeriksaan + test
  serial oleh integrator dan W7 (khusus test).

### Matriks kepemilikan berkas

| Worker | Laman | Berkas miliknya |
|---|---|---|
| W1 | Beranda + Ringkasan | `app/Http/Controllers/DashboardController.php`, `app/Services/LaporanService.php` (metode baru saja), `resources/views/home.blade.php`, `resources/views/keuangan/_ringkasan.blade.php`, **baru** `resources/views/keuangan/_metrik.blade.php` |
| W2 | Laba Rugi + hapus Laporan | `resources/views/keuangan/_laba-rugi.blade.php`, `app/Http/Controllers/LaporanController.php` (hapus `index()` saja), hapus `resources/views/laporan/index.blade.php` |
| W3 | Buku Kas + tab Pemasukan/Pengeluaran | `resources/views/keuangan/_buku-kas.blade.php`, `resources/views/keuangan/index.blade.php` (header tab saja), **baru** `resources/views/keuangan/_tabel-pemasukan.blade.php`, **baru** `resources/views/keuangan/_tabel-pengeluaran.blade.php`, hapus `resources/views/keuangan/pemasukan.blade.php` + `pengeluaran.blade.php` (setelah ekstraksi terverifikasi) |
| W4 | Data Warung (semua sub-laman) | `resources/views/master/supplier.blade.php`, `resources/views/master/_tabel-inline.blade.php`, `resources/views/master/satuan-beli.blade.php`, `resources/views/master/satuan-jual.blade.php`, `app/Http/Controllers/MasterDataController.php`, `app/Http/Controllers/SupplierController.php`, **baru** `public/images/whatsapp.svg`, `public/images/gmail.svg` |
| W5 | Kasir | `resources/views/transaksi/index.blade.php` (satu-satunya berkas; gaya lokalnya memang sudah di `@push('gaya')` laman ini) |
| W6 | Warungku + Konfigurasi (di bawah judul "Landing Page" pada prompt) | `app/Http/Controllers/WarungkuController.php`, `app/Services/KonfigurasiWarungService.php`, `resources/views/warungku/index.blade.php`, `resources/views/warungku/konfigurasi.blade.php` |
| Tina (integrator) | Berkas bersama | `routes/web.php`, `resources/views/layouts/app.blade.php`, `public/css/warungku.css`, `app/Http/Controllers/KeuanganController.php`, `app/Http/Controllers/StokController.php` (bila perlu — lihat catatan), commit akhir |
| W7 (setelah integrasi) | Test | `tests/Feature/{Dashboard,Keuangan,Laporan,MasterData,SupplierContact,TransaksiHalaman,Warungku}Test.php` seperlunya |

## Kontrak data (kunci anti-miskonsepsi)

### Beranda (`home.blade.php`) — sesudah W1
- Hanya judul sambutan + `partials.pesan-global`. Tidak ada filter, tidak ada
  metrik, tidak ada `@section('kelas-isi')`.
- Judul: `Selamat Datang, {{ auth()->user()->name }}` dengan kelas
  `judul-halaman sambutan-beranda` → rata tengah (CSS integrator).
- `DashboardController` tetap di route `home` (`/home`, `/dashboard`), tetapi
  view tidak lagi memakai `$metrik/$dariInput/$bulanGrafik`. Controller baru
  mengembalikan view kosong itu saja (query lama `?dari=&sampai=` diabaikan,
  tidak error).

### Ringkasan (`keuangan.index`, tab `ringkasan`) — sesudah W1 + integrator
- `KeuanganController::halaman('ringkasan')` mengirim **`$metrik`** dengan
  struktur persis array lama `DashboardController`:
  `[['kunci','judul','nilai','rupiah','info','seri','grafik'], …]` untuk
  Omzet, Omzet Bersih, Laba Kotor, Laba Bersih; nilai dari
  `labaRugiRentang($dari, $sampai)`; `seri`+`grafik` dari
  `seriHarianBulan($dari->copy()->startOfMonth())` (keputusan Q1);
  info: Omzet Bersih = "`{jumlah_transaksi}` nota", Laba Kotor =
  "HPP {uang}", Laba Bersih = "Setelah biaya operasional", Omzet = null.
- Logika pembangunan `$metrik` dipindah ke metode baru
  `LaporanService::metrikDashboard(Carbon $dari, Carbon $sampai): array`
  (milik W1) supaya `DashboardController` dan `KeuanganController` tidak
  menduplikasi. Integrator memanggilnya di cabang `ringkasan`.
- `_ringkasan.blade.php` ditulis ulang: **hanya**
  `@include('keuangan._metrik')`. Seluruh isi lama (4 statistik Omzet Bersih/
  Laba Kotor/Biaya Operasional/Laba Bersih, kotak Prive, Pengeluaran Terbaru,
  Pembelian Terbaru) dihapus.
- `_metrik.blade.php` = loop `$metrik` dari `home.blade.php` lama **tanpa**
  penumpukan: tanpa pembungkus `.tumpukan-dashboard`, tanpa
  `hidden`/kelas `terbuka`/tombol `kepala-dashboard` — keempat container
  langsung tampil begitu laman dibuka. JS redraw grafik
  (`gambarUlang`/`gambarSemua` + resize) dipindah dari `home.blade.php` ke
  `@push('skrip')` di `_metrik.blade.php`, **tanpa** handler toggle; semua
  SVG digambar saat load karena tidak ada yang `hidden`.
- Filter tanggal Ringkasan tetap di `keuangan/index.blade.php` (sudah ada,
  memakai `$ruteFilter`).

### Laba Rugi — sesudah W2
- `_laba-rugi.blade.php`: hapus blok `baris-statistik` berisi kartu **Catatan**
  dan **Ringkas** (baris 66–109 saat ini). Kartu "Perhitungan" tetap.
- Di baris aksi bawah kartu Perhitungan (`.aksi-cetak-bawah`, di samping
  tombol cetak `window.print()` yang sudah ada dan dipertahankan), tambahkan
  dua tautan ekspor persis dari `laporan/index.blade.php` lama:
  `route('laporan.excel', ['dari' => $dariInput, 'sampai' => $sampaiInput])`
  (`.tombol.hijau.tombol-ekspor`, aria "Export Excel") dan
  `route('laporan.pdf', …)` (`.tombol.merah.tombol-ekspor`, aria "Export PDF").
- `LaporanController::index()` dihapus; `exportExcel`/`exportPdf` tidak
  berubah satu baris pun. Berkas `laporan/index.blade.php` dihapus.
  `laporan.pdf.blade.php` dan `app/Exports/LaporanExport.php` utuh.

### Buku Kas — sesudah W3 + integrator
- Route `keuangan.buku-kas` menerima `?jenis=semua|pemasukan|pengeluaran`
  (default `semua`) dan `?cari=…`. Semua tautan tab membawa `dari`/`sampai`
  yang sedang aktif.
- `KeuanganController::halaman('buku-kas')` (integrator) mengirim:
  - `jenisBukuKas` (string ternormalisasi), `cari` (string),
  - jenis `semua`: `baris` = `bukuKasRentang($dari,$sampai)` lama, difilter
    di controller bila `cari` terisi (cocokkan `keterangan` contains,
    case-insensitive). `totalMasuk`/`totalKeluar` tidak lagi dikirim.
  - jenis `pemasukan`: `pemasukans` = query lama `pemasukan()` (filter
    rentang + `cari` pada `kategori`/`keterangan`/`nomor_transaksi`,
    `paginate(25)->withQueryString()`), `kategori` = KategoriPemasukan.
  - jenis `pengeluaran`: `riwayat` = gabungan Pengeluaran+Pembelian lama
    `pengeluaran()` (termasuk filter `cari`), `kategori` =
    KategoriPengeluaran.
- Header laman (di `keuangan/index.blade.php`, hanya bila tab buku-kas):
  judul "Buku Kas" di kiri; di kanan, **satu baris yang sama**, tiga tombol
  berurutan **Pemasukan, Pengeluaran, Semua** sebagai tautan
  `route('keuangan.buku-kas', ['jenis' => …, 'dari' => $dariInput, 'sampai' => $sampaiInput])`;
  yang aktif (`jenis` cocok) memakai kelas aktif yang sama dengan tab menu
  keuangan. Default tanpa `jenis` = Semua (Q5).
- `_buku-kas.blade.php` ditulis ulang per jenis:
  - Hapus tiga container statistik (Uang Masuk, Uang Keluar, Selisih).
  - Di bawah kartu filter tanggal (filter tetap di `index.blade.php`):
    form GET kecil "Cari Transaksi" (`name="cari"`, hidden `jenis`,`dari`,
    `sampai` dari nilai aktif) + tombol Cari; tampil hanya bila `cari`
    terisi → tautan Reset ke URL tab yang sama tanpa `cari`.
  - `semua`: tabel gaya Pemasukan/Pengeluaran (`.tabel`, `.tabel-bungkus`) —
    kolom Tanggal | Keterangan (lencana Prive dipertahankan bila jenis
    prive) | Jumlah; Jumlah = nilai masuk/keluar per baris,
    `uang()` dengan kelas `hijau` untuk masuk dan `merah` untuk keluar,
    tanpa `tfoot` total (selaras tabel Pemasukan/Pengeluaran). Baris kosong:
    "Belum ada arus kas pada periode ini."
  - `pemasukan`: `@include('keuangan._tabel-pemasukan')` — hasil ekstraksi
    persis dari `pemasukan.blade.php` lama mulai isi kartu (tabel + paginasi
    + modal + `@push('skrip')` modal), tanpa `@extends`/judul/filter.
    Modal hanya terbuka bila ada error **dan** `jenisBukuKas === 'pemasukan'`
    (redirect `back()` dari `StokController` kembali ke URL Buku Kas).
    Tombol ＋ hanya untuk admin (kondisi lama dipertahankan).
  - `pengeluaran`: `@include('keuangan._tabel-pengeluaran')` — ekstraksi
    persis dari `pengeluaran.blade.php` lama (tabel gabungan termasuk baris
    Pembelian + tombol Detail, paginasi, modal, skrip). Modal hanya terbuka
    bila ada error dan jenis pengeluaran. Tombol ＋ untuk admin/gudang
    (kondisi lama dipertahankan).
- `_buku-kas.blade.php` tidak lagi menampilkan tombol cetak PDF
  (`window.print()`) yang lama? — **diputuskan: dipertahankan** di tab
  `semua` saja (tidak diminta dihapus; tab pemasukan/pengeluaran tidak punya
  tombol itu di laman lamanya).

### Data Warung — sesudah W4
- **Pesan sukses senyap total** di semua sub-laman master (Pemasok, Kategori
  Produk/Pengeluaran/Pemasukan, Satuan Jual/Beli, Metode Bayar):
  - Alur redirect: hapus `->with('success', …)` di
    `SupplierController` (store/update/field/destroy) dan `MasterDataController`
    (semua cabang `jawab()` + metode-bayar store/update/toggle/destroy).
    Pesan galat/error tidak berubah.
  - Alur AJAX: di `_tabel-inline.blade.php` dan `supplier.blade.php`, panggil
    `pesan(…)` **hanya** untuk galat; panggilan sukses dihapus (kotak notif
    tetap ada untuk galat). `MasterDataController::jawab()` tetap boleh
    mengembalikan field `message` (JSON) — view yang tidak menampilkannya
    untuk sukses. (Mengubah isi pesan adalah jalan pintas yang ditolak:
    akan menyisakan kotak kosong.)
  - Di luar lingkup: pesan sukses Produk di Inventaris
    (`StokController`) **tidak** diubah — prompt hanya menyebut sub-laman
    Data Warung.
- **Kolom No. = nomor urut**, bukan ID. Akar masalah terverifikasi:
  `_tabel-inline.blade.php` sengaja menulis `{{ $item->id }}` (komentar di
  berkas: "ID database (stabil…)"), dan ID adalah auto-increment global —
  Gaji Karyawan ber-ID 31 adalah data pertama di halaman walau hanya 7 entri.
  Perbaikan: render server memakai offset paginator
  `($daftar->firstItem() + $loop->index)`; JS menambah fungsi renumber
  (dipakai sesudah tambah/hapus baris sukses) dengan basis dari atribut
  `data-awal-nomor` pada `<tbody>` (= `firstItem() - 1`, atau 0). Komentar
  header berkas ikut diperbaiki.
- **Empat tombol aksi Pemasok sama ukuran 30×30** (ukuran `.tombol-minus`
  yang benar): WA, Gmail, hapus (−), titik-tiga. `.tombol-ikon` saat ini
  tertimpa dua kali di `warungku.css` (30px di baris ~1743, lalu 40px di
  ~3382) — integrator menambahkan aturan ter-scope
  `.aksi-pemasok .tombol-ikon { width:30px; height:30px; }` (spesifisitas
  (0,2,0) mengalahkan aturan telanjang (0,1,0)) dan
  `.aksi-pemasok .tombol-ikon img { width:18px; height:18px; }`.
- **Logo WA & Gmail**: teks "WA" dan glyph ✉ diganti gambar logo.
  W4 mengunduh SVG resmi Simple Icons (`whatsapp`, `gmail`) ke
  `public/images/whatsapp.svg` dan `public/images/gmail.svg`, lalu
  `<img src="{{ asset('images/whatsapp.svg') }}" alt="" width="18" height="18">`
  di dalam tombolnya (aria-label/title yang ada dipertahankan). Karena logo
  berwarna, latar tombol WA/email `.tombol-ikon.wa/.email` dibuat transparan
  dengan border garis (CSS integrator ter-scope `.aksi-pemasok`) supaya logo
  terbaca; perilaku klik (tautan `wa.me`, buka compose Gmail) tidak berubah.
  Tanpa CDN/hotlink — aset lokal.
- **Satuan**: hapus tombol "Satuan Jual" di header `satuan-beli.blade.php`
  dan tombol "Satuan Beli" di header `satuan-jual.blade.php` (blok
  `<div class="flex">` di `judul-halaman` masing-masing).

### Kasir — sesudah W5 (`transaksi/index.blade.php` saja)
- Hapus blok peringatan "Belum ada produk yang stoknya tersedia…" (diganti
  tidak ada apa-apa; keranjang kosong tetap ditangani pesan JS yang ada).
- **Metode Bayar empat kotak per baris**: markup tidak berubah; CSS oleh
  integrator — `.metode-grid { display:flex; gap:10px; overflow-x:auto; }`
  dan `.kotak-metode { flex:0 0 calc((25% - 7.5px)); }` sehingga tepat 4
  terlihat, kurang dari 4 menyisakan ruang kosong di kanan (bukan meregang),
  lebih dari 4 bisa digeser samping. Pada layar ≤720px: 2 per tampilan
  (`flex-basis: calc(50% - 5px)`) — keputusan turunan, ditandai di ringkasan
  untuk user.
- **Stepper jumlah terpisah**: di samping input `#qty-produk`, tombol grup
  vertikal hijau berisi segitiga atas (`qty-naik`) dan segitiga bawah
  (`qty-turun`) — SVG segitiga 18px, tinggi total menyamai input 38px,
  lebar hit-area ≥44px. JS: klik menaikkan/menurunkan nilai `#qty-produk`
  (minimum 1; `type="button"`). Spinner bawaan `<input type=number>` disembunyikan
  lewat gaya lokal `@push('gaya')` (`appearance:textfield` + pseudo
  `-webkit-inner-spin-button`).
- **Peringatan produk tak dikenal jadi popup top-layer**: hanya panggilan
  "Produk tidak dikenali. Pilih dari daftar yang muncul saat mengetik."
  yang berubah. Fungsi baru `tampilkanPopup(teks)` di berkas yang sama:
  elemen `position:fixed` di atas (z-index di atas modal), `pointer-events:none`,
  latar galat existing, otomatis hilang dalam **5 detik** (timer direset
  tiap panggilan baru). `#pesan-kasir` (inline) tidak disentuh oleh popup
  ini; pesan inline lain (stok tidak cukup, pembayaran kurang, dsb.) tetap
  seperti semula.
- **"Uang Diterima" auto-format langsung**: cabut atribut `data-rupiah`
  dari `#input-bayar` (supaya `rupiah.js` tidak ikut menulis — menghindari
  dua penulis pada satu input) dan tangani di JS Kasir sendiri:
  listener `input` membaca digit, menulis tampilan `Rupiah.format(n)` →
  `Rp 1.000.000,00` (konvensi `uang()` aplikasi; prompt menulis
  `Rp1.000.000,00` tanpa spasi — mengikuti aplikasi), dan menyinkronkan
  angka polos ke `#input-bayar-hidden` (`data-rupiah-tujuan="bayar"` tetap)
  agar `hitungKembalian` dan submit tidak berubah perilaku. Saat fokus,
  tetap tampil terformat (tidak dikosongkan) — beda dari pola lama
  `rupiah.js` yang mengosongkan saat fokus; ini memang yang diminta prompt
  ("1000000 otomatis jadi Rp1.000.000,00").
- `public/js/rupiah.js` **tidak diubah** (dipakai laman lain).

### Warungku + Konfigurasi — sesudah W6
- **Gerbang kata sandi per warung** (`WarungkuController::pilih`): sebelum
  login panel, wajib `Hash::check($request->input('password'), $warung->password)`
  — kolom `warungs.password` sudah ada dan hashed (cast `hashed` di model;
  diisi saat buat warung lewat `PembuatWarung`). Gagal → `back()` dengan
  error "Kata sandi warung salah.", tanpa menyentuh guard sesi. Berlaku
  untuk semua peran termasuk admin. Di `warungku/index.blade.php`, setiap
  form pilih (container Warungku maupun Warung Rekan) mendapat satu input
  `type="password" name="password" required` berlabel sr-only
  "Kata sandi warung {nama}" di dalam form, sebelum tombol kartu; tombol
  kartu tetap submit-nya. Keadaan non-aktif/PENDING tetap `disabled`
  seperti semula. Route `warungku.pilih` ditambah `throttle:10,1`
  (integrator, di `web.php`) agar percobaan sandi tidak bebas.
  Risiko terdata: warung lama yang kata sandinya bukan hasil buat-warung
  (mis. seed/migrasi acak) akan terkunci oleh gerbang ini — QA memeriksa
  DB dev (`password` berawalan `$2y$`) sebelum selesai; warung live
  diperiksa lagi saat deploy (di luar rencana ini).
- **Layout Konfigurasi 3 kolom**: grid lokal di `@push('gaya')`
  `konfigurasi.blade.php` (layout landing mendukung stack `gaya`):
  `.konfigurasi-grid { display:grid; grid-template-columns: minmax(170px,1fr) 2fr minmax(200px,1fr); gap:16px; align-items:start; }`
  → nav kiri dan log kanan masing-masing **setengah lebar container utama**.
  ≤1024px menumpuk vertikal (nav, utama, log).
  - Kiri: container navigasi baru berisi judul kategori **Anggota**
    (`href="#konfig-anggota"`) dan **Backup** (`href="#konfig-backup"`).
    Tautan hanya menggulir ke bagian (bagian tetap tampil di laman yang
    sama, bukan tab sembunyi — prompt tidak meminta penyembunyian).
  - Tengah: kartu utama lama (judul + flash + Anggota + form undang),
    diberi `id="konfig-anggota"` pada blok Anggota.
  - Judul Backup diberi `id="konfig-backup"`; `@include('warungku._backup')`
    tetap di tengah di bawah kartu utama.
  - Kanan: container **Log Akses Warung** terpisah yang dipindah dari
    tengah kartu utama (blok lama baris 115–129 dihapus dari tempat lama).
    `KonfigurasiWarungService` mengubah `limit(50)` → `limit(10)`.
- **Tabel Anggota 3 kolom**: UID+Nama | Peran | Aksi (header tabel baru,
  baris memakai struktur tabel, bukan `.baris-anggota-konfig` lepas).
  - Baris Admin: kolom Peran = lencana tetap "Admin" (tanpa `<select>`),
    kolom Aksi **kosong**.
  - Baris bukan Admin: `<select name="peran">` dengan
    `onchange="this.form.submit()"` — tombol "Ganti Peran" dihapus, perubahan
    langsung terkirim begitu dipilih. Kolom Aksi berisi tombol hapus yang
    ada, kecuali baris diri sendiri (pengaman lama
    `pengguna_id !== pengguna` dipertahankan).
  - Penegakan server: `ubahPeranKonfigurasi` menolak perubahan pada baris
    yang perannya Admin ("Peran admin tetap.") sebelum update apa pun;
    pengaman "minimal satu admin" yang lama menjadi tidak terjangkau dari
    UI tetapi dipertahankan sebagai garis kedua.
  - Tombol "+ Undang Anggota" rata tengah (CSS lokal:
    `.tombol-tambah-anggota` dibungkus/diatur `display:block;margin:14px auto 0`).

## Pekerjaan integrator (Tina, sesudah W1–W6 kembali)

### `routes/web.php`
1. Grup Laporan: hapus rute `laporan.index` (baris `Route::get('/laporan', …)`),
   pertahankan `laporan.excel` + `laporan.pdf` dalam grup `IsAdmin` yang sama.
2. Grup `IsAdmin` Keuangan (baris ~426–448):
   - Hapus `GET /keuangan/pemasukan` (`keuangan.pemasukan`).
   - Pindahkan `GET /keuangan/buku-kas` (`keuangan.buku-kas`) keluar ke grup
     `IsAdminOrGudang` baru/baru-baru ini di blok yang sama dengan
     `keuangan.tutup-buku`? — **tidak**: buat penempatan eksplisit — route
     buku-kas ditaruh tepat sebelum grup `IsAdmin` Keuangan dengan
     `Route::middleware(IsAdminOrGudang::class)->group(...)` tersendiri berisi
     hanya rute itu, agar diff mudah direview. Route `keuangan.pemasukan.hapus`
     (`DELETE`) tetap di grup `IsAdmin`; `keuangan.pengeluaran` GET di grup
     `IsAdminOrGudang` **dihapus**, `keuangan.pengeluaran.hapus` dipertahankan;
     POST `stok.pemasukan.simpan`/`stok.pengeluaran.simpan` tidak berubah.
3. Tambah `->middleware('throttle:10,1')` pada `warungku.pilih`.

### `resources/views/layouts/app.blade.php`
- Baris menu admin: hapus entri Laporan (baris 66); hapus tautan Pemasukan
  (95) dan Pengeluaran (96). Komentar peran (55–57, 84) diperbarui (Laporan
  → ekspor di Laba Rugi; blok Gudang: Pengeluaran → Buku Kas).
- Blok menu Gudang (baris ~115): ganti tautan Pengeluaran menjadi
  `route('keuangan.buku-kas')` label "Buku Kas" (`routeIs('keuangan.buku-kas')`).
- Grep repo untuk `route('laporan.index'`, `route('keuangan.pemasukan')`,
  `route('keuangan.pengeluaran')` selain berkas milik worker; sisa referensi
  diperbaiki integrator sebelum route dihapus (termasuk
  `partials/sidebar-kanan.blade.php` bila ada).

### `public/css/warungku.css` (hanya tambahan/penghapusan ter-scope)
1. Tambah: `.judul-halaman.sambutan-beranda { justify-content:center; text-align:center; }`
   (sesuaikan dengan properti flex `.judul-halaman` yang ada).
2. Ubah `.metode-grid` + `.kotak-metode` sesuai spesifikasi Kasir di atas
   (+ media ≤720px dua kolom).
3. Tambah aturan `.aksi-pemasok .tombol-ikon` 30×30, `img` 18px, dan latar
   transparan untuk `.wa`/`.email` di dalam `.aksi-pemasok`.
4. Sesudah grep membuktikan tidak ada referensi tersisa: pensiunkan blok
   penumpukan `.tumpukan-dashboard …` (termasuk aturan responsifnya) dan
   aturan khusus Beranda lama (`.isi-beranda`, `.dasar-beranda`,
   `.filter-beranda`) bila benar-benar tak terpakai. Bila masih terpakai
   tempat lain, biarkan dan catat — jangan menebak.

### `app/Http/Controllers/KeuanganController.php`
- `index()` cabang ringkasan: tambah `$data['metrik'] =
  $this->laporan->metrikDashboard($dari, $sampai);` dan hapus query
  `pengeluaranTerbaru`/`pembelianTerbaru` + `$data['labaRugi']` (tidak ada
  yang memakai lagi sesudah `_ringkasan` ditulis ulang).
- `halaman('buku-kas')`: terapkan kontrak data Buku Kas di atas
  (`jenisBukuKas`, `cari`, cabang per jenis memakai query lama
  `pemasukan()`/`pengeluaran()` apa adanya); hapus method publik
  `pemasukan()` dan `pengeluaran()` (logikanya kini di `halaman()`),
  pertahankan `hapusPemasukan`/`hapusPengeluaran`.
- Redirect lama `?tab=laba-rugi|buku-kas` di `index()` dipertahankan.

### Verifikasi integrasi (serial, hanya integrator)
1. `php -l` semua PHP berubah; `php artisan view:cache` + `route:list`
   (buktikan: `laporan.index`, `keuangan.pemasukan`, `keuangan.pengeluaran`
   hilang; ekspor + hapus tetap ada).
2. Render dev `:8010` per peran (admin, kasir, gudang): Beranda hanya
   sambutan tengah; Ringkasan = filter + 4 metrik terbuka dengan angka
   berubah mengikuti filter; Laba Rugi tanpa Catatan/Ringkas + tombol
   ekspor mengunduh file lama pada rentang aktif; Buku Kas default Semua,
   tab Pemasukan/Pengeluaran identik laman lama (+ modal, + hapus), Cari
   Transaksi bekerja; gudang bisa membuka Buku Kas & tab Pengeluaran,
   kasir tetap 403; Kasir tanpa peringatan kosong, 4 metode per baris,
   stepper hijau berfungsi, popup produk-hilang 5 detik, Uang Diterima
   terformat langsung `Rp 1.000.000,00`; Data Warung tanpa toast sukses di
   semua sub-laman, No. urut 1..n, tombol 30×30 berlogo; pilih warung
   menolak sandi salah untuk semua peran; Konfigurasi 3 kolom, log 10
   teratas, Admin tetap, ganti peran sekali pilih, Undang Anggota tengah.
3. W7 memperbarui test (Dashboard: sambutan saja; Keuangan: tab buku-kas
   menggantikan laman lama, `/laporan` 404, ekspor tetap 200; MasterData +
   SupplierContact: tanpa `success` flash/toast, No. urut; TransaksiHalaman:
   peringatan kosong hilang; Warungku: pilih wajib sandi benar), lalu suite
   penuh dijalankan integrator. Baseline pra-ada yang diketahui (1 gagal
   `PengaturanTemaTest`) tidak diutak-atik.
4. Satu commit `feat(ui): …` pada `Warungku-simplified` **hanya setelah**
   verifikasi lulus; push/deploy menunggu izin user seperti biasa.

## Urutan & estimasi jalur kritis

1. Nol: rencana ini disimpan (belum commit). Worker tidak butuh kode baru
   orang lain — semua kontrak di atas sudah final.
2. Paralel: W1–W6 (Coder `nine/coder`, satu delegasi per worker, prompt
   berisi daftar berkas miliknya + kontrak bagiannya + larangan di atas).
3. Serial: integrator (berkas bersama) → `view:cache`/`route:list`/render →
   W7 test → suite penuh → commit.
4. Jalur kritis terpanjang diperkirakan W3 (ekstraksi dua laman) dan W4
   (dua controller + dua view + aset). Karena itu keduanya dipecah prompt-nya
   paling dulu dalam batch yang sama — tidak ada yang menunggu worker lain.

## Asumsi turunan (ditandai, bukan diam-diam)

- Logo WA/Gmail memakai SVG Simple Icons lokal (unduhan W4), bukan hotlink —
  memenuhi "pakai logo mereka" tanpa ketergantungan CDN saat runtime.
- Format rupiah mengikuti konvensi aplikasi yang sudah ada:
  `Rp 1.000.000,00` (dengan spasi), bukan `Rp1.000.000,00` harfiah prompt.
- Konfigurasi: kategori nav menggulir ke bagian, bukan menyembunyikan
  bagian lain (prompt hanya meminta panel navigasi).
- Kasir ≤720px Metode Bayar 2 per tampilan (prompt hanya mengatur desktop).
- Tombol "Cetak" (`window.print()`) di Laba Rugi dan tab Semua Buku Kas
  dipertahankan — prompt tidak memintanya dihapus.
- Gerbang sandi hanya di `pilih()` (masuk panel warung); tautan gerigi
  Konfigurasi dari laman Warungku sudah terproteksi login pengguna +
  keanggotaan admin warung di controller.
