# RENCANA — Rapikan UI Laman Backup Warungku (2026-12-25)

**Status:** SELESAI — disetujui & dieksekusi 25 Des 2026 (commit `a0548d9`), ter-deploy live Maine-S01 (rebuild image; CSS publik memuat blok "Laman Backup (rapi 2026-12-25)",
`/` 200, `/backup` 302), `BackupTest` 23 kasus / 197 asersi lulus. 3 ronde fix sempit: tombol Aksi sejajar + bidang form selebar kartu, pemenggalan kode di HP hanya di tanda hubung, kolom Tujuan nowrap.
**Laman:** `/backup` (panel warung, admin) — generasi backup mandiri (live Maine-S01 sejak 25 Des 2026).
**Berkas tampilan:** `resources/views/backup/index.blade.php` (266 baris) + `public/css/warungku.css`.

## 1. Temuan (diukur di dev, 1280×900, terlogin admin warung 1)

| # | Terukur | Masalah |
|---|---|---|
| 1 | `.judul-halaman` x=234 lebar 1007; `.kontainer-patokan` x=358 lebar 760 | Judul "Backup" rata kiri, kartu terpusat → poros kiri tidak sejajar |
| 2 | `h3` tiap kartu `text-align: center` (dari `.kontainer-patokan > .kartu > h3`), isi kartu rata kiri | Dua poros visual bertabrakan |
| 3 | Tombol `Salin` + `Ganti kode` baris `form-baris` margin 0, lalu `.pesan.info` langsung di bawahnya | Menempel; dua paragraf berbeda ("Kode ini dipakai untuk mengenkripsi…" dan "Kode ini diperlukan untuk memulihkan…") mengulang hal yang sama |
| 4 | Kode 52 karakter = satu baris 575×16 px tanpa kotak | Rapuh di layar sempit, sulit dibaca/disalin |
| 5 | Tabel 7 kolom dalam 714 px: berkas 173 px (3 baris), tujuan 114 px (3 baris), waktu 92 px (pecah `25-12-` / `2026` / `10:59:58`), ukuran 82 px (2 baris) | Kolom sesak, teks terpotong buruk |
| 6 | `.aksi-baris` **tidak punya aturan CSS** (grep = 0); tombol Unduh + Hapus tersusun vertikal (64×54) | Tombol menumpuk, tinggi baris membengkak |
| 7 | Teks mentah: `20.668 byte dari 2.147.483.648 byte kuota`, pemicu `otomatis`/`manual`, waktu `25-12-2026 10:59:58` | Kurang ramah dibaca |
| 8 | Tombol `Hapus` langsung submit (tanpa konfirmasi); tombol `Salin` tanpa umpan balik | Risiko salah hapus; pengguna tidak tahu salinan berhasil |
| 9 | HP 390 px: `.tabel-bungkus` 288 px, tabel 608 px | Arsip harus digeser horizontal |

## 2. Keputusan pemilik (dari clarify 25 Des 2026)

| Isu | Keputusan |
|---|---|
| Lebar & perataan | **Tetap 760 px (patokan P1)**; judul halaman dipindah ke dalam `.kontainer-patokan` agar sejajar kiri dengan kartu |
| Tabel arsip | **6 kolom**: Berkas (nama + ukuran), Tujuan, Waktu, Pemicu, Status, Aksi sejajar horizontal |
| Format teks | **Ramah**: ukuran KB/MB, kuota `2,0 GB`, pemicu `Otomatis`/`Manual`, waktu `25 Des 2026 · 10:59` |
| Tambahan (semua dipilih) | konfirmasi Hapus; umpan balik `Tersalin`; kartu Kode pemulihan dirapikan (kotak monospace + satu paragraf); HP: arsip jadi kartu tersusun |

## 3. Rancangan perubahan

### 3.1 Kerangka halaman
- `<div class="judul-halaman">` dipindah **ke dalam** `.kontainer-patokan` (sebelum kartu pertama), isi `h2` "Backup" + `p` kecil "Kelola arsip, kode pemulihan, dan Google Drive." — halaman lain tidak tersentuh.
- Tiap `.kartu` di laman ini diberi kelas tambahan `kartu-backup`; CSS scoped:
  `.kontainer-patokan > .kartu.kartu-backup > h3 { text-align: left; }`
  (aturan global `.kontainer-patokan > .kartu > h3 { text-align: center }` dibiarkan, dipakai laman lain).
- Jarak konsisten: `.kartu-backup .form-baris { margin-top: 14px; }`, `.kartu-backup > p { margin-bottom: 10px; }`.

### 3.2 Kartu "Kode pemulihan"
- Satu paragraf penjelasan: "Kode ini mengenkripsi arsip dan diperlukan untuk memulihkannya. Simpan di tempat aman." (dua `p` lama digabung; `.pesan.info` dihapus).
- Kode dalam kotak `.kotak-kode` (baru): `background: var(--latar-lembut); border: 1px solid var(--garis); border-radius: 8px; padding: 12px 14px; font-family monospace; font-size: 13.5px; letter-spacing: .04em; word-break: break-all;` + label kecil redup "Kode pemulihan aktif" di atasnya.
- Tombol `Salin` + `Ganti kode` sejajar (`.form-baris`), `Salin` memberi umpan balik teks tombol menjadi "Tersalin" selama 2 detik lalu kembali "Salin" (`aria-live="polite"` pada tombol; tanpa mengubah `navigator.clipboard` + fallback yang sudah ada).
- Tabel "Kode sebelumnya" tetap; kolom tanggal pakai format ramah, kode pakai `.kotak-kode` variabel kecil (`font-size: 12.5px`).

### 3.3 Kartu "Backup lokal server Warungku"
- Baris status: `Arsip lokal: 2 arsip · 20,2 KB dari 2,0 GB kuota` (helper baru `ukuran_berkas()`), tanpa angka byte mentah.
- Tombol `Backup sekarang` tetap.

### 3.4 Kartu "Google Drive"
- Status jadi pill `lencana`: `Terhubung` (biru) / `Belum terhubung` (abu) + `sebagai <strong>email</strong>` saat terhubung.
- Baris `N arsip belum tersinkron` dipertahankan (redup kecil).
- Tombol `Sync ke Google Drive` (utama) + `Putuskan` (abu) sejajar; saat belum terhubung tombol `Hubungkan Google Drive`.

### 3.5 Kartu "Daftar Arsip" — tabel 6 kolom
| Kolom | Isi |
|---|---|
| Berkas | nama berkas (`.kecil`, `word-break: break-word`) + baris kedua redup: ukuran (`10,1 KB`) |
| Tujuan | label pendek: `Lokal server` / `Google Drive` (`white-space: nowrap`) |
| Waktu | baris 1 `25 Des 2026` (`translatedFormat('d M Y')`), baris 2 redup `10:59` (`format('H:i')`) — sel `white-space: nowrap` |
| Pemicu | `Otomatis` / `Manual` (`ucfirst`) |
| Status | `lencana biru` sukses; `lencana abu` gagal + `title` pesan lengkap (potong 40 char seperti sekarang) |
| Aksi | `Unduh`/`Unduh Drive` + `Hapus` **sejajar horizontal**; `.aksi-baris { display: inline-flex; gap: 6px; align-items: center; white-space: nowrap; }` (kelas ini sekarang tanpa CSS, dipakai juga di laman lain → aturan baru global yang aman: hanya membuat deretan tombol sejajar). `Hapus` pakai `data-konfirmasi="Hapus arsip ini? Tindakan tidak bisa dibatalkan."` + `onsubmit="return confirm(this.dataset.konfirmasi)"`. |
- **HP ≤720 px:** tiap baris tabel dirender sebagai kartu tersusun: `<tr>` tetap, tetapi CSS `@media (max-width: 720px)` pada `.tabel-arsip` menyembunyikan `thead`, `td` jadi `display: block`, label dari atribut `data-label` ditampilkan lewat `td::before { content: attr(data-label) }`; `.tabel-bungkus` tanpa scroll horizontal (`overflow-x: visible`). Baris kosong ("Belum ada arsip backup.") tetap.

### 3.6 Kartu "Pulihkan dari arsip"
- Dua sub-bagian dengan pemisah (`h4` + `margin-top: 18px`) dan tombol sejajar kiri.
- Form "Cari arsip dengan kode": input kode monospace (`.kode-pemulihan`) + tombol `Cari arsip`.
- Hasil pencarian dibungkus `.hasil-cari` (kartu kecil berbingkai): tiap hasil = nama/tanggal/ukuran ramah + select warung + tombol `Pulihkan`.
- Form "Unggah berkas .zip": label + input rapi satu kolom (`label` block kecil redup), tombol `Pulihkan`.
- Semua teks status/error tidak diubah.

## 4. Berkas yang disentuh

| Berkas | Perubahan |
|---|---|
| `resources/views/backup/index.blade.php` | Restrukturisasi markup: judul di dalam kontainer, kartu `kartu-backup`, kotak kode, 6 kolom tabel + `data-label`, format ramah, konfirmasi Hapus, umpan balik Salin, sub-bagian Pulihkan |
| `public/css/warungku.css` | Tambah blok "Laman Backup" (`.kotak-kode`, `.kartu-backup`, `.aksi-baris`, `.tabel-arsip` + media query HP, `.hasil-cari`); aturan global lama tidak diubah |
| `app/Support/helpers.php` | Helper baru `ukuran_berkas(int $byte): string` (B/KB/MB, 1 desimal koma; dipakai view + controller) |
| `app/Http/Controllers/BackupController.php` | `formatUkuran()` memanggil `ukuran_berkas()`, flash `jalankan()` memakai format ramah; sisa logika tidak berubah |
| `tests/Feature/BackupTest.php` | Test baru: label kolom/teks ramah (`Lokal server`, `Otomatis`, `translatedFormat` bulan Indonesia), kelas `kartu-backup`/`aksi-baris`/`data-label`, `data-konfirmasi` pada tombol Hapus; asersi lama tidak dilonggarkan, jumlah test tidak berkurang |
| `CHANGELOG.md` | Satu bullet di `[Belum Dirilis] → ### Diubah` (entri UI) |

**Tidak diubah:** rute, skema DB, `BackupService`, `GoogleDriveBackup`, `BackupKode`, lebar 760 px patokan, laman lain (Pengaturan, Tutup Buku, master data).

## 5. Eksekusi & verifikasi

1. Kerjakan di repo (satu job Coder quickcode-pipeline; prompt di `$SCRATCH/coder-prompt-backup-ui.txt`), lalu Tina verifikasi.
2. Mekanis: `php -l` semua PHP berubah → `php artisan view:cache` + `view:clear` → `php artisan test --filter=BackupTest` (21+ lulus) → `grep` pastikan `.kontainer-patokan > .kartu > h3` global tidak berubah.
3. Ukur DOM dev (`127.0.0.1:8010/backup`, admin warung 1, arsip uji sudah ada 2 baris):
   - `judul.x == kartu.x` dan `judul.w == kartu.w` (760) di 1280 px;
   - `h3` tiap kartu `textAlign === 'left'`;
   - jumlah kolom tabel = 6; sel waktu `whiteSpace === 'nowrap'` dan tinggi baris tanggal ≤ 1 baris;
   - `.aksi-baris` `display: inline-flex`, tombol Unduh & Hapus satu baris (`rect.top` sama);
   - `documentElement.scrollWidth == clientWidth` di 1280×900, 1000×600, 720×800, 390×844; di ≤720 px `thead` tak tampil dan tiap `tr` jadi blok bertumpuk (ukur tinggi baris > tabel desktop per baris, label `data-label` muncul);
   - tidak ada teks `byte` mentah di laman (kecuali `B` sah), tidak ada `otomatis` huruf kecil.
4. Perilaku: klik `Salin` → tombol jadi "Tersalin" lalu kembali setelah ±2 dtk; klik `Hapus` → dialog `confirm` muncul (batalkan = tidak ada request DELETE; cek via tidak bertambahnya baris/hit request).
5. Screenshot bukti 1280×900 dan 390×844 — cek mata + angka DOM.
6. Setelah disetujui & terverifikasi: commit (dengan CHANGELOG `[Belum Dirilis]`), lalu **deploy live**: kode live di-bake ke image → `docker compose --env-file .env.live -f compose.live.yaml -f compose.live.maine-s01.yaml up -d --build app` (±10–12 menit, jalankan `nohup` + poll log), lalu ulangi pengukuran DOM pada halaman live.
