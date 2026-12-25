# RENCANA — Laman Backup patch lanjutan: kode (tombol di kotak abu), baris tunggal Backup lokal & Drive, Warung Tujuan bersama, kolom Aksi rata kanan

- Tanggal: 2026-12-25 (WIB)
- Status: **SELESAI 2026-12-25** — dieksekusi lewat Coder (`nine/coder`), diverifikasi `BackupTest` 36/36 + suite 509 lulus / 1 gagal pra-ada (`PengaturanTemaTest`), E2E browser 1280 & 390 px; commit `c6a3453` (dev, belum push/deploy Live).
- Baseline repo dev: `bb3c0cc`; saat eksekusi sesi paralel chatbot commit `006d1e3`, `5aa208e`, `4a88c4b`, `1b6c1c0` — blok CSS Backup patch ini ikut ter-commit di `1b6c1c0` (hunk CSS sesi paralel); sisa perubahan Backup (view/controller/test/CHANGELOG + 8 baris CSS fix) di-commit terpisah `c6a3453` tanpa menyentuh berkas sesi lain.
- Catatan worktree kotor sesi lain saat mulai (15 berkas chatbot + `compose.yaml`) sudah tidak relevan pasca-commit di atas; `compose.yaml` tetap tidak di-stage.
- **Worktree kotor milik sesi paralel (JANGAN disentuh/di-stage)**: 15 berkas chatbot (`.env.docker.example`, `.env.live.example`, `CHANGELOG.md`, `app/Http/Controllers/ChatbotController.php`, `app/Models/ChatbotPesan.php`, `app/Services/ChatbotData.php`, `app/Services/ChatbotService.php`, `config/chatbot.php`, `public/css/warungku.css`, `resources/views/chatbot/index.blade.php`, `resources/views/chatbot/riwayat.blade.php` (D), `resources/views/partials/chatbot-gelembung.blade.php`, `routes/web.php`, `tests/Feature/ChatbotTest.php`) + `compose.yaml` (1 baris lama, 15 Des).
  - `public/css/warungku.css` dan `CHANGELOG.md` yang akan kita sentuh **juga kotor** oleh sesi paralel → saat commit kami hanya boleh men-stage hunk kami sendiri (atau tunggu sesi itu commit); jangan `git add` seluruh berkas.
- Tidak ada migrasi DB baru. Perubahan = view + CSS + controller + test + CHANGELOG.

## 1. Keputusan pemilik (jawaban, 25 Des)

| # | Pertanyaan | Keputusan |
|---|---|---|
| Q1 (item 4) | Alur Kode pemulihan + satu tombol Pulihkan | **Opsi A**: satu form (file `.zip` ATAU kode) + Warung Tujuan bersama di bawah kode + satu `Pulihkan`; kode → pulihkan **arsip sukses lokal TERBARU** milik kode itu; tombol lensa "Cari arsip" + daftar hasil tetap ada untuk memilih arsip lain (tiap baris pakai Warung Tujuan bersama, tanpa select per baris). |
| Q2 (item 5) | `Unduh` lokal ikut jadi ikon? | **Keduanya** (`Unduh` dan `Unduh Drive`) jadi ikon unduh; `Hapus` tetap teks. |
| Q3 (item 2/3) | Baris satu-baris di HP ≤720 px | **Wajib satu baris juga di HP** (font dikecilkan, email elipsis diberi `title`). |

## 2. Item 1 — Kartu "Kode pemulihan": tombol Salin & Ganti kode masuk ke kotak abu, tukar warna

**Sekarang**: `<div class="baris-kode">` berisi `.kotak-kode` (abu, label + kode) DAN `.aksi-ikon` (2 tombol 40×40 di luar kotak: Salin hijau default, Ganti kode abu).

**Menjadi**:
```
<div class="kotak-kode kotak-kode-aktif">          ← kotak abu (flex, align-items:center, gap 8)
  <div class="kotak-kode-isi">                     ← flex 1, min-width 0
    <span class="label-kecil">Kode pemulihan aktif</span>
    <code class="kode-pemulihan" id="kode-pemulihan-aktif">…</code>
  </div>
  <div class="aksi-ikon">                          ← di dalam kotak, sejajar baris kode, align center
    <button id="salin-kode" class="tombol-ikon putih">…clipboard…</button>
    <form …><button type="submit" class="tombol-ikon">…rotate…</button></form>   ← tanpa .abu → hijau toska
  </div>
</div>
```
- `#salin-kode` dapat kelas baru **`putih`** (latar `--putih`, border `--garis-teguh`, ikon `--teks-lembut`; hover latar `--latar`).
- Tombol Ganti kode buang kelas **`abu`** → jadi hijau default `.tombol-ikon` (toska).
- Class baru `kotak-kode-aktif` DIWAJIBKAN karena `.kotak-kode` juga dipakai di tabel "Kode sebelumnya" (`<span class="kotak-kode">`) — jangan ubah `.kotak-kode` global.
- Label kecil tetap di atas kode (di dalam kotak). Target: ikon dan baris kode satu rujukan vertikal (align center); di HP ≤720 px kode membungkus (word-break tetap) dan tombol tetap di kanan tanpa overflow.
- JS Salin (umpan balik centang 2 dtk, `aria-label`/`title` "Salin"→"Tersalin"→"Salin") **tidak diubah**; id elemen tidak berubah.

## 3. Item 2 — "Backup lokal server Warungku": satu baris, melayang simetris, tanpa garis bawah

- Markup kartu: `.kartu.kartu-backup.kartu-kompak` (hanya satu anak `.baris-judul.baris-tunggal`), isi tetap: `h3` "Backup lokal server Warungku" + `.tanda-info` + form ikon unggah (Backup sekarang). Tidak ada `<p>`/isi lain.
- CSS (blok baru ber-scope): `.baris-judul.baris-tunggal { border-bottom: 0; margin: 0; padding: 0; align-items: center; min-height: 40px; flex-wrap: nowrap; }`; `.kartu-backup.kartu-kompak { padding: 14px 22px; }`; `.baris-tunggal h3 { white-space: nowrap; }`.
  - Hasil: garis hitam (border-bottom `.baris-judul`) hilang; jarak atas = jarak bawah (padding kartu simetris; baris 40 px = tinggi tombol ikon, teks center).
  - `!` tetap `margin-right: auto` → menempel dekat judul; tombol ikon menempel kanan.
- HP ≤720 px (**Q3: tetap satu baris**): padding kartu `10px 14px`, `h3` 14,5 px, gap 6, tombol ikon 34–36 px, `white-space: nowrap` pada `h3`; target muat di 360 px tanpa elipsis judul. Verifikasi 1280 & 360/390 px: `getBoundingClientRect` baris = 1 baris (label + ikon sejajar vertikal, selisih atas/bawah ≤1 px).

## 4. Item 3 — Google Drive: status "Terhubung sebagai email" satu baris dengan judul, tukar warna tombol

**Sekarang (terhubung)**: `.baris-judul` = `h3 Google Drive` + `.aksi-ikon` (Sync hijau, Putuskan abu); di bawah garis: `<p><span class="lencana biru">Terhubung</span> sebagai <strong>email</strong></p>` (+ `<p class="redup kecil">{{n}} arsip belum tersinkron.</p>` bila ada).

**Menjadi (terhubung)**:
```
<div class="baris-judul baris-tunggal baris-drive">
  <h3>Google Drive</h3>
  <span class="status-drive">
    <span class="lencana biru">Terhubung</span> sebagai <strong>{{ $drive->email_drive }}</strong>
  </span>
  <div class="aksi-ikon">
    form Sync      → <button class="tombol-ikon putih" aria-label="Sync ke Google Drive" title="…">…drive…</button>
    form Putuskan  → <button class="tombol-ikon" aria-label="Putuskan" title="Putuskan">…rantai-putus…</button>   ← tanpa .abu → hijau
  </div>
</div>
@if ($arsipBelumSync > 0)
  <p class="redup kecil">{{ … }} arsip belum tersinkron.</p>
@endif
```
- Baris tunggal: `align-items: center`, tanpa border-bottom (class `.baris-tunggal`), tombol kanan (`margin-left: auto`).
- CSS: `.baris-drive .status-drive { display:inline-flex; align-items:center; gap:6px; font-size:13px; min-width:0; }`; `.baris-drive .status-drive strong { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }`; lencana `flex:0 0 auto`.
- HP ≤720 px (**Q3: tetap satu baris**): padding kartu `10px 14px`, `h3` 14,5 px, lencana `font-size: 10px; padding: 2px 6px`, `status-drive` `font-size: 11px`; email `strong` = `overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0` dengan `title="{{ $drive->email_drive }}"` (teks penuh via title); tombol ikon 34 px, gap 4–6 px. Target muat 360 px tanpa membungkus baris & tanpa overflow horizontal.
- Status "Belum terhubung": **tidak diubah** (lencana abu + paragraf + tombol Hubungkan; bukan bagian permintaan).
- `<p class="redup kecil">…belum tersinkron</p>` tetap di bawah baris (hanya muncul jika >0).

## 5. Item 4 — Container "Pulihkan dari arsip": dua opsi input + Warung Tujuan bersama di bawah Kode

**Urutan baru (satu form, Q1 Opsi A)**:
```
<h3>Pulihkan dari arsip> !
[ Unggah berkas .zip ][ Pilih Berkas / nama berkas ]          ← input #1 (file)
──────────── Atau ────────────
[ Kode pemulihan: input XXXXXXXX… ][ 🔍 Cari arsip ]           ← input #2 (kode)
━━━━━━━━━━━━━━━━━━━  (garis pemisah BARU, lebih tebal)  ━━━━━━━━━━
Warung tujuan (kosong) [ select ▾ ][ + ]
[ Pulihkan ]                                                    ← satu tombol aksi
@if hasil cari → daftar "Hasil pencarian" (di bawah, sesuai Q1)
```
- **Satu `<form id="form-restore-zip">`** (action `backup.restore`, `multipart/form-data`) memuat: input file `#file-restore` (`name=file`, tersembunyi aksesibel) + baris `Unggah berkas .zip` + `Pilih Berkas`; `.pemisah-atau`; bidang `Kode pemulihan`: `#kode-cari` (`name=kode`? — lihat backend) + tombol lensa `Cari arsip`; garis pemisah baru (`.pemisah-kuat`); bidang `Warung tujuan (kosong)`: `#warung-tujuan` (`name=warung_id`, required) + `#tambah-warung` + panel warung baru; tombol submit `Pulihkan`.
- **Tombol lensa "Cari arsip"**: tetap `formaction` ke `backup.restore.cari` (method POST) supaya daftar hasil cari tetap bisa diminta; atau tetap submit ke route cari — pilih cara yang lolos validasi ganda (file tidak wajib di rute cari). *Baiknya*: tombol lensa = `type=submit formaction="{{ route('backup.restore.cari') }}" formnovalidate` → kirim `kode` saja; `required` pada select warung tidak memblokir karena `formnovalidate`.
- **Tombol "Pulihkan"**: submit `backup.restore` dengan input yang terisi:
  - jika file dipilih → perilaku sekarang (SHA-256 / kode bila diisi sebagai verifikasi);
  - jika hanya kode → **Q1 Opsi A**: server `restore()` menambah cabang kode-tanpa-file: `BackupKode::cariDenganKode(kode)` → arsip sukses lokal **terbaru** untuk `kode_id` itu → `$this->backup->pulihkan(pathLokal(...), $target, $admin, kode)`; pesan sama (`Restore selesai ke warung …` / `Kode pemulihan tidak ditemukan.`);
  - jika keduanya kosong → flash error baru: `'Pilih berkas .zip atau isi Kode pemulihan terlebih dahulu.'`; validasi: `warung_id required`, `kode nullable string`.
  - **Invariant tetap**: kode mentah TIDAK pernah masuk session/flash/URL/old input/log — cabang baru tidak menyimpan kode di session; pesan error generik; field kode kosong setelah gagal (tanpa `withInput`).
- **Warung Tujuan** hanya ada SATU tempat (di bawah kode, setelah `.pemisah-kuat`); select lama di dalam seksi unggah & select per baris "hasil cari" DIHAPUS.
  - "hasil cari" (bila Q1 A): tiap baris arsip = info + tombol `Pulihkan` (POST `backup.restore` dengan `arsip_id`) + **`<input type="hidden" name="warung_id">`** yang nilainya disinkronkan JS dari `#warung-tujuan` (event `change` + saat render/saat dipilih warung baru dari panel "+"). Tombol Pulihkan baris tetap `required`-safe: validasi `warung_id` di server tetap sama.
  - JS panel "+": tetap menambah opsi ke `#warung-tujuan` dan memilihnya; loop lama `document.querySelectorAll('select[data-warung-tujuan]')` diganti sinkronisasi semua `input[name="warung_id"][data-ikut-warung]`.
- **CSS**: `.pemisah-kuat { height: 0; border: 0; border-top: 2px solid var(--garis-teguh); margin: 18px 0; }` (elemen `<hr class="pemisah-kuat">` dengan `flex: 1 1 100%` bila form flex-wrap; view sekarang pakai form `.form-baris` flex-wrap). Garis "Atau" tetap tipis `1px var(--garis)`; garis baru lebih tebal (2 px `--garis-teguh`).
  - Form: urutan flex-wrap; bidang kode `flex: 1 1 100%`; lokasi `#warung-tujuan` row full width + `+`; `Pulihkan` di bawah select (tidak di samping) atau sesuai Q — default: di bawah, rata kiri.
- Teks tetap: `Unggah berkas .zip`, `Atau`, `Kode pemulihan`, `Cari arsip` (aria-label/title lensa), `Warung tujuan (kosong)`, `Pulihkan`, placeholder kode 13 blok `XXXX-`.

## 6. Item 5 — Kolom Aksi "Daftar Arsip": rata kanan + "Unduh"/"Unduh Drive" jadi simbol

- View: `<th class="sel-aksi">Aksi</th>`; `<td class="sel-aksi" data-label="Aksi">`.
- **Q2: keduanya jadi ikon unduh** (SVG panah bawah + garis dasar/tray, 24 viewBox, stroke 2, `currentColor`) dalam tautan `class="tombol-ikon kecil"` 30×30 (toska default, seukuran tombol `.tombol.kecil` baris lain):
  - `Unduh` (arsip lokal sukses): `<a href="{{ route('backup.unduh', $arsip) }}" class="tombol-ikon kecil" aria-label="Unduh" title="Unduh"><svg …download…></svg></a>`
  - `Unduh Drive` (arsip Drive sukses): `<a href="{{ route('backup.unduh-drive', $arsip) }}" class="tombol-ikon kecil" aria-label="Unduh Drive" title="Unduh Drive"><svg …download…></svg></a>`
  - `Hapus` tetap teks `.tombol kecil abu`.
- CSS: `.tabel-arsip th.sel-aksi, .tabel-arsip td.sel-aksi { text-align: right; }`; `.sel-aksi .aksi-baris { justify-content: flex-end; }`; `td.sel-aksi` sudut kanan. Mobile ≤720 px (tabel jadi kartu): `td.sel-aksi` tetap `text-align: right` untuk isi `.aksi-baris` (label `::before` tetap rata kiri blok sendiri).
- Tidak ada overflow horizontal; tombol aksi tetap `white-space: nowrap`.

## 7. Berkas yang disentuh

| Berkas | Perubahan |
|---|---|
| `resources/views/backup/index.blade.php` | Struktur kartu Kode (tombol di dalam kotak), kelas `kartu-kompak`/`baris-tunggal`/`baris-drive`/`status-drive`, tombol `putih`/hapus `abu`, form restore gabungan + `.pemisah-kuat` + Warung Tujuan pindah, hidden warung_id di hasil cari, kolom Aksi `sel-aksi` + ikon Unduh & Unduh Drive, JS sinkron warung. |
| `public/css/warungku.css` | Blok ber-scope baru di akhir: `.kotak-kode-aktif`, `.kotak-kode-isi`, `.tombol-ikon.putih`, `.baris-tunggal`, `.kartu-kompak`, `.baris-drive`/`.status-drive`, `.pemisah-kuat`, `.sel-aksi`, `.tabel-arsip` mobile, media ≤720 px. **Tanpa mengubah aturan global** (`.kotak-kode`, `.baris-judul`, `.tabel-arsip` dasar). |
| `app/Http/Controllers/BackupController.php` | `restore()`: cabang kode tanpa file (Q1 A), pesan validasi baru; invariant kode; `cariAscr` tak berubah. |
| `tests/Feature/BackupTest.php` | Sesuaikan 2–3 kasus yang meng-assert select per baris/struktur; tambah kasus: markup tombol dalam kotak + kelas; baris tunggal lokal & Drive; restore kode-only (arsip terbaru) + kode tak dikenal; tolak kosong-kosong; warung hasil cari tersinkron; `Unduh Drive` ikon (tak ada teks terlihat) & `th.sel-aksi`; kode mentah tidak di session/flash/URL. |
| `CHANGELOG.md` | Entri `[Belum Dirilis]` 5 item. |

Rencana tidak menambah migrasi/route baru. (Bila Q1 A: route yang ada `backup.restore`, `backup.restore.cari`, `backup.warung.buat` dipakai ulang.)

## 8. Verifikasi pasca-eksekusi

1. `php -l` 4 berkas; `docker exec warungku-dev-app php artisan view:cache` + `route:list --name=backup`.
2. `php artisan test --filter=BackupTest` (harus semua lulus) lalu suite penuh (bandingkan baseline: 1 gagal pra-ada `PengaturanTemaTest::test_hero_landing_aman`).
3. E2E browser dev (localhost:8010, akun uji dibuat ulang sementara lalu dihapus):
   - 1280 px & 390 px: tombol Salin/Ganti kode **di dalam** kotak abu (`getBoundingClientRect` tombol ⊂ `.kotak-kode-aktif`); Salin putih, Ganti hijau; baris "Backup lokal server Warungku" 1 baris, jarak atas=bawah, tanpa border-bottom; Drive: teks "Terhubung sebagai email" satu baris dengan judul, Sync putih, Putuskan hijau, tanpa garis; panel `+` masih jalan; restore: 2 opsi input, garis tebal di bawah kode sebelum Warung Tujuan, satu tombol Pulihkan, uji Pulihkan via kode (↔ arsip terbaru) & via .zip, hidden warung_id di hasil cari = `#warung-tujuan`; kolom Aksi rata kanan, ikon Unduh Drive tampil tanpa teks; tidak ada overflow horizontal (`scrollWidth==clientWidth`).
   - Tooltip `!` tetap muncul saat hover/focus (`.tanda-info`).
4. Kembalikan data/akun uji; `git diff` hanya berisi perubahan item + bukan hunk sesi paralel; commit + push (dan deploy Live) **hanya atas perintah terpisah wali**.

## 9. Catatan operasional commit

- Karena `public/css/warungku.css` & `CHANGELOG.md` sedang kotor oleh sesi paralel: implementasi memakai patch bedah (tambah blok di akhir CSS / entri changelog di bagian atas `[Belum Dirilis]`); saat commit, stage **hanya hunk kita** (`git diff -U3` → `git apply --cached`), atau tunda commit sampai worktree bersih.
- Variabel warna yang dipakai: putih = `var(--putih)` + border `var(--garis-teguh)` + ikon `var(--teks-lembut)`; hijau = default `.tombol-ikon` (`var(--toska)`/`--toska-gelap` hover); garis baru = `2px solid var(--garis-teguh)`.
