# RENCANA — Laman Backup: ikon operasi, tooltip "!", unggah .zip tanpa kode, buat warung dari dropdown

- Tanggal: 2026-12-25 (WIB)
- Status: **SELESAI 2026-12-25** (commit `2c3c478`; verifikasi: BackupTest 30/30, suite penuh 482 lulus + 1 gagal pra-ada `PengaturanTemaTest::test_hero_landing_aman`, E2E browser dev 1280 & 390 px).
- Baseline repo dev: `3b668e3` (HEAD; termasuk commit sesi lain `fix(panel): sidebar menempel (sticky)`), worktree kotor: `compose.yaml` (1 baris lama, 15 Des, JANGAN disentuh). Tidak ada migrasi DB baru.
- Tidak ada migrasi DB baru. Semua perubahan = view + CSS + controller + service + route + test + CHANGELOG.

## 0. Konteks Dev vs Live (dijawab sebelum rencana)

- Perubahan Dev di luar fitur Backup: **`7fe305a`** — font UI+auth jadi Google Sans variable woff2 lokal
  (`public/fonts/googlesans-variable-latin.woff2` 91.588 B + `OFL-GoogleSans.txt`, 5 baris CSS `@font-face`/`font-family`).
- Kondisi live (dicek 25 Des via `rsync -rcni` + sha256): `public/css/warungku.css` live **identik** dengan dev (sha `2816a4cd…`),
  jadi CSS font sudah ikut ter-deploy — tetapi **dua berkas fontnya tidak ada di live**
  (`ls public/fonts` live hanya `inter-variable-latin.woff2` + `OFL-Inter.txt`; `GET /fonts/googlesans-variable-latin.woff2` = **404**,
  `inter` = 200). Akibatnya live sekarang jatuh ke `system-ui` (font Google Sans tidak pernah termuat).
- Sisanya hanya beda non-kode: `CHANGELOG.md`, `docs/*` baru, `tests/Feature/BackupTest.php` (tes tidak dikirim ke live),
  plus sisa lama di live `pipeline/` dan `backups/pre-deploy-w15-20261216.sql`.
- Perbaikan font live = **di luar scope rencana ini** (butuh izin terpisah; cukup scp 2 berkas font).

## 1. Keputusan pemilik (jawaban clarify, 25 Des)

| # | Pertanyaan | Jawaban |
|---|---|---|
| K1 (item 7) | Sumber kunci saat unggah .zip tanpa kode | Cocokkan **SHA-256 isi zip** ke `backup_arsips` → pakai `kode_id` baris itu; cadangan **nama berkas**; zip asing ditolak |
| K2 (item 2) | Tombol lain ikut jadi ikon? | Tidak — hanya 4 kelompok yang dirinci |
| K3 (item 5) | Tombol berkas | Tombol **"Pilih Berkas"**; setelah memilih, tombol menampilkan nama berkasnya |
| K4 (item 3) | Sandi admin warung baru | Minta **nama + sandi admin panel** di form kecil yang sama |
| K5 (item 3) | Lokasi tombol "+" | Hanya di dropdown form unggah .zip |

## 2. Default yang diasumsikan (boleh di-override saat setuju)

1. **Snackbar (item 1)**: `<main class="isi">` diberi slot `@yield('kelas-isi')`; view Backup mengisi `isi-backup`;
   CSS `.isi-backup > .pesan { width: 100%; max-width: 760px; margin: 0 auto 18px; }` → lebar pesan = lebar `.kontainer-patokan` (760 px) dan satu garis tengah. Halaman lain tidak berubah.
2. **Posisi ikon**: tiap baris = flex; teks/kotak di kiri (`min-width: 0`), kelompok ikon `margin-left: auto; flex: 0 0 auto` → selalu menempel kanan baris; di HP kotak kode menyusut/membungkus, ikon tetap di kanan.
3. **Warna ikon mengikuti tombol lama**: Salin, Backup sekarang, Sync, Cari arsip = `.tombol-ikon` (toska); Ganti kode, Putuskan = `.tombol-ikon.abu` (varian netral baru: latar `--latar-lembut-2`, teks `--label-tabel`, border `--garis`). Ukuran 40×40 (sesuai `.tombol-ikon` yang ada), SVG 18 px `currentColor`, `aria-label` + `title` = teks lama (assert `assertSee` raw HTML tetap lolos).
4. **Salin**: umpan balik = ikon berganti centang 2 detik, `aria-label`/`title` jadi "Tersalin" lalu kembali "Salin" (tanpa teks terlihat).
5. **Google Drive** = simbol drive (tiga sisi, SVG inline `currentColor`, monokrom seperti ikon lain, bukan logo berwarna).
6. **"Gagal" (item 4)**: badge status di tabel = teks `Gagal` saja; pesan lengkap tetap di `title` badge (`$arsip->pesan_gagal`). Pesan flash lain tidak diubah.
7. **"!" (item 6)**: pakai komponen `.tanda-info` yang sudah ada (`<span class="tanda-info" tabindex="0" role="note" aria-label="…" data-info="…">!</span>`), ditaruh di kanan teks judul:
   - halaman `h2` Backup ← "Kelola arsip, kode pemulihan, dan Google Drive." (paragraf subjudul dihapus);
   - kartu `h3` Kode pemulihan ← "Kode ini mengenkripsi arsip dan diperlukan untuk memulihkannya. Simpan di tempat aman — tanpa kode ini arsip tidak bisa dibuka.";
   - kartu `h3` Backup lokal server Warungku ← "Arsip tersimpan di server Warungku. Terpakai {{ ukuran_berkas($totalUkuranLokal) }} dari {{ ukuran_berkas($kuotaLokalByte) }} kuota.";
   - kartu `h3` Pulihkan dari arsip ← teks penjelas lama dihapus, diganti tooltip: "Restore hanya ke warung baru/kosong. Unggah berkas .zip dari Google Drive, atau cari arsip dengan kode pemulihan."
   - Baris status Drive ("Terhubung sebagai …", "N arsip belum tersinkron") tetap teks biasa (status, bukan deskripsi).
8. **"Atau" (item 7)**: pemisah = garis horizontal tipis kiri–kanan mengapit kata `Atau` (`.pemisah-atau`, `role="separator"`), di antara blok unggah .zip dan blok kode pemulihan.
9. **Kartu "Pulihkan dari arsip" baru** (urutan): `h3 Pulihkan dari arsip` + `!`; form unggah .zip; pemisah "Atau"; baris input Kode pemulihan + tombol lensa; daftar hasil cari (tidak berubah). `h4 "Cari arsip dengan kode"` dihapus (diganti label field "Kode pemulihan").
10. **Zip tanpa kode**: field `kode` dihapus dari form unggah. Backend tetap menerima `kode` opsional bila dikirim (klien/test lama): kalau diisi → pakai kode itu; kalau kosong → lookup SHA-256 lalu nama berkas. Kode hasil lookup **tidak** masuk session/flash/URL/log (invariant lama dipertahankan).
11. **Pesan zip tak dikenal** (tepat): `Arsip .zip tidak dikenali. Gunakan Kode pemulihan.` (flash `error`, redirect `backup.index`).
12. **Panel warung baru**: tombol "+" (kapsul 42×42 di kanan dropdown, `aria-label`/`title` "Buat warung baru", `aria-expanded`) membuka panel inline di bawah dropdown: input "Nama Warung", input "Kata Sandi Admin Panel" (`type=password`, min 8, satu field, tanpa konfirmasi), tombol "Simpan" + "Batal", baris pesan error. Input panel **tanpa atribut `name`** supaya tidak ikut terkirim saat form Pulihkan di-submit. Kirim via `fetch` JSON (`Accept: application/json`, `X-CSRF-TOKEN` dari meta) ke route baru; sukses → `<option>` baru ditambahkan & dipilih di `#warung-tujuan` (dan ke semua `select[data-warung-tujuan]` hasil cari yang sudah ter-render), panel ditutup; gagal 422 → pesan validasi pertama.
13. **Nama/sandi warung baru**: validasi sama dengan `WarungkuController::buat` (nama wajib, max 100, unik tanpa beda kapital; sandi min 8) memakai `PembuatWarung::buat` + `SeedMasterWarung` (warung baru otomatis kosong → langsung muncul di daftar tujuan restore). Route ikut grup `IsAdmin` + `throttle:5,1`.
14. **Ikon** = SVG inline di view (tanpa aset baru): clipboard (Salin), panah-mutar (Ganti kode), unggah (Backup sekarang), drive (Sync), rantai-putus (Putuskan), kaca pembesar (Cari arsip), plus (warung baru). Bentuk stroke 24×24, `stroke-width: 2`, `aria-hidden="true"`.

## 3. Perubahan per berkas

### 3.1 `resources/views/layouts/app.blade.php` (1 baris)
- Baris 124: `<main class="isi">` → `<main class="isi @yield('kelas-isi')">`.

### 3.2 `resources/views/backup/index.blade.php` (struktur ulang)
- Baris 3: tambah `@section('kelas-isi', 'isi-backup')`.
- Kepala halaman (7–12): `<div class="judul-halaman"><div><div class="judul-baris"><h2>Backup</h2> <span class="tanda-info" …>!</span></div></div></div>` (paragraf subjudul dihapus).
- Kartu Kode pemulihan (14–61):
  - h3 + `!` tooltip dalam `.baris-judul` (h3 kiri, ikon `!` tepat di kanan teks).
  - Baris kode: `.baris-kode` = `.kotak-kode` (flex 1) + `.aksi-ikon` berisi tombol `#salin-kode` (`.tombol-ikon`, aria-label "Salin") dan `<form backup.kode.ganti>` (konfirmasi tetap) dengan `.tombol-ikon.abu` (aria-label "Ganti kode"). Teks "Salin"/"Ganti kode" tidak tampil.
  - Tabel "Kode sebelumnya" tetap.
- Kartu Backup lokal (63–73): `.baris-judul` = h3 + `!` tooltip + `<form backup.jalankan>` `.tombol-ikon` (aria-label "Backup sekarang") di kanan.
- Kartu Google Drive (75–99): `.baris-judul` = h3 "Google Drive" + dua form tombol ikon (Sync `.tombol-ikon` aria-label "Sync ke Google Drive"; Putuskan `.tombol-ikon.abu` aria-label "Putuskan"). Paragraf status + tombol teks "Hubungkan Google Drive" saat belum terhubung tetap.
- Kartu Daftar Arsip (101–166): tidak berubah kecuali badge gagal (baris 133–134) → `<span class="lencana abu" title="{{ $arsip->pesan_gagal }}">Gagal</span>` (tanpa `Gagal: …`).
- Kartu Pulihkan dari arsip (168–238) diganti:
  1. `.baris-judul` = h3 + `!` tooltip (teks default #7).
  2. Form unggah .zip (`action backup.restore`, `enctype multipart`, `id="form-restore-zip"`):
     - input `<input type="file" id="file-restore" name="file" accept=".zip" required class="berkas-sembunyi">` (sr-only, tetap fokusable);
     - `.baris-judul.baris-sub`: `<h4>Unggah berkas .zip</h4>` + kanan `<label for="file-restore" id="label-file-restore" class="tombol kecil">Pilih Berkas</label>`; label "Berkas arsip (.zip)" **dihapus**; field kode (`#kode-restore`) **dihapus**;
     - field "Warung tujuan (kosong)": `<select id="warung-tujuan" name="warung_id" required data-warung-tujuan>` + tombol `#tambah-warung` (`.tombol-ikon`, 42×42, plus, `type="button"`);
     - panel `#panel-warung-baru` (hidden) — sesuai #12;
     - tombol submit teks `Pulihkan` (tetap).
  3. `.pemisah-atau` `<span>Atau</span>`.
  4. Form cari (`action backup.restore.cari`): satu baris `.bidang` label "Kode pemulihan" + `.baris-input-ikon` berisi `<input id="kode-cari" name="kode" class="kode-pemulihan">` (flex 1) + `<button type="submit" class="tombol-ikon" aria-label="Cari arsip" title="Cari arsip">` lensa.
  5. Blok hasil cari (186–211) tetap; dropdown tiap hasil diberi `data-warung-tujuan` (dipakai JS menambah option baru) dan tombol "Pulihkan" tetap teks.
- Skrip (242–282):
  - Salin: tetap (clipboard + fallback), `beriUmpanBalik` ganti ikon/label "Tersalin" 2 dtk.
  - `#file-restore` `change`: `#label-file-restore` textContent = `file.name` (atau "Pilih Berkas" bila kosong); `title` = nama berkas (dipotong CSS ellipsis max-width 220 px).
  - `#tambah-warung` toggle `#panel-warung-baru` + `aria-expanded`; Simpan → validasi klien minimal (nama tidak kosong, sandi ≥ 8) → fetch JSON; sukses → tambah option ke `#warung-tujuan` & semua `select[data-warung-tujuan]`, pilih di `#warung-tujuan`, tutup panel, reset isi; gagal → tampilkan pesan dari `errors.nama` / `errors.password` / `message`; non-2xx/ jaringan → `Gagal membuat warung.`.

### 3.3 `public/css/warungku.css` (blok baru di AKHIR file, prefix scoped)
- `.judul-baris { display:flex; align-items:center; gap:6px; }`
- `.baris-judul`: flex row + `gap:8px`, `margin-bottom:16px`, `padding-bottom:10px`, `border-bottom:1px solid var(--garis)`; `h3`/`h4` di dalamnya `margin:0; padding:0; border:0; font-size:16px; text-align:left`; `.baris-judul > .tanda-info { margin-right:auto }` atau ikon aksi `margin-left:auto` — pastikan ikon aksi tetap paling kanan.
- `.baris-judul.baris-sub { border-bottom:0; padding-bottom:0; margin-bottom:10px; align-items:center }` + `#label-file-restore { margin-left:auto; display:inline-flex; align-items:center; height:32px; max-width:220px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; cursor:pointer }`.
- `.berkas-sembunyi { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; border:0 }` (JANGAN `display:none`); fokus: `#form-restore-zip:has(#file-restore:focus-visible) #label-file-restore { outline:2px solid var(--toska); outline-offset:2px }`.
- `.baris-kode { display:flex; gap:8px; align-items:flex-start }` + `.baris-kode > .kotak-kode { flex:1 1 auto; min-width:0 }`; `.aksi-ikon { display:flex; gap:6px; flex:0 0 auto; margin-left:auto; align-items:flex-start }`; `.aksi-ikon form { margin:0; display:inline-flex }`.
- `.tombol-ikon.abu { background: var(--latar-lembut-2); color: var(--label-tabel); border-color: var(--garis) }` + hover `background: var(--latar-lembut)`.
- `.baris-warung-tujuan { display:flex; gap:8px; align-items:center }` + `select { flex:1 1 auto; min-width:0 }` + `.baris-warung-tujuan .tombol-ikon { width:42px; height:42px }`.
- `.baris-input-ikon { display:flex; gap:8px; align-items:center }` + `input { flex:1 1 auto; min-width:0 }`.
- `.pemisah-atau { display:flex; align-items:center; gap:10px; margin:16px 0; color:var(--abu); font-size:12px; font-weight:600 }` + `::before/::after { content:''; flex:1; height:1px; background:var(--garis) }`.
- `.panel-warung-baru { border:1px solid var(--garis); border-radius:10px; padding:12px; margin-top:10px; background:var(--latar-lembut) }` + grid 2 kolom `label+input` (HP: 1 kolom), tombol `Simpan`/`Batal` `.tombol.kecil`, `.pesan.galat` margin 0.
- `.isi-backup > .pesan { width:100%; max-width:760px; margin:0 auto 18px }`.
- `@media (max-width:720px)`: `.baris-warung-tujuan` tetap satu baris; `.judul-baris` tidak membungkus `!` ke baris sendiri (`flex-wrap:nowrap`).

### 3.4 `app/Services/BackupService.php`
- Metode baru `kodeUntukUnggahan(string $pathZip, ?string $namaBerkasAsli): ?BackupKode` (letak setelah `warungKosongMilik`, sebelum `pulihkan` baris 504):
  1. `$sha = hash_file('sha256', $pathZip)` → `BackupArsip::withoutGlobalScope('warung')->where('sha256', $sha)->where('status', BackupArsip::STATUS_SUKSES)->whereNotNull('kode_id')->orderByDesc('id')->first()`;
  2. bila null dan `filled($namaBerkasAsli)` → cari `where('nama_berkas', basename($namaBerkasAsli))` + syarat sama;
  3. null → `return null`; else `BackupKode::withoutGlobalScope('warung')->find((int) $baris->kode_id)`.
- `pulihkan()` dan `validasiArsip()` TIDAK berubah (tetap wajib passphrase; sandi salah → `Sandi arsip tidak cocok`).

### 3.5 `app/Http/Controllers/BackupController.php`
- `restore()` cabang unggahan (baris 379–386) diganti:
  - `$file = $request->file('file');`
  - bila `trim((string) $request->input('kode', '')) !== ''` → `BackupKode::cariDenganKode(...)`; null → flash `Kode pemulihan tidak ditemukan.` (perilaku lama).
  - selain itu → `$baris = $this->backup->kodeUntukUnggahan($file->getRealPath(), $file->getClientOriginalName())`; null → flash `Arsip .zip tidak dikenali. Gunakan Kode pemulihan.`; `$kodePakai = (string) $baris->kode`.
  - `$pathZip` tetap `$request->file('file')->getRealPath()` di dalam `try` (baris 411).
- Metode baru `buatWarung(Request $request): JsonResponse` (default #13):
  - `$pengguna = $this->penggunaLogin()`; null → `403` JSON `Sesi pengguna tidak ditemukan. Masuk kembali lalu coba lagi.`;
  - validate `nama` required|string|max:100, `password` required|string|min:8;
  - cek nama unik (`whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])` — pola sama `WarungkuController.php:80-82`) → `ValidationException` `Nama warung sudah dipakai.`;
  - `app(PembuatWarung::class)->buat($pengguna, $nama, (string) $data['password'])`; tangkap `QueryException` 23000 → ValidationException `Nama warung sudah dipakai.`; lainnya dilempar;
  - `return response()->json(['id' => $warung->getKey(), 'nama' => $warung->nama], 201);`
  - Import baru: `App\Services\PembuatWarung`, `Illuminate\Database\QueryException`, `Illuminate\Http\JsonResponse`, `Illuminate\Validation\ValidationException`.
- `sinkronDrive()` (129–139): tidak diubah (pesan "0 arsip diunggah, 1 dilewati." tetap; yang diubah lebarnya di CSS).
- `cariArsip()` tidak berubah.

### 3.6 `routes/web.php`
- Di grup `IsAdmin` backup (baris 340–363), setelah `backup.drive.putuskan`:
  `Route::post('/backup/warung', [BackupController::class, 'buatWarung'])->middleware('throttle:5,1')->name('backup.warung.buat');`

### 3.7 `tests/Feature/BackupTest.php`
- Perbarui (jangan kurangi jumlah `test_*`, 23 sekarang):
  - `test_halaman_menampilkan_kode_tombol_sync_dan_input_kode` → assertion baru: `aria-label="Salin"`, `aria-label="Ganti kode"`, `aria-label="Backup sekarang"`, `aria-label="Sync ke Google Drive"`, `aria-label="Putuskan"`, `aria-label="Cari arsip"`, `id="label-file-restore"`, `Pilih Berkas`, `tanda-info`, `pemisah-atau`, `Atau`, `id="tambah-warung"`, `id="panel-warung-baru"`; `assertDontSee('Berkas arsip (.zip)')`, `assertDontSee('id="kode-restore"', false)`, `assertDontSee('Ganti kode</button>')`-style (teks tombol tak tampil lagi sebagai teks).
  - `test_halaman_backup_tata_letak_enam_kolom_dan_kelas_baru` → tetap + `assertSee('isi-backup')`.
- Tambah kasus:
  1. `test_unggah_zip_tanpa_kode_dipulihkan_lewat_sha256` — buat arsip warung sumber lewat service, buat warung target kosong milik admin lain, POST `backup.restore` dengan `UploadedFile` (dari path arsip) + `warung_id`, **tanpa `kode`** → redirect `backup.index` + session `success`; `transaksis` target = 1.
  2. `test_unggah_zip_asing_ditolak` — file zip acak tanpa baris matching → flash `error` = `Arsip .zip tidak dikenali. Gunakan Kode pemulihan.`; tidak ada baris target berubah.
  3. `test_unggah_zip_cadangan_nama_berkas` — zip dengan isi berbeda tapi nama = nama arsip terdaftar → lookup dapat kode, dekripsi gagal → flash `error` `Sandi arsip tidak cocok` (membuktikan urutan sha256 → nama).
  4. `test_kode_input_tetap_diterima_untuk_unggahan` — file + `kode` valid (perilaku lama) tetap sukses.
  5. `test_buat_warung_baru_dari_halaman_backup` — POST JSON `backup.warung.buat` (Accept json) `nama` unik + `password` 8+ → 201, JSON id/nama; DB: `warungs` baru, `users` admin baru terikat `pengguna_id`, pivot `anggota_warung` admin AKTIF; GET `backup.index` memuat nama itu di `<option>`.
  6. `test_buat_warung_nama_duplikat_422` — nama sama (beda kapital) → 422 `errors.nama`.
  7. `test_badge_gagal_tanpa_prefiks_pesan` — baris arsip `gagal` dengan `pesan_gagal='Unggah ke Google Drive gagal.'` → `assertSee('>Gagal<', false)` + `assertSee('title="Unggah ke Google Drive gagal."', false)` + `assertDontSee('Gagal: Unggah')`.

### 3.8 `CHANGELOG.md`
- Satu bullet di `[Belum Dirilis]` → `### Diubah` / `### Ditambahkan` (ikuti format yang ada): ikon operasi, tooltip `!`, lebar pesan = kontainer, "Pilih Berkas", unggah .zip tanpa kode via sha256/nama, tombol "+" buat warung, badge `Gagal`.

## 4. Di luar scope (tidak dikerjakan tanpa izin terpisah)
- Menyalin `public/fonts/googlesans-variable-latin.woff2` + `OFL-GoogleSans.txt` ke live (font live sekarang 404).
- Deploy ke live (perlu persetujuan + `migrate` tidak ada; cukup rsync file + rebuild image).
- Bersih-bersih sisa `pipeline/`, `backups/pre-deploy-w15-…sql` di live.
- Commit perubahan sidebar (`public/css/warungku.css` worktree) dan `compose.yaml` milik sesi/lama — tetap di worktree.

## 5. Gate verifikasi (setelah disetujui; dikerjakan Session Utama, Coder dilarang test/migrate/docker/curl)
1. `php -l` semua berkas PHP yang berubah (`BackupController`, `BackupService`, `routes/web.php`, `BackupTest`).
2. `docker exec warungku-dev-app php artisan view:cache` lalu `view:clear`.
3. `php artisan route:list | grep backup.warung` → route baru muncul.
4. Test filter: `docker exec -e APP_ENV=testing -e DB_DATABASE=warungku_test -e CACHE_STORE=array warungku-dev-app sh -c 'php artisan test --filter=BackupTest'` → 23 + 7 kasus lulus semua. Lalu suite penuh; bandingkan kegagalan dengan 2 flake OTP pra-ada (`PenggunaAuthTest`/`OtpTest` 422).
5. Browser E2E (dev :8010, akun uji admin):
   - lebar `.pesan.sukses` (setelah klik Sync) == lebar `.kartu-backup` (760 px @1280) dan `left` sama; di 390 px tetap penuh;
   - tombol ikon: `getBoundingClientRect().right` grup aksi == tepi kanan konten kartu untuk keempat baris; tidak ada teks "Salin"/"Ganti kode"/"Backup sekarang"/"Sync ke Google Drive"/"Cari arsip" di `innerText`;
   - hover/focus `.tanda-info` → `getComputedStyle(el, '::after').opacity === '1'` dan isi `content` sesuai; paragraf lama tidak ada di `innerText`;
   - "Pilih Berkas": pilih file via CDP `DOM.setFileInputFiles` → label berubah jadi nama berkas;
   - "+": buat warung uji (nama unik, sandi) → option muncul & terpilih tanpa reload; pulihkan zip hasil "Backup sekarang" tanpa kode ke warung uji → sukses; hapus warung uji/arsip uji dari DB dev setelahnya;
   - `scrollWidth == clientWidth` di 1280×800 dan 390×844.
6. Commit oleh Session Utama: stage per path — `CHANGELOG.md` (blob bullet saja), `docs/RENCANA-2026-12-25-BACKUP-UI-OPERASI.md`, `resources/views/backup/index.blade.php`, `resources/views/layouts/app.blade.php`, `app/Services/BackupService.php`, `app/Http/Controllers/BackupController.php`, `routes/web.php`, `tests/Feature/BackupTest.php`, dan **hunk CSS job ini saja** (`git apply --cached` atas hunk blok Backup; perubahan sidebar tetap unstaged). Commit `feat(backup): …`; laporkan `git rev-parse --short HEAD` sesudah verifikasi.

## 6. Acceptance checklist
- [ ] Item 1: lebar pesan flash laman Backup == lebar `.kontainer-patokan` (760 px), terukur DOM.
- [ ] Item 2: 4 kelompok tombol jadi ikon SVG, kanan-atas baris masing-masing, `margin-left:auto`; 2 tombol lain di luar 4 kelompok tetap teks (K2).
- [ ] Item 3: tombol "+" di kanan dropdown form unggah .zip; panel nama + sandi; warung baru masuk DB + `<option>` tanpa reload; muncul di daftar setelah reload (K4, K5).
- [ ] Item 4: badge `Gagal` tanpa prefiks; detail di `title`.
- [ ] Item 5: `Pilih Berkas` di kanan baris "Unggah berkas .zip"; label "Berkas arsip (.zip)" hilang; nama berkas tampil setelah dipilih (K3).
- [ ] Item 6: 4 deskripsi jadi `.tanda-info`; paragraf lama hilang dari `innerText`.
- [ ] Item 7: form unggah .zip tanpa field kode; "Atau" pemisah; input kode + lensa; unggah .zip tanpa kode sukses via sha256/nama; zip asing ditolak dengan pesan default #11 (K1).
- [ ] `BackupTest` 30 kasus lulus; suite penuh tanpa regresi; CHANGELOG + commit sesuai #6.
