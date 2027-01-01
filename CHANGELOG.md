# Changelog

Semua perubahan penting pada proyek ini dicatat di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/1.1.0/),
dan proyek ini memakai [Semantic Versioning](https://semver.org/lang/id/).

## [Belum Dirilis]

### Ditambahkan

- **Kartu metrik Ringkasan** (Omzet, Omzet Bersih, Laba Kotor, Laba Bersih) berkonsep tab: tab judul biru menonjol di sudut kanan atas kartu, panel nominal dikunci di kiri (±22%, nominal 20px satu baris), grafik mengisi sisi kanan, tinggi kartu 132px (mobile ≤720px menumpuk: nominal penuh di atas, grafik 150px).
- **Grafik Ringkasan mengikuti rentang tanggal terpilih** — preset maupun isian manual Dari/Sampai — bukan lagi selalu sebulan kalender dari awal bulan; label sumbu X maksimal 5 tanggal, dan rentang semua Rp0 tetap digambar di garis dasar dengan label `Rp0`.
- **Baris perbandingan periode sebelumnya di Ringkasan** saat tombol preset rentang ditekan: `▲ +7,4% (Rp12.500) vs 7 hari sebelumnya`; pembanding = periode sama panjang tepat sebelum rentang terpilih, pembanding Rp0 → hanya selisih rupiah tanpa persen, dan tanpa preset/isian manual baris ini tidak tampil.

- **Tab judul laman menempel di garis atas container pertama** di semua laman panel (judul lama `.judul-halaman` hilang; sub-judul dan tombol kembali tetap di baris kecil di atas container, tombol aksi pindah ke baris atas di dalam kartu, rata kanan). Beranda sambutan tidak berubah.
- **Filter tanggal tanpa label visual "Dari"/"Sampai"** di semua filter rentang (label kini hanya untuk screen reader, `.label-sr`), sehingga container filter lebih ramping.
- **Buku Kas: satu form filter** (rentang + cari menyatu). Label "Cari Transaksi" dihapus, tombol "Cari" menjadi dropdown **Filter Jenis** (ikon corong; Semua/Pemasukan/Pengeluaran); ketikan di kolom cari langsung men-submit (debounce 300ms) tanpa tombol. Tautan tab jenis di header dihapus.
- **Tabel "Semua" Buku Kas disamakan** kolomnya dengan tab Pemasukan/Pengeluaran (Tanggal, No. Transaksi, Kategori, Keterangan, Jumlah) dan kini **memuat pemasukan manual** (`LaporanService::bukuKasRentang()` menambah kunci `nomor`/`kategori` + baris pemasukan); pencarian di tab Semua kini juga cocok ke nomor & kategori.
- **Sidebar kanan Buku Kas** dengan gap atas setinggi nama warung di sidebar kiri, menu "Tambah Pemasukan" (admin) dan "Tambah Pengeluaran" (admin+gudang) bergaya sidebar kiri dan dipisah garis pemisah; klik membuka popup simpan yang sama dari tab mana pun (modal kini dimuat di semua jenis Buku Kas, controller menyediakan `kategoriPemasukan`/`kategoriPengeluaran`).

- **Riwayat Pembelian jadi sub-laman Inventaris + semua tambah stok tercatat sebagai Pembelian** — kolom `pembelians.sumber` (`manual`/`restok`/`stok_awal`, migrasi `2026_12_25_000003`) dan label asal di detail pembelian. Tombol "+ Stok" (dengan Harga Beli & Tanggal baru di popup) dan Tambah Produk dengan stok awal kini mencatat dokumen Pembelian lewat `PembelianService::catatStokMasuk`; sesuaikan stok tetap tidak membuat Pembelian. Tombol "Riwayat Pembelian" ditaruh di header Inventaris sebelah "Riwayat Stok", entri sidebar admin/gudang dihapus, dan tombol kembali di `/pembelian` mengarah ke Inventaris.
- **Kartu baca-saja "Pembelian Barang" di laman Pengeluaran** pada rentang tanggal yang sama (tanpa menulis ke `pengeluarans` supaya biaya tidak dobel hitung di Laba Rugi), lengkap dengan peringatan jangan mencatat kulakan ulang di form Pengeluaran.

- **Chatbot indikator tunggu** gelembung sementara "Sedang berpikir…" selama bot menyiapkan jawaban (streaming SSE dicabut karena kurang mulus); input tetap langsung kosong saat Enter dan dipulihkan bila gagal.
- **Chatbot ronde 2 — panel sesi dua kolom** (kiri daftar sesi, kanan percakapan), `Percakapan Baru`, dan **Hapus Riwayat** per sesi (sembunyi dari tampilan, arsip tetap tersimpan); konteks percakapan kini per sesi.
- **Pemilih 3 model NVIDIA** (`super-vl`, `lightning`, `ultra`) lewat dropdown, lepas dari combo `CHATBOT_MODEL` (legacy).
- **Aksi tulis lewat draf + konfirmasi**: tambah pemasukan/pengeluaran/master, chat WA pemasok, dan unduh laporan (PDF/Excel bertanda tangan), dengan pengecekan peran, draf kedaluwarsa 10 menit, dan konfirmasi `"ya"`/`"batal"` deterministik.
- **Chatbot Warungku** — menu `/chatbot` untuk semua peran (admin, kasir,
  gudang): tanya-jawab data warung aktif lewat 9Router (tool-calling
  read-only, model default `orchestrator`) dengan tiga alat: `ringkasan_warung`,
  `laporan_penjualan`, dan `baca_tabel` (whitelist 23 tabel, selalu
  difilter `warung_id`, tanpa kolom sandi/token/`google_id`/`remember_token`).
  Riwayat percakapan per pengguna per warung disimpan di tabel baru
  `chatbot_pesans` (migrasi `2026_12_15_000004`), tombol hapus percakapan,
  batas 2000 karakter, throttle 20/menit, loop tool maks 6 putaran; gagal
  gateway → pesan ramah tanpa balasan palsu. Config lewat
  `CHATBOT_BASE_URL`/`CHATBOT_API_KEY`/`CHATBOT_MODEL` (kunci hanya di server).
  Test `tests/Feature/ChatbotTest.php` (12 kasus).
- **Chatbot Warungku kini gelembung melayang kanan-bawah** di semua halaman panel (kecuali `/chatbot`), membuka panel percakapan tanpa reload (AJAX JSON), entri menu Chatbot di sidebar dihapus.
- **Animasi transisi halaman Home**. Keluar dari Home kini ditutupi garis
  putih vertikal yang turun dari atas (6 kolom beruntun di bawah top-bar),
  dan masuk ke Home dari halaman publik lain ditutupi garis toska yang
  naik dari bawah sampai menyentuh top-bar. Transisi hanya berlaku untuk
  navigasi Home ke halaman publik lain dan sebaliknya; tautan eksternal,
  unduhan, kombinasi tombol, dan pengguna `prefers-reduced-motion`
  dilewati tanpa animasi.
- **Backup & pulihkan warung** — menu admin `/backup`: backup manual dan
  otomatis harian (03:00, `warungku:backup-harian`, retensi 14 versi) ke
  arsip `.zip` terenkripsi AES-256 (`manifest.json`, `data/*.json`,
  `files/metode-bayar/*`, `SHA256SUMS`), tujuan **Backup lokal server
  Warungku** (`storage/app/backup-lokal`) dan **Google Drive** (OAuth per
  admin, folder "Warungku", scope `drive.file`, token terenkripsi). Tabel
  baru `backup_arsips` dan `backup_google_drives`; sandi arsip dari
  `WARUNGKU_BACKUP_PASSPHRASE` (tanpa fallback). Pulihkan hanya ke warung
  kosongan lewat transaksi DB dengan remap ID/FK, mempertahankan admin
  pemulih; batas 200 MB. Test `tests/Feature/BackupTest.php` (12 kasus).
- **Patch UI simpel v3** — master **Metode Bayar** (`/master/metode-bayar`,
  admin) dengan tabel `metode_bayars` (nama + kode unik) dan seeder Tunai,
  QRIS, Transfer, Kartu debit. Dropdown kasir dan validasi transaksi kini
  membaca tabel; kode lama dipertahankan supaya transaksi lama tetap
  terbaca. Kode tidak bisa diubah setelah dibuat.
- **Laman Riwayat Stok** (`/stok/riwayat`) dan **Riwayat Pembelian**
  (`/pembelian`) dengan entri sidebar, filter bulan/tahun, dan pagination.
- **Pintu input di Inventaris**: container Pembelian Barang (form + tombol
  Riwayat Pembelian), Simpan Pengeluaran, dan Simpan Pemasukan (admin).
- **Laman Pemasukan** (`/keuangan/pemasukan`) untuk mencatat uang masuk
  di luar penjualan kasir, dengan kategori dari master data.
- **Master Kategori Pengeluaran & Kategori Pemasukan**: kategori pengeluaran
  punya penanda "Prive" yang membuat pengeluaran tidak mengurangi laba.
  Kategori bawaan ikut di-seed (Transportasi, Gaji Karyawan, Sewa Tempat,
  Perawatan, Perlengkapan Toko, Lainnya, Prive; serta Penjualan, Lainnya,
  Prive untuk pemasukan).
- **Hak akses "Gudang"** (khusus admin yang membuat akunnya): read/write
  Produk & Stok, Pembelian, dan Supplier — sama seperti admin untuk
  menu-menu itu. Aksesnya: Beranda (read), Produk & Stok (read/write),
  Pembelian (read/write), dan Supplier (read/write). Menu yang tampil
  hanya empat itu; keuangan, retur, master data, dan karyawan tetap
  khusus admin.
- **Halaman master data** (khusus admin) untuk mengelola pilihan yang
  sebelumnya ditulis bebas sebagai teks di form produk:
  - **Kategori** — punya atribut "Kode Barang" 3 karakter (mis. "AAA").
  - **Satuan** — satuan dasar produk (pcs, kg, liter, dst).
  - **Satuan Kemasan** — satuan kemasan (karung, dus, renceng).
  - **Supplier** — nama, kode (auto "SUP-001"), telepon, alamat.
  Form Tambah Produk sekarang memakai dropdown dari halaman-halaman ini,
  bukan input string custom. Master data lama sudah ditautkan otomatis
  ke produk dan pembelian yang sudah tercatat.
- **Kode Barang produk terisi otomatis** dari Kode Barang kategorinya:
  kategori "AAA" memberi "AAA-001", "AAA-002", dan seterusnya. Admin tetap
  boleh mengubahnya manual.
- **Supplier otomatis di form Pembelian**: tiap baris barang menampilkan
  supplier dari produk yang dipilih. Satu pembelian boleh berisi barang
  dari beberapa supplier berbeda.
- **Riwayat Stok** di halaman Produk & Stok: container baru berisi seluruh
  catatan "Stok Masuk" dan "Stok Keluar" beserta produknya, jumlah, stok
  sesudahnya, keterangan, dan siapa yang melakukan. Paginasi riwayat
  terpisah dari daftar produk (`pageMutasi` vs `pageProduk`) supaya
  menggulir riwayat tidak menggeser halaman daftar produk.
- **Manajemen keuangan**: pencatatan pembelian ke supplier, pengeluaran
  operasional (listrik, transport, dll), dan prive (pengambilan uang pribadi
  pemilik) yang dipisah dari biaya usaha.
- **Laporan laba rugi**: omzet dikurangi harga pokok penjualan dan biaya
  operasional, sehingga pemilik melihat laba bersih, bukan hanya laba kotor.
- **Tutup buku harian (cash opname)**: kasir menghitung uang fisik di akhir
  hari, sistem mencatat selisih kas beserta alasannya.
- **Diskon** per nota dan **metode pembayaran** (tunai, QRIS, transfer, debit).
- **Retur penjualan**: mengembalikan sebagian barang dari satu nota tanpa
  membatalkan seluruh transaksi.
- **Multi-satuan** produk (pcs, dus, kg, liter) untuk kebutuhan sembako.
- **Pencarian produk di kasir** yang menampilkan saran saat mengetik, tidak
  lagi bergantung pada `datalist` bawaan browser.
- **Backup otomatis terjadwal** lewat cron container.
- Halaman **Buku Kas** untuk melihat seluruh arus uang masuk dan keluar.
- Perintah `make bersih` untuk mengosongkan data operasional (akun tetap ada)
  supaya alur bisa diuji dari nol tanpa menunggu `migrate:fresh`.
- **CHANGELOG.md** ini.

### Diubah

- **Tabel Buku Kas disatukan jadi satu renderer** (`keuangan/_tabel-buku-kas`) untuk ketiga jenis (Semua/Pemasukan/Pengeluaran); partial lama `_tabel-pemasukan`/`_tabel-pengeluaran` dihapus. Controller tetap memakai tiga query lama (pagination 25/20/penuh dipertahankan) tetapi memetakan baris ke kontrak ternormalisasi yang sama (`barisBukuKas`); variabel view lama (`pemasukans`, `riwayat`, `baris`) dipertahankan. Aksi per baris kini sesuai sumbernya di semua tab — di tab Semua baris pemasukan/pengeluaran manual memperoleh Hapus dan baris pembelian memperoleh Detail (sebelumnya tab Semua tanpa aksi); lencana Pembelian, lencana Prive, tombol PDF (khusus Semua), dan pesan kosong per jenis dipertahankan. Script tutup modal yang tadinya duplikat di kedua partial kini satu blok di `_buku-kas-tabel`.
- **UI lanjutan Beranda, Kasir, Inventaris, Anggota, Data Warung, dan Keuangan (dev)** — Beranda kini 4 container (Omzet, Omzet Bersih, Laba Kotor, Laba Bersih) dengan satu filter tanggal bersama di atas Omzet dan ikon submit segitiga ke kanan khusus Beranda; kartu tertumpuk di dasar viewport dan ruang tengah dibiarkan kosong; tiap kartu membuka grafik 31 titik bulan kalender (ungu hari ini, biru 7 hari sebelumnya, hitam lebih lama; hari yang belum dilewati kosong). Kedua sidebar panel fixed pada desktop; Kasir memindahkan Tutup Buku dan Riwayat Transaksi ke sidebar kanan dengan keranjang setinggi kolom kiri; Inventaris memindahkan kotak Stok Habis/Menipis ke sidebar kanan dan membuat Cari produk melebar penuh. Anggota dikelola di Konfigurasi Warung untuk admin/kasir/gudang dengan penjagaan minimal satu admin; `/users` menjadi 404. Data Warung menjadi parent menu <details> berisi 7 sub-laman; `/master/data-warung` menjadi 404. Keuangan punya laman kanonik Ringkasan, Laba Rugi, dan Buku Kas; query lama `?tab=laba-rugi|buku-kas` diarahkan 302 ke route kanoniknya, dan sidebar kanan kosong pada Keuangan serta Data Warung.
- **Isi laman Backup dipindah ke laman Konfigurasi Warung** — kode pemulihan, backup lokal server, Google Drive, daftar arsip, dan pulihkan dari arsip kini di `/warungku/{warung}/konfigurasi` (khusus admin warung); menu Backup di sidebar panel dan seluruh rute `/backup` dihapus.
- **Laman Pengeluaran & Pemasukan**: catatan dev dihapus; form Simpan jadi popup dengan tombol ＋ di bawah Riwayat; kartu Pembelian Barang digabung ke Riwayat Pengeluaran (tabel campuran, 20 entri/halaman dengan paginasi bernomor, baris pembelian hanya tautan Detail); kolom No. Transaksi ditambahkan di pengeluaran & pemasukan (migrasi 2026_12_27_000001, hanya diisi sistem).
- **Beranda jadi 5 baris metrik dengan filter rentang tanggal independen** (Transaksi, Omzet, Omzet Bersih, Laba Kotor, Laba Bersih) untuk semua peran; tiap baris memakai `partials.filter-rentang` dengan prefiks `<kunci>_` dan mempertahankan rentang 4 baris lain lewat input hidden. Kartu lama (Omzet/Transaksi/Laba Kotor Hari Ini, Jumlah Produk, ringkasan bulanan, Nilai Persediaan, Saran Pembelian, Perlu Perhatian, Terlaris Hari Ini, tabel Transaksi Terakhir) dan tombol "Mulai Transaksi" dihapus.
- **Sidebar kanan realtime di semua laman panel** — Stok Menipis (`stok ≤ stok_minimal`, termasuk stok habis, hanya nama produk), Terlaris Bulan Ini (maks 5), dan Transaksi Terakhir (maks 10) dihitung lewat View Composer `layouts.app`; tanpa warung aktif ketiganya kosong tanpa query.
- **Tombol "Keluar" di sidebar panel kini tautan ke Landing Page Warungku (`/`)** — tidak lagi POST logout ke halaman login, jadi sesi tidak diakhiri.
- **Inventaris & form produk**: tombol Pengeluaran/Pemasukan dihapus dari header laman Inventaris (keduanya tetap di sidebar); form Tambah/Ubah Produk kini satu input per baris — urutan Kode Barang, Kategori, Nama Produk, Supplier, Harga Jual, [Satuan Beli + Isi per Kemasan satu baris], Satuan Jual, Harga Beli, Stok Awal, Batas Stok Menipis.
- **Laman Backup patch 3** — tombol Salin & Ganti kode kembali ke luar kotak abu-abu kode aktif; semua kolom Daftar Arsip rata tengah kecuali Aksi (isi rata kanan, judul "Aksi" tetap tengah); status Sukses/Gagal tanpa lencana berwarna; Hapus jadi ikon tong sampah merah seukuran tombol unduh; tombol Pilih Berkas jadi ikon folder gaya Files Linux dengan nama berkas terpilih di sebelah kirinya (sebaris, terpotong halus/fading ke kanan bila kepanjangan); input Tambah Warung per-baris (Nama Warung lalu Kata Sandi Admin Panel); status "Terhubung sebagai email" di tengah antara judul Google Drive dan tombol Sync.
- **Laman Backup patch lanjutan** — tombol Salin & Ganti kode pindah ke dalam kotak kode aktif (abu) dengan warna ditukar (Salin putih, Ganti kode hijau); kartu "Backup lokal server Warungku" dan Google Drive jadi baris tunggal simetris tanpa garis bawah (status "Terhubung sebagai email" sebaris dengan judul, Sync putih, Putuskan hijau); kartu "Pulihkan dari arsip" kini satu form: input `.zip` ATAU Kode pemulihan lalu garis pemisah tebal, Warung Tujuan bersama (hidden `warung_id` di hasil cari), satu tombol Pulihkan — kode tanpa file memulihkan arsip sukses lokal terbaru; kolom Aksi tabel rata kanan dengan `Unduh`/`Unduh Drive` jadi ikon unduh (`aria-label` tetap).
- **Operasi laman Backup jadi ikon + tooltip "!"** — tombol Salin, Ganti kode, Backup sekarang, Sync ke Google Drive, Putuskan, dan Cari arsip jadi ikon SVG di kanan-atas baris masing-masing (teks lama dipindah ke `aria-label`/`title`); empat penjelas halaman/kartu pindah ke ikon `!` hover/focus; lebar pesan flash disamakan dengan kontainer 760 px; tombol pilih berkas jadi "Pilih Berkas" yang menampilkan nama berkas terpilih; unggah `.zip` tanpa kode kini dikenali lewat SHA-256 isi dengan cadangan nama berkas; tombol "+" di dropdown warung tujuan membuka panel untuk membuat warung baru (nama + sandi admin panel) tanpa reload; badge arsip gagal disingkat jadi "Gagal" dengan detail di `title`. Test `tests/Feature/BackupTest.php` jadi 30 kasus.
- **Chatbot: satu sumber model & arsip percakapan permanen** — `CHATBOT_MODEL` wajib diisi nama combo khusus 9Router tanpa default (kosong → pesan ramah, tanpa panggilan HTTP); tombol **Hapus riwayat** kini hanya menyembunyikan dari tampilan pengguna (`chatbot_pesans.disembunyikan_pada`, mulai percakapan baru) — baris tidak pernah dihapus dan FK cascade ke warung/pengguna dilepas (migrasi `2026_12_25_000001`), arsip tetap di database; JSON riwayat gelembung pindah ke `chatbot.riwayat.data`; test `ChatbotTest` jadi 24 kasus.
- **UI laman Backup dirapikan** — judul halaman sejajar kartu (masuk kontainer 760 px), judul kartu rata kiri, kode pemulihan dalam kotak monospace, tabel arsip 6 kolom (berkas+ukuran, tujuan singkat, tanggal/jam nowrap, pemicu berhuruf besar, aksi sejajar) dengan kartu tersusun di layar ≤720 px, konfirmasi Hapus, umpan balik "Tersalin", ukuran berkas/kuota ramah lewat helper `ukuran_berkas()`.
- **Font UI kini Google Sans** — seluruh UI dan halaman auth memakai Google Sans variable (`public/fonts/googlesans-variable-latin.woff2`, subset Latin, self-host tanpa CDN, SIL OFL 1.1 dengan `OFL-GoogleSans.txt`); aturan `*` warungku.css dan `body.halaman-auth` mengarah ke 'Google Sans' dengan fallback system-ui. Monospace (kode pemulihan/angka), PDF laporan, dan Struk tidak berubah. Berkas Inter lama dibiarkan di repo (tidak lagi dirujuk CSS).
- **Backup Warungku mandiri**: sandi platform `WARUNGKU_BACKUP_PASSPHRASE` dihapus total. Tiap warung punya kode pemulihan 52 karakter (32 byte acak → base32) yang tersimpan terenkripsi APP_KEY di tabel baru `backup_kodes` (migrasi `2026_12_15_000005`/`000006`) dan dipakai sebagai passphrase AES-256 arsip. Laman Backup menampilkan kode aktif + tombol Salin/Ganti kode + daftar kode sebelumnya; arsip lama tetap dipulihkan dengan kode lama. "Backup sekarang" dan job harian hanya menulis lokal; Google Drive diisi manual melalui tombol "Sync ke Google Drive". Pulihkan mencari arsip lintas warung dengan kode (session hanya menyimpan id baris kode), atau menerima unggahan `.zip` + kode. Retensi berubah dari 14 versi menjadi 90 hari (lokal + Drive) ditambah kuota lokal 2 GB per warung; baris gagal > 30 hari tetap dibersihkan. Opsi `--tujuan` pada `warungku:backup-harian` dihapus. Test `tests/Feature/BackupTest.php` jadi 21 kasus.
- **Filter rentang tanggal sama di empat laman**: field Dari–Sampai, 5 preset (31 Hari, Bulan ini, Hari ini, Minggu ini, 7 Hari), dan tombol ikon lensa yang sama seperti laman Keuangan kini dipakai juga di Laporan, Riwayat Pemasukan, Riwayat Pengeluaran, dan Riwayat Pembelian. Default awal–akhir bulan berjalan; tombol "Semua" dihapus; parameter lama `tanggal`, `periode`, dan `bulan`/`tahun` tetap diterima sebagai fallback. Export Excel/PDF Laporan mengikuti rentang (isi, label, dan nama file `laporan-YYYY-MM-DD_YYYY-MM-DD`).
- **Beranda**: sub-judul kartu ringkasan (nota di Transaksi Hari Ini, jumlah nota bulan ini, HPP, Prive, "Setelah biaya operasional", dan "Dihitung dari stok × harga beli") pindah ke ikon `!` dengan tooltip saat hover/focus; kalimat pembuka di kartu Saran Pembelian dihapus.
- **Tema dihapus total** (light-mode only): toggle tema gelap/terang hilang dari top-bar panel dan landing beserta skrip `_tema`, variabel CSS tema gelap, dan ikon bulan/matahari. Label "Warung" di atas nama warung pada sidebar juga dihapus.
- **Keuangan**: tombol preset rentang **Bulan ini** (tanggal 1 s.d. hari ini), **Hari ini**, **Minggu ini** (Senin s.d. hari ini) di antara field Dari dan Sampai; tombol **31 Hari** (hari ini − 31 hari s.d. hari ini) dan **7 Hari** (hari ini − 7 hari s.d. hari ini, literal rolling) mengapit deretan tombol preset; tombol **Tampilkan** jadi ikon kaca pembesar dengan lebar tetap; tanggal di field Dari/Sampai rata tengah; sub-judul kartu Ringkasan pindah ke ikon `!` dengan tooltip (teks lama dipertahankan); teks "Tutup Buku Hari Ini" di Ringkasan dan catatan Prive di Buku Kas dihapus; tombol Cetak di Laba Rugi & Buku Kas jadi ikon PDF di kanan-bawah container Perhitungan / Rincian Arus Kas.
- Tombol buka/tutup sidebar di navbar panel (sebelah teks Warungku) memakai logo Warungku `img/warungku-mark.svg` menggantikan simbol hamburger `☰`; fungsi buka-tutup sidebar tidak berubah.
- Tombol kembali pada 17 halaman diganti ikon panah kiri di sisi kiri judul (partial `partials/tombol-kembali`); teks lama dipindah ke `aria-label`/`title`.
- Field tanggal kustom di seluruh aplikasi (ikon kalender, tampil MM/DD/YY, kalender native, tidak bisa diketik manual) dan laman Keuangan kini memakai filter rentang tanggal Dari–Sampai menggantikan pilihan bulan.
- **Placeholder dropdown Kategori dikosongkan** di laman Pemasukan dan
  Pengeluaran: opsi kosong tidak lagi berteks "— pilih —" melainkan label
  kosong.
- **Koreksi UI laman usaha.** Pemasukan & Pengeluaran: urutan field
  Kategori (sempit) → Keterangan (paling lebar) → Tanggal → Jumlah
  (`Rp.` + titik ribuan, integer saja) → tombol ikon simpan; filter riwayat
  jadi satu field Tanggal rata kanan; judul tanpa "— Semua" dan subjudul
  dihapus. Riwayat Pembelian memakai filter Tanggal yang sama.
  Anggota: tombol simpan ikon, oval peran seragam, subjudul dihapus.
  Inventaris: tombol Cari ikon, field Cari lebih pendek, Status Stok lebih
  lega, subjudul dihapus. Data Warung: tombol Back di laman master,
  subjudul dihapus, Kategori Produk jadi tabel inline dengan kode barang,
  tombol tambah seragam kotak Plus, Metode Bayar jadi tabel vertikal.
  Keuangan: filter satu field Bulan (`input month`) di Ringkasan, Laba
  Rugi, dan Buku Kas; jarak Cetak dan judul panel dirapikan. Beranda:
  baris tanggal dihapus.
- **Keuangan jadi log murni.** Laman Pemasukan dan Pengeluaran hanya
  menampilkan riwayat per bulan; form pencatatan pindah ke Inventaris.
  Rute POST lama dihapus, rute hapus log tetap.
- **Produk & Stok berganti nama menjadi Inventaris** di sidebar (admin &
  gudang), judul laman, pesan Kasir, dan deskripsi peran karyawan. Laman
  `/stok` kini grid 50–50: daftar stok di kiri, form pembelian/pengeluaran/
  pemasukan di kanan.
- **Sidebar dirapikan**: Kategori Pengeluaran dan Kategori Pemasukan pindah
  ke blok Administrasi; Riwayat Stok dan Riwayat Pembelian ditambahkan di
  bawah Inventaris (flat, bukan dropdown). Highlight diperbaiki agar tepat
  satu menu menyala per laman.
- **Prive di Kategori Pengeluaran** tidak lagi berupa checkbox: flag
  `adalah_prive` dipaksa dari nama kategori (`prive`), dan lencana hanya
  tampil di baris itu.
- **Kasir**: kolom Tutup Buku mengikuti tinggi kolom kiri (grid stretch),
  kolom kanan tetap sticky.
- **Riwayat Stok** pindah dari bawah `/stok` ke laman sendiri; tombol
  "Riwayat Stok" ada di judul Inventaris.
- **Alur harian disederhanakan (P0+P1).** Konten mengisi penuh ruang di
  samping sidebar (batas 1200px dihapus). Sidebar ditata ulang: menu umum
  Beranda/Kasir/Laporan; blok Keuangan berisi Keuangan, Pemasukan,
  Pengeluaran, Kategori Pengeluaran, Kategori Pemasukan; blok Administrasi
  berisi Manajemen Karyawan, Produk & Stok, Kategori Produk, Satuan, Pemasok;
  blok Gudang berisi Produk & Stok, Pengeluaran, Pemasok.
- **Tutup buku pindah ke laman Kasir** sebagai kolom kanan (70%–30%).
  Laman `/tutup-buku` dan entri sidebar-nya dihapus; riwayat tutup buku tidak
  lagi ditampilkan. Laman Riwayat Transaksi kini hanya punya tombol panah
  kembali ke Kasir.
- **Pembelian digabung ke laman Pengeluaran**: form pembelian, riwayat
  pembelian, detail, dan pembatalan tetap tersedia tanpa membuat baris
  `pengeluarans` ganda. Rute `/pembelian` (index/create/store) dihapus;
  `pembelian.show` dan `pembelian.batal` dipertahankan. Pengeluaran dan
  pembelian bisa dicatat admin maupun gudang.
- **Field "Jenis" pengeluaran dihapus** dan diganti kategori master data.
  Prive sekarang ditentukan oleh flag kategori (`adalah_prive`), sehingga
  laporan tetap memisahkan prive dari biaya usaha.
- **Satuan Kemasan digabung ke laman Satuan** dalam grid dua kolom. Rute
  lama `/master/satuan-kemasan` menjadi redirect 302 ke `/master/satuan`.
- **Struktur keuangan disederhanakan: 5 → 3 laman.** Laman Keuangan kini
  memuat tiga tab (Ringkasan, Laba Rugi, Buku Kas) di satu rute
  `/keuangan?tab=…` dengan satu filter periode bersama; rute lama
  `/keuangan/laba-rugi` dan `/keuangan/buku-kas` kini redirect 302 dengan
  bulan/tahun tetap terbawa. Sidebar bagian Keuangan jadi 3 tautan
  (Keuangan, Pembelian, Pengeluaran).
- **Form pembelian baru jadi modal** di laman Pembelian (elemen `<dialog>`,
  dirender server-side); halaman `/pembelian/create` tetap sebagai fallback.
  Modal terbuka otomatis saat validasi gagal dengan isian dipulihkan.
- **Pengeluaran dan Ringkasan dipadatkan**: form pengeluaran satu baris;
  baris tiga tombol besar di Ringkasan diganti tautan cepat "Catat" di panel
  terkait dan tautan Tutup Buku kecil. Seluruh data, laporan, perhitungan,
  dan tombol cetak tetap tersedia. Rencana: `docs/RENCANA-UI-SIMPEL-v2.md`.
- **Tema UI direstyle lengkap**: palet minim hitam, putih, dan toska
  (`#0D9D8D`) mengikuti tema aplikasi Invoizy. Navbar toska, sidebar putih
  dengan item aktif tint, kartu radius 16px dengan bayang sangat lembut,
  tombol utama toska radius 12px. Warna biru dan kuning dihapus; merah
  hanya untuk pesan error dan tombol hapus. Fungsionalitas tidak berubah
  — hanya `warungku.css` dan warna inline di beberapa view.
- **Format rupiah seragam di seluruh aplikasi**: "Rp 100.000,00" (dengan
  desimal, dua angka di belakang koma). Sebelumnya formatnya campuran —
  sebagian "Rp 100.000", sebagian "Rp 100.000,00". Semua tampilan kini
  memakai helper `uang()` yang sama.
- **Input nominal rupiah terformat otomatis**: field "Uang Diterima" dan
  "Diskon" di Kasir, harga beli/jual di form produk, harga beli di
  form Pembelian, dan "Uang Fisik" di Tutup Buku. Saat diketik muncul
  pemisah ribuan ("100.000"), saat selesai mengetik berubah jadi
  "Rp 100.000,00". Angka yang dikirim ke server tetap angka polos.
- **Nama master data memakai huruf awal besar**: "dus" tersimpan jadi
  "Dus", "botol" jadi "Botol", "toko adi" jadi "Toko Adi".
- **Halaman Detail Produk jadi read-only**: container "Tambah Stok (Barang
  Datang)" dan "Penyesuaian Stok (Stok Opname)" dihapus, supaya tidak ada
  dua jalan untuk mengubah stok yang bisa saling bertentangan. Informasi
  kategori, supplier, satuan kemasan, dan batas stok menipis ditambahkan.
- **Sidebar**: posisi "Pengeluaran" dan "Pembelian" ditukar. Menu untuk
  peran Gudang ditampilkan terpisah di sesi "Gudang".
- **Kode Barang** menggantikan nama "Barcode" di form produk. Nilainya
  terisi otomatis dari Kode Barang kategori ("AAA-001") dan bisa diubah
  manual oleh admin.
- **Halaman Kasir**: field "Pilih Produk" dipindah ke card sendiri di
  ATAS card "Keranjang", dan labelnya diubah dari "Cari nama atau barcode"
  menjadi "Pilih Produk". Deskripsi "Pilih produk untuk melihat sisa
  stok" dihapus. Tombol nominal cepat (Uang pas, 5.000, 10.000, 50.000,
  100.000) dihapus dari form pembayaran.
- **Halaman Pembelian**: container "Info Pembelian" dihapus. Isinya
  (Tanggal & Keterangan) pindah ke card tersendiri, dan Supplier jadi
  kolom otomatis per baris barang.
- **Sidebar**: posisi "Riwayat Transaksi" dan "Produk & Stok" ditukar.
  Menu Kategori, Satuan, Satuan Kemasan, dan Supplier ditambahkan di bawah
  "Manajemen Karyawan" (khusus admin).
- `make bersih` sekarang mempertahankan master data (kategori, satuan,
  satuan kemasan, supplier) — bukan hanya akun. Master data adalah
  konfigurasi, bukan data operasional: menghapusnya membuat form produk
  tidak punya pilihan sama sekali.
- **Lebar konten seragam di semua halaman utama** (Kasir, Riwayat Transaksi,
  Produk & Stok, Laporan, Tutup Buku): seluruh isi dibungkus satu wadah
  `.lebar-tetap` dengan lebar maksimum 1200px dan dipusatkan. Sebelumnya
  konten melebar mengikuti ukuran layar, sehingga di monitor besar muncul
  ruang kosong yang lebar di sisi kanan halaman.
- **Halaman Kasir jadi satu kolom**: container "Pilih Produk" dihapus dan
  input pencarian produk + jumlah dipindahkan ke dalam baris `<tfoot>` tabel
  keranjang, tepat di bawah daftar "PRODUK". Satu baris, satu kartu.
- **Halaman Produk & Stok dibalut dalam satu container "Stok"**: ringkasan
  stok habis/menipis, filter, dan tabel produk kini berada dalam satu
  kartu, bukan tersebar di beberapa container terpisah.
- `composer.json` memakai nama dan deskripsi proyek yang sebenarnya, bukan
  lagi metadata skeleton Laravel.
- Seeder mencatat stok awal sebagai mutasi stok, bukan menulis kolom langsung,
  agar aturan "setiap perubahan stok punya jejak" berlaku juga untuk data contoh.
- Beranda menampilkan ringkasan keuangan bulanan (omzet bersih, laba kotor,
  biaya operasional, laba bersih), nilai persediaan, kas yang seharusnya ada
  hari ini, dan saran pembelian untuk barang yang menipis.
- Navigasi sidebar ditambah menu Keuangan (Ringkasan, Laba Rugi, Buku Kas,
  Pengeluaran, Pembelian) dan Tutup Buku.
- Tutup buku boleh dibuka kasir karena itu pekerjaan akhir shift, bukan
  wewenang pemilik. Laba rugi dan buku kas tetap khusus admin.

### Dihapus

- Tombol ＋ di kepala tabel Pemasukan/Pengeluaran Buku Kas — tambah transaksi kini hanya lewat menu sidebar kanan (popup yang sama). Listener JS pemicunya ikut dihapus; tombol ＋ master data (`_tabel-inline`) tidak berubah.
- Baris bawah dan garis bawah pada tab judul laman: tab diperbesar (padding 44px, tinggi terkunci 36px), sudut bawahnya siku 90 derajat, dan override `.kartu > h2.tab-judul-laman` mematikan gaya judul kartu lama yang dulu membuat garis bawah muncul dan teks title terangkat. Baris cari Buku Kas kini baris sendiri di bawah filter tanggal (`.baris-cari-bukukas`), tidak lagi sebaris dengan rentang.
- Rute POST `/keuangan/pengeluaran` dan `/keuangan/pemasukan`, beserta
  `KeuanganController::simpanPengeluaran`, `simpanPembelian`, dan
  `simpanPemasukan`.
- Container form "Simpan Pengeluaran" dan "Simpan Pemasukan" dari laman
  keuangan; container "Catat Pembelian Barang" dan "Riwayat Pembelian" dari
  laman Pengeluaran.
- Checkbox dan kolom "Prive" di laman Kategori Pengeluaran.

### Diperbaiki

- **Judul sub-laman Data Warung tidak dobel lagi**: `<h3>Daftar …</h3>` di dalam container dihapus dari semua sub-laman (Satuan Jual/Beli, Kategori Produk/Pengeluaran/Pemasukan lewat `_tabel-inline`, Metode Bayar, Pemasok) — yang tersisa hanya tab judul laman di garis atas kartu. Tombol tambah Metode Bayar ("+ Tambah Metode Pembayaran") dan Pemasok ("+ Tambah Pemasok") diubah menjadi ikon "＋" gaya `tombol-tambah-baris` (36×36, sama seperti sub-laman lain); label lengkap tetap sebagai `aria-label`/`title`. Laman Kasir: label di atas input "Pilih Produk" dan "Jumlah" tidak tampil lagi (sr-only); grid Kasir mengisi seluruh laman sejak awal (`.isi` flex column, grid `flex:1` — menu bersyarat seperti "Uang Diterima" tetap bekerja di dalamnya); dua tombol panah stepper jumlah menempel tanpa gap dan membagi tinggi input 38px secara rata.
- **Judul tab Kategori Pengeluaran & Kategori Pemasukan** sebelumnya menampilkan kode Blade mentah (`{{ $judul }}`) karena `kategori-keuangan.blade.php` mengirimnya sebagai string literal; kini variabel `$judul` yang benar, dan test mengunci tab berisi teks jadi.
- **Laman Kasir tidak memakai tab judul**: tab “Kasir” di kartu Pilih Produk dihapus dan kartunya rata biasa (tanpa kelas `kartu-bertabs`/margin atas tab), sejajar kartu Keranjang.
- **Notifikasi sukses tidak lagi menggeser baris judul halaman**. Blok
  flash (`pesan sukses`/`galat`/`info` + daftar kesalahan validasi) yang
  dulu dirender layout di atas `@yield('konten')` — sehingga saat pesan
  muncul baris judul/navigasi (`Pemasok`, `+ Tambah Pemasok`, dst.) ikut
  terdorong ke bawah — kini di-include lewat `partials/pesan-global`
  tepat SETELAH `.judul-halaman` di semua 27 laman panel. Baris judul
  tetap di posisi semula; pesan cukup tampil di bawahnya. Test
  `MasterDataTest::test_pesan_sukses_tampil_di_bawah_baris_judul` dan
  `test_pesan_sukses_laman_kategori_di_bawah_baris_judul` mengunci urutan
  judul → pesan → konten.
- **Tabel Pemasok ramping + popup detail lengkap**. Tabel luar kini hanya
  4 kolom inti (Kode, Nama, Produk, Aksi); kolom Email, Telepon, Alamat
  tidak lagi ditampilkan default (sebelumnya alamat/email panjang
  memaksa tabel melebar 863 px di wadah 714 px sehingga muncul gulir
  horizontal). Di kanan tombol hapus (`−`) ditambah tombol titik tiga
  (`⋯`) `data-detail-supplier` yang membuka popup (`role="dialog"`,
  `aria-modal`) berisi semua atribut pemasok secara penuh (alamat
  membungkus, `overflow-wrap: anywhere`, tanpa terpotong). Tombol
  edit/pena per field kini hanya ada di popup (edit inline AJAX ke
  endpoint `supplier/{id}/field` tetap jalan; mengubah Nama di popup
  menyamakan sel Nama di tabel). Test
  `MasterDataTest::test_tabel_pemasok_empat_kolom_dan_detail_di_popup`
  mengunci empat kolom, absenya pena di tabel luar, dan kelengkapan
  popup.
- **Sidebar panel ikut tergulir bersama halaman**. Sidebar admin/kasir dulu
  anak flex biasa yang melar setinggi halaman, sehingga menu menghilang ke atas
  saat halaman panjang (mis. laman Backup) digulir. `.sidebar` kini
  `position: sticky; top: 60px; height: calc(100vh - 60px); overflow-y: auto`:
  menu menempel di bawah navbar dan tetap terlihat penuh; di layar pendek menu
  digulir di dalam sidebar, di HP (`position: fixed; top: 60px; bottom: 0`)
  tingginya `auto` agar tetap sampai dasar layar.
- **Unggah backup ke Google Drive selalu gagal (parseError)**. `GoogleDriveBackup::unggah()`
  dulu mengirim body multipart ke `www.googleapis.com/drive/v3/files` lewat `Http::attach()`
  (multipart/form-data) yang ditolak Google dengan `400 Invalid JSON payload received`;
  kini memakai host unggah `https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart`
  dengan body `multipart/related` yang disusun manual (bagian metadata JSON + bagian berkas
  `application/zip`). Assertion test baru mengunci URL dan `Content-Type: multipart/related; boundary=…`.
- **Geser beranda patah-patah**. Carousel horizontal 5 layar di laman
  beranda kini lebih mulus: lebar wadah dicache (tidak dibaca ulang tiap
  frame), drag mouse ditulis lewat rAF sekali per frame, snap tidak lagi
  bertabrakan dengan smooth scroll (snap dimatikan selama animasi lalu
  dikembalikan lewat `scrollend`/timeout), indikator tidak lagi di-toggle
  ulang bila indeksnya sama, dan gradien dipindah dari track 500%
  (`.beranda-zona-toska::before`) ke wadah geser (`.beranda-layar-bungkus`).
- **Teks layar 2 beranda tertutup elips**. Elips tepi panel (`.layar-2-kanan::before`)
  menjorok 88 px ke dalam panel padahal padding kiri panel 48 px (mobile: tonjolan
  atas 56 px vs padding atas 24 px), sehingga 40 px pertama judul dan teks butir
  tertutup elips di tema terang maupun gelap. Anak panel kini dinaikkan di atas
  elips (`position: relative; z-index: 1`) tanpa menggeser tata letak.
- **Halaman Edit Produk 500 (TypeError)**. Relasi `kategori()` pada model
  Stok bertabrakan dengan kolom teks `kategori`: Eloquent mencari atribut
  lebih dulu, jadi `$produk->kategori` mengembalikan string, bukan objek
  relasi — dan `kodeBarangOtomatis()` yang menerima `?Kategori` melempar
  TypeError. Relasinya sekarang bernama `kategoriRelasi()`.
- **Pagar pengaman test bisa menghapus data dev/live**. `RefreshDatabase`
  menjalankan `migrate:fresh` (menghapus SEMUA tabel) pada database yang
  belum di-migrate, dan guard yang menolak test non-test baru dijalankan
  SETELAH itu. Satu perintah `php artisan test` tanpa
  `DB_DATABASE=warungku_test` bisa jadi menghapus seluruh data dev.
  Sekarang guard dicek lebih dulu, sebelum database disentuh sama sekali.
- **Menu navigasi menutupi isi halaman di layar ponsel**. Sidebar di bawah
  721px menjadi menu slide-in, tapi tidak pernah disembunyikan secara default,
  jadi ~70% halaman tertutup dan tidak bisa dibaca sampai tombol hamburger
  ditekan. Sekarang menu tertutup secara default, muncul dengan tirai gelap
  di belakangnya, dan tertutup lagi saat menu dipilih atau tirai diklik.
- **Daftar saran produk di kasir terpotong** setelah input produk dipindah
  ke dalam tabel keranjang. Daftar saran memakai `position: fixed` dengan
  posisi dihitung dari kotak layar input, jadi tetap menempel di bawah
  input meski halaman digulir.
- Halaman **Kasir 500** karena directive Blade salah sintaks. Daftar produk
  dirakit langsung di view dengan `@json($produk->map(fn ($p) => [...]))`;
  Blade mengurai `=>` dan `[` sebagai directive-nya sendiri sehingga hasilnya
  "Unclosed '[' on line 230". Sekarang logikanya dipindah ke controller dan
  view hanya menerima variabel jadi.
- Blade juga mem-proses directive yang hanya **tertulis di dalam komentar**
  pada blok `<script>`. Catatan penjelasan dipindahkan ke luar blok script.
- Nomor nota memakai komponen acak sehingga dua transaksi pada detik yang sama
  tidak lagi gagal karena unique index.
- Penyimpanan transaksi dibungkus database transaction dengan penguncian baris,
  sehingga stok tidak bisa minus saat dua kasir menjual bersamaan.
- Harga selalu diambil dari database, bukan dari kiriman browser.
- Login menerima username maupun email, dan pesan kesalahan benar-benar tampil.
- Migrasi `transaksis` dibuat idempoten: MySQL tidak bisa me-rollback DDL, jadi
  migrasi yang gagal di tengah dulu meninggalkan kolom setengah jadi dan tidak
  bisa dijalankan ulang selamanya.
- Rute `/stok/create` didaftarkan sebelum `/stok/{stok}` agar tidak dianggap id
  produk.
- `make backup` memakai `--no-tablespaces` sehingga tidak lagi mencetak
  "Access denied ... PROCESS" sambil menghasilkan file yang tampak berhasil.
- Kolom `kas_seharusnya` pada `tutup_bukus` diubah dari unsigned ke signed.
  Nilai kas bisa negatif (pengeluaran lebih besar dari penjualan), dan versi
  lama menolaknya dengan "Out of range value" tepat di hari yang paling perlu
  dicatat.
- Seeder tidak lagi menimpa kolom `stok` produk yang sudah ada. Sebelumnya
  setiap `db:seed` mengembalikan stok ke 0 dan memusnahkan penjualan yang
  sudah tercatat; sekarang aman dijalankan berulang.
- Tutup buku menolak disimpan tanpa alasan kalau uang fisik tidak sama
  dengan yang seharusnya. Selisih tanpa penjelasan tidak bisa ditelusuri.

### Keamanan

- 26 kerentanan pada 8 paket dependency diperbaiki (Laravel, Guzzle,
  CommonMark, Flysystem, PHPSpreadsheet, Symfony). `composer audit` kini bersih.

### Diubah

- Hapus produk yang punya riwayat pembelian kini ditolak dengan pesan jelas (bukan error 500 dari FK).
- Konversi harga beli kemasan ke satuan dasar diperbaiki di `PembelianService` (qty satuan dasar, `harga_beli` per satuan dasar, subtotal tetap qty input × harga input).
- Tautan Ringkasan ("Catat" Pengeluaran → `keuangan.pengeluaran`, "Kelola" Pembelian → `pembelian.index`) dan tombol Beranda ("Catat pembelian" → "Tambah stok") dirapikan; pembatalan pembelian kembali ke `/pembelian`.

## [1.0.0] - 2026-10-19

Versi pertama yang bisa dijalankan: aplikasi kasir untuk warung dengan
pengelolaan produk dan stok, pencatatan penjualan tunai, cetak struk, dan
laporan penjualan.

### Ditambahkan

- Docker Compose terpisah untuk development (`:8010`, database `warungku_dev`)
  dan live (`:8011`, database `warungku`, MySQL tidak dipublikasi ke host).
- Dockerfile multi-stage: kode di-mount saat dev, disalin ke image saat live.
- Database test terpisah (`warungku_test`) dengan pengaman di `tests/TestCase.php`
  yang menolak berjalan bila nama database bukan database test.
- `Makefile` untuk operasi harian: `up`, `test`, `fresh`, `backup`, `restore`,
  `live-*`.
- Migrasi tabel `stok` (sebelumnya tidak ada, aplikasi tidak bisa dijalankan).
- Tabel `stok_mutasis`: riwayat setiap perubahan stok beserta alasannya.
- Kolom audit pada `transaksis`: `user_id`, `dibatalkan_pada`, `dibatalkan_oleh`.
- Halaman Kasir dengan keranjang, validasi stok, dan tombol uang pas.
- Halaman Struk yang bisa dicetak (terpisah dari layout, hasil cetak bersih).
- Halaman Riwayat Transaksi dengan filter tanggal dan nomor nota.
- Pembatalan transaksi oleh admin: stok dikembalikan, nota ditandai batal,
  pelaku dicatat. Riwayat tidak pernah dihapus.
- Tambah stok (barang datang) dan penyesuaian stok (stok opname) dengan alasan
  wajib.
- Laporan penjualan: omzet, laba kotor, produk terlaris, export Excel dan PDF.
- Manajemen karyawan lengkap: tambah, ubah, hapus, ganti sandi, jaga agar
  minimal satu admin tersisa.
- Peringatan stok menipis dan stok habis di beranda.
- Rate limit login (5 percobaan per menit).
- 43 test fitur (158 assertion) yang mengunci perilaku kritis.
- `README.md` dengan instruksi instalasi, peta environment, dan peta aplikasi.

### Diubah

- CSS dipindah dari inline di setiap view menjadi `public/css/warungku.css`.
- Struktur view dirapikan per modul (`stok/`, `transaksi/`, `laporan/`, `users/`).

### Dihapus

- Template Mega Able 13 MB di `public/assets/` (nol referensi dari view mana pun).
- `public/index.html` (halaman demo template), `welcome.blade.php` bawaan Laravel.
- `KasirController` (menunjuk view yang sudah dihapus), model `Produk` (duplikat
  `Stok` dan tidak dipakai).
- `package.json`, `vite.config.js`, `resources/css`, `resources/js`: proyek tidak
  memakai Node maupun Tailwind.

### Diperbaiki

- `User::$fillable` tidak memuat `username` dan `role`, sehingga kedua kolom
  dibuang diam-diam saat membuat akun.
- `DatabaseSeeder` gagal total karena `username` NOT NULL tanpa default.
- `UserController` tidak punya method `edit()`/`update()` padahal route-nya
  terdaftar.
- `Route::resource('transaksi')` mendaftarkan 7 route padahal controller hanya
  punya 2 method.
- `detail_produk` ter-encode dua kali (kolom string + cast array + json_encode).
- `IsAdmin.php` punya blok `namespace` dan `use` ganda di tengah file.
- `LaporanController` memakai `YEAR()` yang hanya ada di MySQL.
- Flash message di `transaksi.blade.php` ditaruh di luar `@section` sehingga
  tidak pernah dirender.

[Belum Dirilis]: https://example.com/compare/v1.0.0...HEAD
[1.0.0]: https://example.com/releases/tag/v1.0.0
