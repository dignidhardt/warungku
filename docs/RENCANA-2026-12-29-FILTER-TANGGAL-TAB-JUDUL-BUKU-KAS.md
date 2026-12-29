# Rencana 2026-12-29 — Filter Tanggal Ramping, Tab Judul Laman, Buku Kas Menyatu

Status: **MENGGANTI SEBAGIAN RENCANA 2026-12-28 (UI 8 laman)** untuk area
di bawah. Rencana lama `docs/RENCANA-2026-12-28-UI-LANJUTAN-8-LAMAN.md` tetap
di worktree sebagai rujukan; kontraknya yang berubah oleh rencana ini
ditandai eksplisit di §9. Pekerjaan dikerjakan langsung oleh Session Utama
(pemilik, 29 Des 2026: "Tidak usah pakai Coder").

Baseline repo saat rencana ditulis: `b67427b` (branch
`Warungku-simplified`), worktree kotor oleh sesi Ringkasan yang belum
commit — 8 berkas: `KeuanganController.php`, `LaporanService.php`,
`GrafikMetrik.php`, `warungku.css`, `_metrik.blade.php`,
`grafik-metrik.blade.php`, `DashboardTest.php`, `GrafikMetrikTest.php`.
Rencana ini menyentuh `warungku.css` dan `LaporanService.php` juga, jadi
saat commit wajib stage hanya hunk rencana ini (`git apply --cached`
per-hunk / commit selektif), tidak pernah `git add -A`.

## §1 Keputusan pemilik (ronde clarify 29 Des 2026)

| # | Keputusan |
|---|---|
| Q1 | Pola tab judul diterapkan ke **semua laman panel**: judul laman (`.judul-halaman`) jadi tab di container paling atas laman itu. Judul modul (`<h3>` dalam kartu, mis. Perhitungan, Daftar Pemasok) **tetap di tempat**. |
| Q2 | Posisi tab: **tengah**, mengikuti contoh wireframe Gemini yang dilampirkan pemilik (tab menonjol dari garis atas container, garis atas terputus selebar tab, menyatu satu outline). |
| Q3 | Tombol aksi yang tadinya di baris judul (mis. `+ Tambah Produk`, `Riwayat Stok`, `Detail`/`Ubah Produk`, `+ Tambah Pemasok`, `+ Tambah Metode Pembayaran`) **pindah ke baris atas di dalam container pertama, rata kanan**. Tombol kembali **tetap di baris kecil di atas container**. |
| Q4 | Tabel "Semua" Buku Kas: samakan kolom **sekalian tambah baris pemasukan manual** supaya Semua benar-benar memuat semua arus kas (Tanggal, No. Transaksi, Kategori, Keterangan, Jumlah). |
| Q5 | Menu sidebar kanan Tambah Pemasukan/Pengeluaran: **popup sama seperti sekarang** (modal existing), beda hanya posisi dan bentuk tombol. |

## §2 Default yang tidak ditanyakan (D) — batalkan per nomor saat menyetujui

- **D1 — Bentuk tab:** elemen `<h2 class="tab-judul-laman">` di dalam
  container target, `position:absolute; left:50%; transform:translateX(-50%);
  top:-(tinggi tab - overlap)`, latar `var(--putih)`, border 1px sama dengan
  kartu, radius atas mengikuti radius kartu, sisi bawah tab terbuka
  (border-bottom:0) sehingga outline menyatu dengan border atas kartu.
  Container target wajib `position:relative`. Tinggi tab 34px, teks 13px
  uppercase 700 letter-spacing .06em (mengikuti motif `.sidebar .label`
  yang sudah ada), padding horizontal 18px. Offset `top` dihitung dari
  tinggi tab + border kartu supaya garis bawah tab mendarat tepat di
  border atas kartu (resep ukur di skill `warungku-dev-operations`
  references/ui-edit-patterns.md) — bukan angka coba-coba.
  Container induk wajib punya ruang atas: bungkus judul dengan
  `margin-top` ≥ 18px pada container pertama bila tab akan menonjol ke
  area `.isi` (padding 24px) — diukur, bukan diasumsikan.
- **D2 — Sub-judul `<p>`** di bawah `<h2>` laman lama (mis. Riwayat
  Transaksi "Semua nota yang tercatat…", Pembelian `show`, Retur, form
  produk) **pindah ke baris tombol-kembali** di atas container, di
  sebelah tombol kembali (atau hilang bila laman itu punya tombol
  kembali sendiri — tidak: sub-judul tetap tampil sebagai teks kecil
  di baris yang sama). Teks tidak ada yang hilang.
- **D3 — Laman tanpa container kartu pertama** ditangani per laman:
  - Beranda (`sambutan-beranda`): **tetap apa adanya** — sambutan tengah
    adalah keputusan pemilik 28 Des, bukan judul-tab.
  - Kasir: tab "Kasir" menempel di kartu pertama grid kasir
    (`.kartu` "Pilih Produk"). Judul modul "Pilih Produk" tetap.
  - Chatbot: container pertama = panel chatbot
    (`.chatbot-panel-tetap` di dalam `.kontainer-patokan`); tab "Chatbot"
    menempel di panel itu. Kepala panel sudah memuat teks "Chatbot"
    (`.chatbot-kepala strong`) — teks kepala itu dihapus agar judul
    tidak ganda (logika panel bersama gelembung tidak berubah: di
    gelembung, kepala tetap perlu? — lihat D3b di bawah).
  - Detail Produk: container pertama adalah `.baris-statistik`
    (bukan kartu). Tab judul menempel di **kartu Riwayat Stok** sebagai
    container paling atas yang berbentuk kartu; statistik tetap di
    atasnya tanpa judul. Alternatif: tab menempel di baris statistik
    pertama — ditolak, statistik bukan kartu ber-border.
  - Tutup Buku: tab menempel di `.kontainer-patokan > .kartu` (kartu
    form). `<h2 class="tutup-judul">` di dalam kartu adalah judul
    modul berisi tanggal — **tetap**.
  - Supplier: container pertama = kartu filter cari (bukan kartu
    "Daftar Pemasok"). Tab "Pemasok" menempel di kartu filter itu;
    judul modul "Daftar Pemasok" tetap.
  - Master data (`_tabel-inline`): container pertama = `.kartu` di
    partial itu; tab menempel di sana. Laman pemanggil
    (kategori, kategori-keuangan, satuan-jual/beli) mengirim teks
    judul laman lewat variabel baru `$judulLaman`; `$judul` yang
    ada tetap untuk "Daftar {{ $judul }}".
- **D3b — Chatbot gelembung:** kepala panel bersama tetap memuat teks
  "Chatbot" untuk gelembung melayang; penghapusan hanya untuk mode
  `selaluTerbuka=true` (halaman). Implementasi: `@if (!$selaluTerbuka)`
  pada `<strong>Chatbot</strong>` yang sudah ada di partial.
- **D4 — Filter tanggal tanpa label:** label "Dari"/"Sampai" dihapus
  dari `partials/filter-rentang.blade.php` dan label "Dari tanggal"/
  "Sampai tanggal" di `transaksi/riwayat.blade.php` → diganti label
  yang **hanya untuk screen reader** (kelas `label-sr` baru:
  `position:absolute; width:1px; height:1px; overflow:hidden;
  clip:rect(0 0 0 0); white-space:nowrap`), `for` tetap menunjuk id
  input tanggal. Placeholder input tanggal yang kini selalu terbaca
  "Pilih tanggal" (dari `js/tanggal.js`) membuat kedua field bisa
  dibedakan konteksnya dari urutan + preset; tidak ada teks visual
  pengganti. `.bidang label` yang display:none tidak dipakai karena
  akan mematikan alignment `align-items:flex-end` yang sudah ada —
  setelah label visual hilang, tinggi baris filter menyusut satu
  baris label (±19px); preset `.pemisah-preset` sudah `align-self:
  flex-end` sehingga tetap segaris tombol.
- **D5 — Buku Kas satu container filter:** kartu filter tanggal
  (dari `keuangan/index.blade.php`) dan kartu filter cari
  (`keuangan/_buku-kas.blade.php`) digabung jadi **satu `<form
  method="GET">` dalam satu `.kartu`** khusus tab buku-kas: baris 1 =
  filter rentang (field dari/sampai + preset + tombol lensa),
  baris 2 = input cari (tanpa label visual "Cari Transaksi";
  `aria-label="Cari Transaksi"`) + tombol **Filter Jenis** (dropdown
  corong) + Reset bila cari aktif. `partials.filter-rentang` tidak
  dipakai apa adanya di Buku Kas karena ia membuka form sendiri —
  untuk tab buku-kas, `index.blade.php` me-render form gabungan
  langsung (field tanggal tetap include `partials.input-tanggal`
  dengan name `dari`/`sampai`), atau partial filter-rentang diberi
  parameter opsional `$bungkusForm=false` supaya bisa ditanam dalam
  form luar. Dipilih: parameter `$bungkusForm` (default true = HTML
  lama persis untuk Ringkasan/Laba Rugi/Pembelian).
  Submit live: listener `input` pada `#cari` dengan debounce ±300ms
  yang me-`requestSubmit()` form gabungan; nilai `dari`/`sampai`/
  `rentang` ikut terkirim sebagai field form, jadi hasil terfilter
  tanpa tombol. Kolom cari terisi ulang dari server `$cari` (sudah
  ada) — fokus kursor dipertahankan dengan menyimpan posisi kursor
  sebelum submit dan memulihkannya setelah reload parsial tidak
  ada (halaman dimuat ulang penuh; kursor kembali ke akhir input
  via `focus()` + `setSelectionRange(len,len)` hanya bila nilai
  tidak berubah — diterima sebagai perilaku standar form GET).
- **D6 — Dropdown Filter Jenis:** tombol corong SVG (sprite corong
  = path funnel standar, inline SVG seperti ikon lain di repo;
  tidak ada aset sprite eksternal di repo — semua ikon sekarang
  SVG inline) + teks tombol menunjukkan jenis aktif ("Filter
  Jenis" adalah label tombolnya, teks jenis terpilih tampil sebagai
  isi dropdown/tooltip; keputusan bentuk final: tombol bertuliskan
  **"Filter Jenis"** dengan ikon corong di kirinya, menu dropdown
  berisi 3 item: Semua / Pemasukan / Pengeluaran, item aktif
  bertanda centang (pola `.chatbot-model-item.aktif` yang sudah
  ada). Ukuran tombol = tombol standar (`.tombol`, tinggi mengikuti
  input di barisnya). Memilih item = submit form dengan
  `jenis` terpilih (hidden input diperbarui JS, lalu
  `requestSubmit()`). Klik-luar menutup memakai pola wajib repo:
  `tombol.contains(ev.target)`, bukan `ev.target !== tombol`.
  Tanpa JS: hidden input `jenis` tetap membawa nilai aktif dan
  form tetap bisa disubmit dari input cari — dropdown murni
  progresif. Tiga tautan jenis lama di `.judul-halaman` dihapus;
  judul laman Buku Kas jadi tab (Q1) sehingga baris judul lama
  hilang total di tab ini.
- **D7 — Sidebar kanan khusus Buku Kas:** mode baru `buku-kas` di
  `AppServiceProvider` (perutean `keuangan.buku-kas` → `buku-kas`,
  sebelum cabang `keuangan.*` → `kosong`). Isi: **gap atas setinggi
  `.warung-aktif`** (padding 4px atas + baris strong 15px/1.5 +
  margin-bottom 18px — diukur dari DOM saat verifikasi, bukan
  dihitung manual), lalu menu "Tambah Pemasukan" dan "Tambah
  Pengeluaran" bergaya persis `.sidebar a` (padding 12px 20px,
  14px, hover `var(--latar)`) dalam kelas namespace baru
  `.sidebar-kanan-bukukas a` agar tidak menyentuh aturan
  `.sidebar a` umum, dipisah `.pemisah-kanan` (garis yang sama
  dengan antara Kasir dan Keuangan: 1px `var(--garis)`, margin
  8px 14px — sama persis dengan `.sidebar .pemisah`).
  Peran: Tambah Pemasukan hanya admin (sama seperti tombol ＋ di
  tabel pemasukan); Tambah Pengeluaran admin+gudang (sama seperti
  tombol ＋ di tabel pengeluaran). Kasir tidak mencapai rute
  buku-kas (route group IsAdminOrGudang — verifikasi saat
  eksekusi di routes/web.php baris ±424).
  Perilaku klik (Q5): popup yang sama seperti sekarang, dibuka di
  tempat. Karena modal pemasukan sekarang hanya dirender di tab
  pemasukan dan modal pengeluaran hanya di tab pengeluaran,
  kedua modal + script pemicunya dimuat di **semua jenis tab**
  Buku Kas (bentuk modal dipisah ke partial sendiri atau
  di-include bersyarat peran saja) — submit tetap ke rute simpan
  existing (`stok.pemasukan.simpan` / `stok.pengeluaran.simpan`),
  redirect-result existing tidak berubah. Tombol ＋ di kepala
  tabel per tab **tetap ada** (bukan diganti) — sidebar adalah
  jalan kedua yang sama.
  Sidebar mode `kosong` tetap untuk `keuangan.*` lain (Ringkasan,
  Laba Rugi, Tutup Buku) dan `master.*`.
- **D8 — Tabel Semua diperluas di sumber (service), bukan view:**
  `LaporanService::bukuKasRentang()` menambah kunci per baris:
  `nomor` (string|null), `kategori` (string), dan sumber pemasukan
  manual (`Pemasukan::whereBetween('tanggal', …)` — kolom tersedia:
  tanggal, nomor_transaksi, kategori, keterangan, jumlah;
  terverifikasi dari `_tabel-pemasukan.blade.php`). Baris lama
  dipetakan: penjualan → nomor=`nomor_transaksi`, kategori=`Penjualan`,
  keterangan tetap "Penjualan {nomor} ({metode})" **atau** keterangan
  dipersingkat — diputuskan: keterangan baris penjualan tetap
  seperti sekarang (tidak ada yang hilang), kategori `Penjualan`;
  retur → nomor=`nomor_retur`, kategori=`Retur`; pembelian →
  nomor=`nomor_pembelian`, kategori=`Pembelian`, keterangan tetap
  memuat supplier; pengeluaran/prive → nomor=`nomor_transaksi`
  pengeluaran, kategori=nama kategori, lencana Prive tetap.
  Kunci lama (`masuk`/`keluar`/`jenis`/`keterangan`/`tanggal`)
  **tidak dihapus** — konsumen lain `bukuKas()`/`bukuKasRentang()`
  hanya `KeuanganController` (tab Semua) dan test
  `KeuanganTest.php:654`; PDF/Excel laporan tidak membaca method
  ini (grep terverifikasi saat rencana ditulis).
  View Semua: kolom Tanggal | No. Transaksi | Kategori |
  Keterangan | Jumlah (angka, warna masuk hijau/keluar merah
  seperti sekarang), tanpa kolom aksi (baris Semua tidak punya
  hapus — sama seperti sekarang), `colspan` kosong = 5.
  Filter `cari` di Semua diperluas dari hanya keterangan menjadi
  juga nomor + kategori (samakan dengan perilaku tab lain).
  Pagination Semua: tetap tanpa pagination (perilaku sekarang,
  koleksi penuh dalam rentang) — tidak diubah oleh rencana ini.

## §3 Inventaris laman panel & target tab (Q1)

Portofolio `layouts.app` (21 view). "Container pertama" = elemen
kartu paling atas yang memuat konten laman; tab ditanam sebagai
anak pertama container itu.

| Laman | View | Container target tab | Judul modul tetap? |
|---|---|---|---|
| Beranda | `home.blade.php` | tetap (sambutan, D3) | — |
| Kasir | `transaksi/index.blade.php` | `.kartu` Pilih Produk (grid kiri) | ya ("Pilih Produk") |
| Riwayat Transaksi | `transaksi/riwayat.blade.php` | kartu form filter | tidak ada |
| Retur | `transaksi/retur.blade.php` | kartu form retur | ya |
| Inventaris | `stok/index.blade.php` | `.kartu` daftar stok | ya (`<h2>Stok</h2>` di kartu — judul modul, tetap) |
| Riwayat Stok | `stok/riwayat.blade.php` | kartu tabel | ya (`<h2>Riwayat Stok</h2>` ganda dengan judul laman — lihat catatan) |
| Detail Produk | `stok/show.blade.php` | kartu Riwayat Stok (D3) | ya |
| Tambah Produk | `stok/create.blade.php` | kartu form (`stok._form`) | tidak ada |
| Ubah Produk | `stok/edit.blade.php` | kartu form | tidak ada |
| Riwayat Pembelian | `pembelian/index.blade.php` | kartu tabel (filter rentang di dalamnya) | ya (`<h3>Riwayat Pembelian — rentang</h3>` tetap) |
| Detail Pembelian | `pembelian/show.blade.php` | kartu Rincian Barang | ya |
| Keuangan (3 tab) | `keuangan/index.blade.php` | kartu filter rentang / kartu gabungan Buku Kas | Ringkasan: kartu metrik; Laba Rugi: "Perhitungan" tetap |
| Tutup Buku | `keuangan/tutup-buku.blade.php` | `.kontainer-patokan > .kartu` | ya (judul tanggal di kartu) |
| Chatbot | `chatbot/index.blade.php` | panel chatbot (D3/D3b) | kepala panel (gelembung saja) |
| Kategori | `master/kategori.blade.php` | kartu `_tabel-inline` | ya ("Daftar Kategori") |
| Kategori Keuangan | `master/kategori-keuangan.blade.php` | kartu `_tabel-inline` | ya |
| Satuan Jual/Beli | `master/satuan-*.blade.php` | kartu `_tabel-inline` | ya |
| Metode Bayar | `master/metode-bayar.blade.php` | kartu daftar | ya |
| Pemasok | `master/supplier.blade.php` | kartu filter cari (D3) | ya ("Daftar Pemasok") |
| Tambah/Ubah Supplier | `master/supplier-form.blade.php` | kartu form | tidak ada |

Catatan ganda: `stok/riwayat` punya `<h2>Riwayat Stok</h2>` di dalam
kartu yang sama teksnya dengan judul laman. Sesuai Q1 (judul modul
tetap), `<h2>` kartu itu **tetap** — tab laman dan judul kartu akan
berbunyi sama. Ini konsekuensi langsung Q1; bila pemilik keberatan,
itu perubahan satu baris di view itu (disebutkan di §9).

Mekanik tab (D1) per laman: hapus blok `.judul-halaman` berisi
`<h2>`; sub-judul `<p>` → baris tombol-kembali (D2); tombol aksi
kanan → baris di dalam container pertama (`<div class="flex
aksi-container-atas">` — reuse pola `.flex` + margin yang sudah
dipakai tombol ＋ tabel). Baris tombol-kembali (bila ada) adalah
satu-satunya sisa di atas container, tinggi satu baris tombol —
sesuai Q3 pemilik.
`@include('partials.pesan-global')` tetap tepat setelah baris
tombol-kembali / sebelum container (pesan error global tidak boleh
jatuh ke dalam kartu).

CSS baru di `warungku.css` (blok sendiri di akhir file, tidak
menyentuh aturan lama):
- `.tab-judul-laman` (+ varian konteks bila perlu: di dalam
  `.chatbot-panel` yang punya radius/border sendiri, dan di kartu
  `.kartu-metrik` tidak dipakai — Ringkasan tabnya di kartu filter).
- `.label-sr` (D4).
- `.sidebar-kanan-bukukas` + `.jeda-sidebar-kanan` (gap D7) + tautan.
- `.dropdown-jenis` (D6) — pola mengikuti `.chatbot-model-menu`
  existing (position relative wrapper, menu absolute, hidden
  toggle), tanpa mengubah CSS chatbot.
- Penyesuaian: `.kartu` yang menjadi target tab mendapat
  `position:relative` lewat kelas tambahan `.kartu-bertabs` (hindari
  mengubah `.kartu` global); `margin-top` ekstra untuk container
  pertama per laman lewat kelas yang sama bila tab menonjol ke
  padding `.isi`.

## §4 Filter tanggal (§ general-1)

Berkas: `partials/filter-rentang.blade.php`,
`transaksi/riwayat.blade.php`, `warungku.css` (`.label-sr`).
Parameter `partials/filter-rentang`: tambah `$bungkusForm ?? true`;
bila false, partial hanya me-render isi field (hidden tersembunyi
tetap didukung) — dipakai form gabungan Buku Kas (D5). Pemanggil
lama (Keuangan Ringkasan/Laba Rugi, Riwayat Pembelian, Beranda
`.baris-dashboard` bila masih ada) tidak berubah HTML selain label.
Periksa semua pemanggil filter-rentang saat eksekusi:
`keuangan/index`, `pembelian/index`, dan grep `filter-rentang` di
seluruh views.
Riwayat Transaksi: label visual "Dari tanggal"/"Sampai tanggal"
diganti `.label-sr`; label "Cari nomor nota" **tetap visual**
(kebijakan pemilik hanya untuk Dari/Sampai). Tombol "Terapkan"
tetap (tidak masuk lingkup live-search Buku Kas).
Tidak ada perubahan nama parameter `dari`/`sampai`/`rentang` —
kontrak query lama utuh.

## §5 Buku Kas (§ laman)

Berkas: `keuangan/index.blade.php`, `keuangan/_buku-kas.blade.php`,
`keuangan/_tabel-pemasukan.blade.php`,
`keuangan/_tabel-pengeluaran.blade.php`, `LaporanService.php`,
`KeuanganController.php` (hanya bila perlu: filter cari Semua
diperluas — cukup di controller blok `else` yang sudah ada),
`partials/sidebar-kanan.blade.php`, `AppServiceProvider.php`,
`warungku.css`.

Urutan render tab buku-kas sesudah perubahan:
`.judul-halaman` hilang → pesan-global → **satu kartu form
gabungan** (tab judul "Buku Kas" menempel di kartu ini): baris
rentang + baris cari/filter-jenis/reset → kartu tabel sesuai
jenis → kedua modal (pemasukan bila admin, pengeluaran bila
admin/gudang) di semua jenis.
JS baru (inline di `_buku-kas` atau partial baru
`keuangan/_skrip-buku-kas.blade.php` via `@push('skrip')`):
debounce live-submit (§D5), dropdown Filter Jenis (D6), pemicu
modal dari sidebar kanan (listener pada
`[data-buka-modal="pemasukan"]`/`pengeluaran` di sidebar — modal
existing punya id `modal-pemasukan`/`modal-pengeluaran` dan tombol
tambah `tombol-tambah-pemasukan`/`-pengeluaran`; sidebar cukup
mengklik/memanggil buka-modal yang sama, tanpa rute baru).
Modal yang dimuat di tab berlawanan: script buka/tutup existing
per partial tabel harus tetap bekerja bila modalnya dirender di
tab lain — ekstrak render modal ke partial bersama
`keuangan/_modal-pemasukan.blade.php` & `_modal-pengeluaran.blade.php`
yang di-include `_buku-kas` untuk semua jenis (dengan penjaga
peran yang sama), dan partial tabel hanya menyisakan tombol ＋
pemicunya. `$errors` auto-open existing (`$jenisBukuKas ===
'pemasukan'`) tetap berfungsi karena render kini selalu ada di
halaman buku-kas.

## §6 Yang TIDAK berubah

- Nama route, method simpan/hapus, kontrak `RentangTanggal`,
  pagination tab Pemasukan (25) & Pengeluaran (20), tombol ＋ di
  tabel, modal simpan & validasinya, redirect setelah simpan.
- Laba Rugi & Ringkasan: selain label Dari/Sampai hilang dan tab
  judul di kartu filter, isi sama. Kartu metrik Ringkasan
  (`.kartu-metrik`, `.tab-metrik`) tidak disentuh.
- Landing (`layouts.landing`), konfigurasi warung (layout landing),
  auth — di luar lingkup (Q1 hanya laman panel).
- Beranda sambutan (D3).

## §7 Verifikasi & test

1. `php -l` berkas PHP berubah; `view:cache` lalu `view:clear`.
2. Test yang mengunci struktur lama — tulis ulang 1:1, jumlah
   `public function test` per file tidak turun:
   - `KeuanganTest` (57 test): assertion `class="judul-halaman"`
     (baris 1213, 1229) → `tab-judul-laman` + teks judul; tab
     Pemasukan/Pengeluaran/Semua sebagai tautan di header
     (blok ±1054) → dropdown Filter Jenis (assertSee teks menu +
     hidden jenis); label "Cari Transaksi" assertDontSee;
     anchor `<h2>Buku Kas</h2>` (1221, 1236) → tab; test baru:
     Semua memuat baris pemasukan manual dengan kolom lengkap;
     sidebar mode buku-kas tampil di rute buku-kas dan kosong di
     laba-rugi; modal pemasukan ada di tab pengeluaran (sebelum
     submit validasi peran tetap ditegakkan server).
   - `MasterDataTest` (assertion `class="judul-halaman"` 527,
     541, 551) → tab-judul-laman.
   - `StokTest` (anchor strpos `judul-halaman` 693, 717) → anchor
     baru wajib assert `!== false` lebih dulu (pitfall
     `strpos()==false` bernilai 0 sudah terdokumentasi di skill).
   - Suite lain yang me-render laman panel: grep
     `judul-halaman|Dari tanggal|Sampai tanggal|Cari Transaksi`
     di `tests/` sebelum eksekusi, sesudah perubahan harus 0
     hasil kecuali assertionDontSee yang disengaja.
3. Jalankan terfilter: `KeuanganTest`, `MasterDataTest`,
   `StokTest`, `DashboardTest`, `TransaksiHalamanTest` dengan
   invokasi container bergarda (skill). Suite penuh terakhir;
   bandingkan kegagalan dengan daftar pra-ada (BackupTest mkdir
   root-owned di host — jalankan lewat container; OTP throttle;
   hero-landing PengaturanTemaTest).
4. Verifikasi browser lokal (`local=true`, cookie sesi panel):
   - Geometri tab: rect tab vs rect kartu target (tab tengah:
     `left tab center == left kartu center ±1px`; garis bawah tab
     berhimpit border atas kartu ±2px via sampling piksel crop,
     bukan vision saja); tidak ada overflow horizontal di 1440px
     & 390px.
   - `.warung-aktif` kiri vs gap sidebar kanan: tinggi rect
     diukur dan dibandingkan (±2px).
   - Buku Kas: ketik di cari → tabel berubah tanpa klik;
     dropdown Filter Jenis berpindah jenis & tercentang benar;
     sidebar Tambah Pemasukan membuka modal di tab Semua;
     tombol Reset muncul saat cari terisi.
   - Screens
...[truncated 1890 chars]