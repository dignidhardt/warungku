# RENCANA — Backup Warungku mandiri: kode pemulihan per warung, Google Drive manual (Sync), pulihkan dengan kode

Tanggal: 15 Des 2026 · Status: MENUNGGU PERSETUJUAN PEMILIK

Ronde ini hanya RENCANA — tidak ada kode PHP/Blade/CSS/tests yang diubah. Semua fakta kode di bawah sudah diverifikasi pada branch `Warungku-simplified`, HEAD `3d6cccec9f52d5e8d367f0ff5bb83b4abbee6072`. File WIP milik job lain (`M compose.yaml`, `.pipeline/`, `compose.yaml.bak-20261215-restart`, `docs/RENCANA-2026-12-15-*.md` lain, `docs/diagram-*`, `warungku-share.7z`) TIDAK disentuh job ini.

---

## A. Keputusan pemilik (tabel No/Pertanyaan/Jawaban)

| No | Pertanyaan | Jawaban |
|----|------------|---------|
| 1 | Apakah backup tetap bergantung pada passphrase platform `WARUNGKU_BACKUP_PASSPHRASE`? | Tidak. Dihapus total: config key, cek fail-fast, pesan UI/command/log, `passphraseSiap`, dan tombol disabled. Admin warung 100% mandiri. |
| 2 | Ke mana backup ditulis oleh tombol "Backup sekarang" dan job harian? | Hanya penyimpanan lokal server (kartu "Backup lokal server Warungku"). Tidak ada unggah otomatis ke Drive. |
| 3 | Bagaimana enkripsi arsip .zip? | AES-256 (WinZip AES) via `ZipArchive::setEncryptionName` (mekanisme `ArchiveCrypto` yang sudah ada), passphrase = KODE PEMULIHAN milik warung. |
| 4 | Bentuk kode pemulihan? | 32 byte acak (`random_bytes(32)`) → base32 RFC 4648 huruf besar tanpa padding = 52 karakter A–Z2–7; tampilan dikelompokkan 4 karakter dipisah `-` (13 kelompok). Implementasi base32 ditulis sendiri, tanpa paket composer baru. |
| 5 | Di mana kode disimpan? | Tabel baru `backup_kodes`, kolom `kode` sebagai ciphertext dengan APP_KEY (cast Eloquent `encrypted` — mekanisme sama seperti token Drive di `BackupGoogleDrive`). Satu kode aktif per warung, dipakai semua arsip baru; bisa ditampilkan lagi di laman Backup karena tersimpan terenkripsi. |
| 6 | Apa yang terjadi saat "Ganti kode"? | Membuat kode baru AKTIF untuk arsip BERIKUTNYA. Arsip lama TETAP memakai kode lama dan tetap bisa dipulihkan. Tidak ada re-enkripsi arsip lama, tidak ada arsip lama dihapus. Laman menampilkan kode aktif + daftar "Kode sebelumnya". |
| 7 | Apakah "Backup sekarang" masih mengunggah ke Google Drive? | Tidak. Drive hanya MANUAL lewat tombol "Sync ke Google Drive": satu pencetan mengunggah SEMUA arsip lokal sukses warung aktif yang belum punya baris tujuan `google_drive` dengan `nama_berkas` sama. |
| 8 | Bagaimana memulihkan arsip? | Form "Pulihkan dari arsip" wajib mengisi Kode pemulihan. POST "Cari arsip" mencari arsip sukses tujuan lokal yang `kode_id`-nya milik backup_kodes dengan hash = sha256(kode ternormalisasi), LINTAS WARUNG (portabilitas). Dropdown lama "Arsip lokal" dihapus. Unggah .zip dari Drive sendiri tetap didukung dengan kolom kode yang sama. |
| 9 | Aturan retensi baru? | (a) 90 HARI untuk baris sukses kedua tujuan (lokal: file fisik di-unlink; Drive: hapus file via API `hapusFile`, kegagalan Drive tidak menggagalkan lokal); (b) KUOTA LOKAL 2 GB per warung — arsip lokal sukses paling tua dihapus satu per satu sampai total `ukuran_byte` ≤ 2*1024*1024*1024. Baris `gagal` > 30 hari tetap dibersihkan. |
| 10 | Opsi `--tujuan=drive` pada `warungku:backup-harian`? | DIHAPUS dari signature (Drive manual saja, tidak ada jalur kedua yang menggantung). Signature baru: `warungku:backup-harian {--warung=}`. |
| 11 | Perubahan `.env.example`? | Baris `WARUNGKU_BACKUP_PASSPHRASE=` dihapus dari `.env.docker.example` (baris 81) dan `.env.live.example` (baris 67). `.env` / `.env.docker` / `.env.live` NYATA tidak disentuh (nilainya memang kosong sejak awal). Tidak ada variabel env baru. |
| 12 | Kolom `kode_id` di `backup_arsips` — nullOnDelete atau restrict? | `nullOnDelete`. Alasan satu kalimat: menghapus baris kode tidak boleh menggagalkan penghapusan warung/kode (cascade `warung_id` di `backup_kodes`), dan arsip tanpa kode induk tetap valid secara historis. |

---

## B. Ringkasan & ruang lingkup

Fitur Backup Warungku diubah agar admin warung mandiri penuh tanpa sandi platform:

- **Kode pemulihan per warung** — passphrase enkripsi arsip .zip AES-256, acak 52 karakter, tersimpan terenkripsi APP_KEY, ditampilkan di laman Backup dengan tombol Salin, bisa diganti (arsip lama tetap terbaca dengan kode lama), dipakai juga untuk memulihkan arsip (termasuk arsip warung lain yang diketahui kodenya — portabilitas lintas warung).
- **Backup lokal saja + Sync Drive manual** — "Backup sekarang" dan job harian hanya menulis lokal; tombol "Sync ke Google Drive" mengunggah arsip lokal sukses yang belum ada di Drive, satu pencetan.
- **Retensi baru** — 90 hari (kedua tujuan) + kuota lokal 2 GB per warung; baris gagal > 30 hari tetap dibersihkan.
- **Tidak ada jalur tanpa enkripsi** — kode aktif selalu ada (dibuat otomatis bila belum ada), tombol Backup sekarang selalu aktif.

**Dalam lingkup:** `config/backup.php`, `ArchiveCrypto`, `BackupService`, `GoogleDriveBackup` (tidak diubah isi, hanya dipanggil), `BackupController`, `BackupKode` (model baru), `BackupArsip` (fillable), `BackupHarian`, migrasi baru ×2, `routes/web.php`, `resources/views/backup/index.blade.php`, `.env.docker.example`, `.env.live.example`, `tests/Feature/BackupTest.php`, `CHANGELOG.md`, CSS kecil bila perlu (`public/css/warungku.css`).

**Di luar lingkup (TIDAK boleh disentuh):** OAuth/flow Drive & `backup_google_drives` (skema + model tetap), isi arsip/manifest (`TABEL_WARUNG`/`TABEL_LAIN`, manifest_version), paket composer/Node baru, file `.env` nyata & secret, live service/DB produksi, semua file WIP job lain (lihat di atas), `docs/RENCANA-2026-12-15-BACKUP-WARUNG.md` (arsip).

---

## C. Fakta kode terverifikasi

Semua path/line di bawah sudah diverifikasi (ronde ini tidak melakukan grep/find ulang):

- `config/backup.php` (9 baris): `passphrase => env('WARUNGKU_BACKUP_PASSPHRASE')`, `lokal_dir => env('BACKUP_LOKAL_DIR','backup-lokal')`, `retensi => 14`, `folder_drive => 'Warungku'`, `max_upload => 200*1024*1024`.
- `app/Services/ArchiveCrypto.php` (201 baris): `__construct(?string $passphrase = null)`; `passphrase()` 45–54 (`?? config('backup.passphrase')`, throw `RuntimeException('Sandi backup belum diatur — hubungi pemilik platform.')`); `buat` 59; `tambahIsi` 74; `tambahBerkas` 87; `daftarEntriDitulis` 103; `kunci()` 111 (`setEncryptionName($nama, ZipArchive::EM_AES_256, $passphrase)`); static `buka` 138 (setPassword + verifikasi entri pertama, throw `Sandi arsip tidak cocok`); static `daftarEntri` 169; static `ambilIsi` 186; `zipAktif()` 195.
- `app/Services/BackupService.php` (~1130 baris): `TABEL_WARUNG` 44, `TABEL_LAIN` 75, `LABEL_LOKAL = 'Backup lokal server Warungku'` 157, `__construct(ArchiveCrypto $krypto, GoogleDriveBackup $drive)` 159, `direktoriLokal()` 168, `pathLokal` 182, `namaBerkas` 190 (`backup-warungku-w<id>-<slug>-YYYYMMDD-HHMMSS.zip`), `jalankan(Warung,string $pemicu)` 210 → passphrase di 215, `buatArsip` 413, tulis lokal 247–257, blok Drive 259–276, `terapkanRetensi` 282; `terapkanRetensi` 292 (retensi 14 per tujuan, gagal >30 hari); `hapusArsip` 322; `warungKosong` 333; `warungKosongMilik` 356; `pulihkan` 384 → `validasiArsip` 659 (662 `ArchiveCrypto::buka($pathZip)` tanpa passphrase eksplisit) → transaksi `eksekusiRestore` 819; `verifikasiArsip` 478; `kutipData` 503; `kutipGambar` 543; `catat` 583; `pesanGagal` 610; `hapusFisikArsip` 621 (lokal unlink / Drive `hapusFile`); `validasiNamaEntri` 750; `parseSha256Sums` 792; `eksekusiRestore` 819; `imporPenggunas` 877; `imporTabel` 946; `kolomTabel` 997; `insertMentah` 1017; `unikkanIdentitasUser` 1043; `salinGambarKeDaftar` 1088; `pastikanAdminPemulih` 1121.
- `app/Services/GoogleDriveBackup.php`: `PESAN_PERLU_HUBUNG_ULANG` 39; `scopesDrive()` 46; `koneksiAktif(int): ?BackupGoogleDrive` 54; `tukarKodeDanSimpan` 74; `putuskan` 115; `pastikanTokenSegar` 134; `refreshToken` 153; `pastikanFolder` 196; `unggah(BackupGoogleDrive,string,string): string` 254 (→ drive_file_id); `hapusFile` 289; `unduhStream` 305.
- `app/Http/Controllers/BackupController.php` (404 baris): `DRIVE_STATE_PREFIX='backup-drive:'` 34; `__construct(BackupService,GoogleDriveBackup)` 38; `index()` 43 → view `backup.index` dengan `arsips, drive, driveTerhubung, warungKosong, totalUkuranLokal, passphraseSiap` (61–68); `jalankan()` 74 (cek `blank(config('backup.passphrase'))` 78); `unduh` 114; `unduhDrive` 134; `hubungkanDrive` 174; `callbackDrive` 205; `putuskanDrive` 242; `restore` 254 (validasi `warung_id` required integer, `arsip_id` nullable integer, `file` nullable mimes:zip max meta `backup.max_upload`; wajib salah satu; `warungTargetRestore`; `$this->backup->pulihkan(...)` 302; catch RuntimeException → flash, Throwable → `Restore gagal. Tidak ada data yang berubah.`); `hapus` 315; `warungKosongUntukAdmin` 330; `warungTargetRestore` 345; `penggunaLogin` 374; `pastikanMilikWarungAktif` 385 (404 cross-tenant); `formatUkuran` 392.
- `app/Models/BackupArsip.php`: use `MilikWarung`; konst `TUJUAN_LOKAL/TUJUAN_GOOGLE_DRIVE/STATUS_SUKSES/STATUS_GAGAL/PEMICU_MANUAL/PEMICU_OTOMATIS`; `$table='backup_arsips'`; `$timestamps=false`; fillable `warung_id,nama_berkas,tujuan,ukuran_byte,sha256,drive_file_id,manifest_version,pemicu,status,pesan_gagal,dibuat_pada`; casts `ukuran_byte integer, manifest_version integer, dibuat_pada datetime`.
- `app/Models/BackupGoogleDrive.php`: use MilikWarung; `$table='backup_google_drives'`; fillable `warung_id,email_drive,access_token,refresh_token,token_berlaku_sampai,folder_id,terhubung_pada,putus_pada`; hidden token; casts token `encrypted`; `terhubung()` = `putus_pada===null && filled(refresh_token)`.
- Migrasi: `2026_12_15_000002_create_backup_arsips_table.php` (index `['warung_id','tujuan','status','dibuat_pada']`), `2026_12_15_000003_create_backup_google_drives_table.php`. Migrasi terakhir `2026_12_15_000004_create_chatbot_pesans_table.php` → migrasi baru WAJIB `2026_12_15_000005_...` dan `2026_12_15_000006_...`.
- `routes/web.php` 338–354 (grup `IsAdmin`): GET `/backup`; POST `/backup/jalankan` (`throttle:5,1`); GET `/backup/drive/hubungkan`; POST `/backup/drive/putuskan`; POST `/backup/restore` (`throttle:3,1`); GET `/backup/{arsip}/unduh`; GET `/backup/{arsip}/unduh-drive`; DELETE `/backup/{arsip}`. Rute statis wajib sebelum `/backup/{arsip}/...`.
- `resources/views/backup/index.blade.php` (151 baris): `@unless ($passphraseSiap)` galat "Sandi backup belum diatur — hubungi pemilik platform." 13–17; kartu Backup lokal + tombol "Backup sekarang" (disabled bila !passphraseSiap) 19–30; kartu Google Drive 32–49; kartu Daftar Arsip 51–110; kartu Pulihkan 112–149 (file `#file-restore`, select `#arsip-lokal`, select `#warung-tujuan`, tombol "Pulihkan").
- `app/Console/Commands/BackupHarian.php`: signature `warungku:backup-harian {--warung=} {--tujuan=}`; `handle()` 32–39 cek passphrase → FAILURE; loop `Warung::orderBy('id')` filter `--warung`; `$this->backup->jalankan($warung,'otomatis')`.
- `routes/console.php:11`: `Schedule::command('warungku:backup-harian')->dailyAt('03:00');`
- `tests/Feature/BackupTest.php`: 12 test — 300 `test_backup_menghasilkan_arsip_terenkripsi_yang_bisa_dibuka`, 336 `test_arsip_mengandung_tabel_dan_file_yang_benar`, 372 `test_passphrase_salah_gagal_bersih`, 409 `test_retensi_memangkas_lebih_dari_14`, 500 `test_restore_ke_warung_kosong_menghasilkan_baris_fk_benar`, 587 `test_restore_ditolak_untuk_warung_berisi`, 638 `test_akses_non_admin_403`, 675 `test_tidak_ada_string_maine_s01`, 696 `test_unduh_arsip_lokal`, 723 `test_drive_disconnect_menyembunyikan_token`, 749 `test_state_backup_drive_terverifikasi_melalui_hash_equals`, 773 `test_zip_tanpa_entri_acak_ditolak_restore`. setUp baris 56 `config(['backup.passphrase' => 'sandi-backup-uji-123'])`, baris 58 `'backup.retensi' => 14`; baris 322 `config(['backup.passphrase' => null])`, baris 391 `'sandi-yang-salah'`.
- `.env.docker.example` 71–73 (GOOGLE_*), 81 `WARUNGKU_BACKUP_PASSPHRASE=`, 84 `BACKUP_LOKAL_DIR=`; `.env.live.example` 67 passphrase, 70 `BACKUP_LOKAL_DIR=`. Nilai passphrase TIDAK ada di `.env.docker`/`.env.live` nyata.
- `public/css/warungku.css`: `.pesan`(+sukses/galat/info) 546–557, `.tabel-bungkus`/.tabel, `.tombol`, `.tombol.kecil`, `.kartu`, `.form-baris`, `.baris-form`, `.redup`, `.kecil`, `.lencana`.
- `CHANGELOG.md`: `## [Belum Dirilis]` → `### Ditambahkan` (entri backup lama ~baris 38 menyebut `WARUNGKU_BACKUP_PASSPHRASE`).
- `App\Models\Concerns\MilikWarung`: global scope `warung`; query lintas warung wajib `withoutGlobalScope('warung')`.

---

## D. Desain baru

### D.1 Format & siklus kode pemulihan

- **Pembuatan:** `random_bytes(32)` (JANGAN `rand()`/`mt_rand()`) → base32 RFC 4648 alfabet `ABCDEFGHIJKLMNOPQRSTUVWXYZ234567`, huruf besar, tanpa padding → tepat **52 karakter** (32 byte × 8 bit ÷ 5). Implementasi base32 ditulis sendiri sebagai static `BackupKode::buatAcak(): string` (bit accumulator sederhana, tanpa paket composer baru).
- **Tampilan:** `BackupKode::format(string $kode): string` — pecah per 4 karakter, join dengan `-` → 13 kelompok, contoh `A7XK-M2QP-...`.
- **Normalisasi:** `BackupKode::normalisasi(string $input): ?string` — `strtoupper`, buang semua karakter selain `[A-Z2-7]` (termasuk `-`, spasi); hasil ≠ 52 karakter → `null` (perlakukan sama seperti tidak ditemukan / tidak valid).
- **Hash pencarian:** `hash('sha256', $kodeTernormalisasi)` disimpan di `kode_hash` (string 64, unique).
- **Penyimpanan:** kolom `kode` text = ciphertext APP_KEY via cast Eloquent `encrypted` (mekanisme sama seperti token Drive). Kode bisa ditampilkan ulang kapan saja. `$hidden=['kode']` di model agar tidak bocor ke JSON/log.
- **Satu kode aktif per warung** dipakai semua arsip baru. **Ganti kode** = baris lama `aktif=false` + `diganti_pada=now()`, buat baris baru aktif. TIDAK ada re-enkripsi arsip lama; arsip lama TIDAK dihapus; kode lama tetap bisa dibaca (tersimpan terenkripsi) sehingga laman menampilkan daftar "Kode sebelumnya" dan arsip lama tetap bisa dipulihkan.
- **Kode TIDAK BOLEH** masuk log, flash (session), URL, query string, atau old input.

### D.2 Enkripsi arsip (`ArchiveCrypto`)

- Konstruktor jadi `__construct(string $passphrase)` (wajib, tanpa default null). Passphrase kosong (`$passphrase === ''` atau `trim === ''`) → `RuntimeException('Kode pemulihan tidak valid.')` (pesan netral, tidak menyebut platform).
- **Hapus** method `passphrase()` dan semua fallback `config('backup.passphrase')`.
- Static `buka/daftarEntri/ambilIsi` signature berubah: parameter `$passphrase` jadi **wajib `string`** (bukan nullable). Pesan kode salah tetap `Sandi arsip tidak cocok` (throw RuntimeException di `buka`, verifikasi entri pertama seperti sekarang, baris 138).
- Mekanisme enkripsi internal TIDAK berubah: `kunci()` tetap `setEncryptionName($nama, ZipArchive::EM_AES_256, $passphrase)` per entri (baris 111).

### D.3 Backup (lokal saja)

`BackupService::jalankan(Warung $warung, string $pemicu): array`:

1. Ambil kode aktif: `$kode = BackupKode::aktifUntuk($warung)->kode;` (otomatis membuat kode bila belum ada).
2. `new ArchiveCrypto($kode)` → `buatArsip` (diperbarui: menerima `$kode`, pass-through ke `ArchiveCrypto`; isi manifest/tabel TIDAK berubah).
3. Tulis ke lokal saja (`direktoriLokal()`/`pathLokal()` tetap). **Hapus seluruh blok Drive (baris 259–276) dan hapus pemanggilan `$this->krypto->passphrase()` (baris 215)** — tidak ada fail-fast platform.
4. `catat()` diperbarui: menerima `kode_id`, menyimpan `kode_id` (dan hash tidak perlu — relasi cukup) ke baris `backup_arsips`.
5. `terapkanRetensi($warung)` tetap dipanggil (baris 282, aturan baru lihat D.5).
6. Flash kembaliannya hanya menyisi lokal (nama berkas, ukuran, waktu) — pesan Drive dihapus dari `jalankan()`.

### D.4 Google Drive manual (`sinkronDrive`)

Method baru `BackupService::sinkronDrive(Warung $warung): array` → `['terunggah'=>int,'gagal'=>int,'dilewati'=>int]`:

1. `$koneksi = $this->drive->koneksiAktif($warung->id);` bila `null` → **throw RuntimeException dengan pesan `GoogleDriveBackup::PESAN_PERLU_HUBUNG_ULANG`** (dipilih: throw, supaya controller cukup satu catch dan tidak ada jalur sukses palsu).
2. Ambil arsip lokal sukses warung (scope `warung` otomatis). Untuk tiap arsip, cek baris `backup_arsips` tujuan `google_drive` **dengan `nama_berkas` sama** (`withoutGlobalScope('warung')` + `where('warung_id',$warung->id)` — baris Drive tetap milik warung yang sama) dan `status='sukses'`; yang sudah ada → `dilewati++`.
3. Yang belum: `unggah` via `$this->drive->unggah($koneksi, $this->pathLokal($a->nama_berkas), $a->nama_berkas)` → catat baris baru: `warung_id`, `nama_berkas` (sama), `tujuan='google_drive'`, `ukuran_byte` (salin dari baris lokal), `sha256` (salin), `drive_file_id` (hasil unggah), `kode_id` = `kode_id` baris lokal yang sama, `pemicu='manual'`, `status='sukses'`, `dibuat_pada=now()`. Bila unggah gagal (Throwable) → baris `status='gagal'` + `pesan_gagal` (pesan Throwable yang aman; jangan taruh token) dan `gagal++`, lanjut ke arsip berikutnya.
4. Setelah loop: `terapkanRetensi($warung)`.
5. Token butuh hubung ulang (`pastikanTokenSegar`/`refreshToken` gagal) → biarkan Exception naik; controller menangkap dan flash `PESAN_PERLU_HUBUNG_ULANG`.

### D.5 Retensi & kuota (`terapkanRetensi(Warung)`)

Aturan baru (hitung ulang dari DB setiap panggilan, tanpa cache):

1. **Baris gagal > 30 hari** (`dibuat_pada < now()->subDays(30)`, kedua tujuan) → `hapusArsip`/`hapusFisikArsip` seperti sekarang.
2. **90 hari, kedua tujuan:** baris `status='sukses'` dengan `dibuat_pada < now()->subDays(90)` dihapus — lokal: `unlink` file fisik lewat `hapusFisikArsip` (yang sudah ada); Drive: hapus file via `$this->drive->hapusFile($koneksi, $a->drive_file_id)`; **kegagalan Drive TIDAK menggagalkan penghapusan baris lokal** (try/catch per baris Drive; baris Drive tetap dihapus dari DB, pesan gagal fisik hanya ke log).
3. **Kuota lokal 2 GB per warung:** total `SUM(ukuran_byte)` baris `tujuan='lokal' AND status='sukses'`; bila > `config('backup.kuota_lokal_byte')` = `2*1024*1024*1024`, hapus arsip lokal sukses **paling tua** (`orderBy('dibuat_pada')` asc) satu per satu sampai total ≤ kuota.
4. Config key `retensi => 14` **dihapus**, diganti `retensi_hari => 90` dan `kuota_lokal_byte => 2 * 1024 * 1024 * 1024`.

### D.6 Pulihkan

- `BackupService::pulihkan(string $pathZip, Warung $target, Pengguna $adminPemulih, string $kode): void` — parameter `$kode` wajik baru (kode TERNORMALISASI dari controller); diteruskan ke `validasiArsip(string $pathZip, string $kode)`.
- `validasiArsip` memanggil `ArchiveCrypto::buka($pathZip, $kode)` dengan passphrase eksplisit (bukan config). Kode salah → `Sandi arsip tidak cocok`. Isi `validasiArsip`/`eksekusiRestore`/remap ID/FK/salin gambar TIDAK berubah. Restore tetap satu transaksi, hanya ke warung kosong milik admin login (`warungTargetRestore`), tanpa perubahan isi arsip.
- **Cari arsip dengan kode (lintas warung):** controller method baru `cariArsip(Request)`:
  - Normalisasi `kode`; null → galat seragam.
  - `$kodeBaris = BackupKode::cariDenganKode($kode)` (`withoutGlobalScope('warung')->where('kode_hash',$hash)->first()`); null → **flash galat seragam `Kode pemulihan tidak ditemukan.`** (tanpa membocorkan warung/arsip) + `session()->forget('backup_restore_kode_id')` (hapus state basi), redirect back.
  - Cocok → simpan HANYA id baris kode di session dengan key tetap **`backup_restore_kode_id`** (BUKAN kode mentah; kode mentah tidak pernah masuk session/flash/URL/old input), lalu render ulang view `backup.index` dengan `$arsipHasilCari` (koleksi arsip lokal sukses milik kode itu, lintas warung) dan `$kodeCariId` (id baris BackupKode, untuk tampilan/penanda saja).
  - Cocok tapi arsip tidak ada → galat seragam yang sama + `session()->forget('backup_restore_kode_id')`.
- **Restore dari hasil pencarian:** tiap baris hasil punya form sendiri (POST `backup.restore`) yang hanya membawa hidden `arsip_id` = id arsip TUJUAN LOKAL + select `warung_id` (required, opsi `$warungKosong`) — TANPA input `kode`, TANPA hidden `kode_id_pilihan`; user cukup memilih arsip + warung kosong lalu tekan "Pulihkan" (id baris kode sudah ada di session `backup_restore_kode_id`, jangan minta user mengetik ulang kode). Controller `restore()` memverifikasi `arsip_id` (`BackupArsip::withoutGlobalScope('warung')->whereKey($arsipId)->where('tujuan','lokal')->where('status','sukses')->first()`) terhadap `$kodeId = session('backup_restore_kode_id')`: tolak dengan galat seragam `Kode pemulihan tidak ditemukan.` bila `$kodeId` null, arsip null, atau `(int)$arsip->kode_id !== (int)$kodeId`; status `gagal` atau tujuan `google_drive` juga ditolak. Ambil `$kodeBaris = BackupKode::withoutGlobalScope('warung')->find($kodeId)`; null → galat seragam. `$kodePakai = $kodeBaris->kode` (dekripsi cast `encrypted`). Lalu `pulihkan($pathLokal($a->nama_berkas), $target, $admin, $kodePakai)`. Setelah restore sukses via `arsip_id`: `session()->forget('backup_restore_kode_id')`.
- **Unggah .zip dari Drive sendiri:** tetap didukung — form multipart `file` + wajib `kode`; kode dipakai untuk mendekripsi arsip unggahan (`pulihkan` dengan kode eksplisit); kode salah → galat bersih `Sandi arsip tidak cocok` (RuntimeException dari `buka`, ditangkap controller → flash error seperti sekarang).
- Dropdown lama "Arsip lokal" (`#arsip-lokal`) **dihapus total** — tidak ada dua jalur membingungkan.
- Throttle: cari `throttle:5,1`, restore `throttle:3,1` (tetap), ganti kode `throttle:5,1`, sync `throttle:5,1`.

### D.7 Halaman Backup (`backup.index`) — ringkas (rincian di H)

Kartu "Kode pemulihan" paling atas (kode aktif monospace berkelompok + Salin + Ganti kode + daftar kode sebelumnya), kartu Backup lokal (tombol aktif + info kuota), kartu Google Drive (tombol "Sync ke Google Drive" bila terhubung), kartu Daftar Arsip (tetap, kolom sama), kartu Pulihkan (input kode + "Cari arsip" + hasil + form unggah). `@unless ($passphraseSiap)` dan semua teks "Sandi backup belum diatur — hubungi pemilik platform." dihapus.

---

## E. Skema DB + migrasi

### E.1 `database/migrations/2026_12_15_000005_create_backup_kodes_table.php`

Tabel `backup_kodes`:

| Kolom | Tipe | Catatan |
|-------|------|---------|
| id | bigIncrements | |
| warung_id | foreignId | FK `warungs`, `cascadeOnDelete` |
| kode | text | ciphertext APP_KEY (cast `encrypted` di model), `$hidden=['kode']` |
| kode_hash | string(64) | `unique()` — `hash('sha256', kode ternormalisasi)` |
| aktif | boolean | default `true` |
| dibuat_pada | timestamp | |
| diganti_pada | timestamp nullable | diisi saat kode digantikan |

Index: `['warung_id','aktif']`. Kolom `kode_hash` sudah unique → query `cariDenganKode` O(1).

### E.2 `database/migrations/2026_12_15_000006_add_kode_id_to_backup_arsips_table.php`

- `$table->foreignId('kode_id')->nullable()->after('warung_id')->constrained('backup_kodes')->nullOnDelete();`
- **Pilihan: `nullOnDelete`** — alasan satu kalimat: baris kode boleh terhapus (mis. warung dihapus lewat cascade `backup_kodes`) tanpa menggagalkan penghapusan arsip; arsip lama dengan `kode_id` null tetap valid secara historis.
- Index `kode_id` (sudah dibuat oleh `foreignId()->constrained()` sebagai FK index; cukup).
- Timestamp > `2026_12_15_000004` ✓ (000005, 000006).

### E.3 Perubahan model

- **Model baru `App\Models\BackupKode`**: use `MilikWarung`; `$table='backup_kodes'`; `public $timestamps=false`; `$fillable=['warung_id','kode','kode_hash','aktif','dibuat_pada','diganti_pada']`; `$hidden=['kode']`; casts `kode => 'encrypted'`, `dibuat_pada/diganti_pada => 'datetime'`. Method:
  - `static aktifUntuk(Warung $warung): self` — dalam `DB::transaction`: `static::withoutGlobalScope('warung')->where('warung_id',$warung->getKey())->where('aktif',true)->first()`; bila tidak ada → buat (`warung_id = $warung->getKey()` eksplisit di `creating`, `kode = buatAcak()`, `kode_hash = hash('sha256',$kode)`, `aktif=true`, `dibuat_pada=now()`); firstOrCreate-style atomik.
  - `static ganti(Warung $warung): self` — transaksi: set baris aktif lama via `static::withoutGlobalScope('warung')->where('warung_id',$warung->getKey())->where('aktif',true)->update(['aktif'=>false,'diganti_pada'=>now()])`, lalu buat kode baru aktif; kembalikan baris baru.
  - **WAJIB `withoutGlobalScope('warung')` untuk semua SELECT/UPDATE baris kode per warung** (`aktifUntuk`/`ganti`). Alasan: global scope `MilikWarung` menambah `WHERE warung_id IS NULL` bila tidak ada warung aktif (mis. di command `warungku:backup-harian` yang tidak punya warung aktif), sehingga tanpa `withoutGlobalScope('warung')` query tidak pernah menemukan baris warung itu dan tiap run harian membuat kode aktif BARU (duplikat aktif). Saat update baris lama pakai `withoutGlobalScope('warung')->whereKey(...)`. `cariDenganKode` memang lintas warung → tetap `withoutGlobalScope('warung')->where('kode_hash',$hash)->first()`.
  - `static cariDenganKode(string $input): ?self` — `$kode = self::normalisasi($input)`; null → null; `static::withoutGlobalScope('warung')->where('kode_hash', hash('sha256',$kode))->first()`.
  - `static normalisasi(string $input): ?string`, `static format(string $kode): string`, `static buatAcak(): string` (lihat D.1).
- **`App\Models\BackupArsip`**: tambah `kode_id` ke `$fillable`. Konstanta/tabel/hidden TIDAK berubah.

---

## F. Daftar berkas yang disentuh

| Path | Perubahan |
|------|-----------|
| `config/backup.php` | Hapus key `passphrase`; hapus `retensi => 14`; tambah `retensi_hari => 90`, `kuota_lokal_byte => 2 * 1024 * 1024 * 1024`. `lokal_dir`, `folder_drive`, `max_upload` tetap. |
| `app/Services/ArchiveCrypto.php` | Konstruktor `__construct(string $passphrase)` wajib + validasi kosong → `RuntimeException('Kode pemulihan tidak valid.')`; hapus `passphrase()` dan fallback config; `buka/daftarEntri/ambilIsi` passphrase wajib `string`; mekanisme AES-256 internal tetap. |
| `app/Services/BackupService.php` | `jalankan()` hanya lokal (hapus blok Drive 259–276, hapus `passphrase()` 215), ambil kode aktif, `buatArsip`/`catat` menerima kode/`kode_id`; `terapkanRetensi()` aturan 90 hari + kuota 2 GB + gagal 30 hari; method baru `sinkronDrive(Warung): array`; `pulihkan(..., string $kode)` + `validasiArsip(string,string)` passphrase eksplisit. |
| `app/Models/BackupKode.php` | BARU (lihat E.3). |
| `app/Models/BackupArsip.php` | Tambah `kode_id` ke `$fillable`. |
| `app/Http/Controllers/BackupController.php` | Hapus `passphraseSiap` + cek passphrase di `index()`/`jalankan()`; `index()` kirim `kodeAktif`, `kodeSebelumnya`, `kuotaLokalByte` (+`arsips, drive, driveTerhubung, warungKosong, totalUkuranLokal`); method baru `gantiKode()`, `sinkronDrive()`, `cariArsip()`; `restore()` diperbarui (wajib `kode`, verifikasi kode↔arsip via `kode_id`/hash, `pulihkan` dengan kode). Kode TIDAK di-flash/old input. |
| `app/Console/Commands/BackupHarian.php` | Hapus cek passphrase + Log::error + FAILURE; signature: `{--warung=}` saja (`--tujuan` DIHAPUS — Drive manual saja, tidak ada jalur kedua); loop sama, `jalankan($warung,'otomatis')`; pesan log baru per warung gagal (`Log::error('Backup harian warung gagal', ['warung_id'=>..., 'pesan'=>...])`, lanjut warung berikutnya). |
| `database/migrations/2026_12_15_000005_create_backup_kodes_table.php` | BARU (E.1). |
| `database/migrations/2026_12_15_000006_add_kode_id_to_backup_arsips_table.php` | BARU (E.2). |
| `routes/web.php` | Di grup `IsAdmin`, SEBELUM rute `/backup/{arsip}/...`: POST `/backup/kode/ganti` → `backup.kode.ganti` (`throttle:5,1`); POST `/backup/drive/sync` → `backup.drive.sync` (`throttle:5,1`); POST `/backup/restore/cari` → `backup.restore.cari` (`throttle:5,1`). Rute lama tetap. |
| `resources/views/backup/index.blade.php` | Kartu "Kode pemulihan" baru paling atas + daftar kode sebelumnya; hapus `@unless ($passphraseSiap)`; kartu lokal aktif + info kuota; kartu Drive tombol Sync bila terhubung; kartu Pulihkan: input `kode` + tombol "Cari arsip" + daftar hasil + form unggah; hapus dropdown `#arsip-lokal`. |
| `public/css/warungku.css` | Tambah kelas kecil `.kode-pemulihan` (font monospace, `word-break: break-all`, letter-spacing) bila diperlukan; selebihnya pakai kelas yang sudah ada. |
| `.env.docker.example` | Hapus baris 81 `WARUNGKU_BACKUP_PASSPHRASE=`. |
| `.env.live.example` | Hapus baris 67 `WARUNGKU_BACKUP_PASSPHRASE=`. |
| `tests/Feature/BackupTest.php` | 12 test lama dipertahankan dengan kontrak baru + test baru (daftar di I). |
| `CHANGELOG.md` | Tambah entri di `## [Belum Dirilis]` → `### Diubah` (jangan hapus entri job lain). |

TIDAK disentuh: `app/Services/GoogleDriveBackup.php` (isi tetap; hanya dipanggil), `app/Models/BackupGoogleDrive.php`, migrasi lama `000002/000003/000004`, OAuth flow, `.env`/`.env.docker`/`.env.live` nyata, semua file WIP job lain.

---

## G. Kontrak rute/endpoint

Semua di grup middleware `IsAdmin`, rute statis dideklarasikan SEBELUM `/backup/{arsip}/...`.

| Method | URI | Nama rute | Throttle | Kontroler@method | Permintaan | Respons/flash |
|--------|-----|-----------|----------|------------------|-----------|---------------|
| GET | `/backup` | `backup.index` | — | `BackupController@index` | — | View `backup.index` dengan `arsips, drive, driveTerhubung, warungKosong, totalUkuranLokal, kuotaLokalByte, kodeAktif, kodeSebelumnya, arsipHitungDrive(?), arsipHasilCari(?)` |
| POST | `/backup/jalankan` | `backup.jalankan` | `throttle:5,1` | `BackupController@jalankan` | — | Backup lokal saja; flash sukses lokal; TIDAK ada lagi cek passphrase/tombol disabled |
| POST | `/backup/kode/ganti` | `backup.kode.ganti` | `throttle:5,1` | `BackupController@gantiKode` | — (baru: `BackupKode::ganti`) | Flash sukses "Kode pemulihan baru dibuat. Arsip lama tetap memakai kode sebelumnya." → redirect `backup.index` |
| POST | `/backup/drive/sync` | `backup.drive.sync` | `throttle:5,1` | `BackupController@sinkronDrive` | — | Sukses: flash "N arsip diunggah, M dilewati." ; koneksi null/token mati: flash galat `PESAN_PERLU_HUBUNG_ULANG` |
| POST | `/backup/restore/cari` | `backup.restore.cari` | `throttle:5,1` | `BackupController@cariArsip` | `kode` (required string) | Cocok: render ulang `backup.index` dengan `$arsipHasilCari` (id baris kode saja, BUKAN nilai kode); tidak: flash galat seragam `Kode pemulihan tidak ditemukan.` |
| POST | `/backup/restore` | `backup.restore` | `throttle:3,1` | `BackupController@restore` | `warung_id` (required integer), `file` (nullable file mimes:zip, max `backup.max_upload`), `arsip_id` (nullable integer), `kode` (nullable string — wajib bila `file` ada, diabaikan bila `arsip_id`); wajib salah satu file/arsip_id | Sukses: flash "Restore selesai ke {warung}"; kode salah unggahan: flash `Sandi arsip tidak cocok`; Throwable: flash `Restore gagal. Tidak ada data yang berubah.` |
| GET | `/backup/drive/hubungkan` | `backup.drive.hubungkan` | — | `BackupController@hubungkanDrive` | — | Tidak berubah |
| GET | `/backup/drive/callback` (tetap seperti sekarang) | — | — | `BackupController@callbackDrive` | — | Tidak berubah |
| POST | `/backup/drive/putuskan` | `backup.drive.putuskan` | — | `BackupController@putuskanDrive` | — | Tidak berubah |
| GET | `/backup/{arsip}/unduh` | `backup.unduh` | — | `BackupController@unduh` | — | Tidak berubah (stream terenkripsi; pengguna memakai kode untuk membuka) |
| GET | `/backup/{arsip}/unduh-drive` | `backup.unduh-drive` | — | `BackupController@unduhDrive` | — | Tidak berubah |
| DELETE | `/backup/{arsip}` | `backup.hapus` | — | `BackupController@hapus` | — | Tidak berubah |

**Kontrak `cariArsip` — pilihan mekanisme (final):** validasi `kode` → normalisasi → `BackupKode::cariDenganKode($kode)`. Bila cocok: simpan HANYA id baris kode di session dengan key tetap `backup_restore_kode_id` (BUKAN kode mentah; kode mentah tidak pernah masuk session/flash/URL/old input), lalu render ulang view `backup.index` dengan `$arsipHasilCari` (koleksi arsip lokal sukses milik kode itu, lintas warung) dan `$kodeCariId` (untuk tampilan/penanda saja). Bila tidak cocok: flash galat seragam `Kode pemulihan tidak ditemukan.` + `session()->forget('backup_restore_kode_id')`. Form tiap baris hasil pencarian hanya membawa hidden `arsip_id` + select `warung_id` (required, opsi `warungKosong`) — TANPA input `kode`, TANPA hidden `kode_id_pilihan`; user cukup memilih arsip + warung kosong lalu tekan "Pulihkan" (tidak perlu mengetik ulang kode; id baris kode di session `backup_restore_kode_id` yang memverifikasi).

**Kontrak validasi `restore()` (final):**
1. `validate(['warung_id'=>'required|integer', 'file'=>'nullable|file|mimes:zip|max:'.(config('backup.max_upload')), 'arsip_id'=>'nullable|integer', 'kode'=>'nullable|string'])` + aturan "wajib salah satu file/arsip_id" seperti sekarang; `kode` WAJIB bila `file` ada, dan DIABAIKAN untuk jalur `arsip_id`.
2. Bila `arsip_id` terisi: ambil `BackupArsip::withoutGlobalScope('warung')->whereKey($arsipId)->where('tujuan','lokal')->where('status','sukses')->first()`; `$kodeId = session('backup_restore_kode_id')`; tolak dengan galat seragam `Kode pemulihan tidak ditemukan.` bila `$kodeId` null, arsip null, atau `(int)$arsip->kode_id !== (int)$kodeId`; status `gagal` atau tujuan `google_drive` juga ditolak. Ambil `$kodeBaris = BackupKode::withoutGlobalScope('warung')->find($kodeId)`; null → galat seragam. `$kodePakai = $kodeBaris->kode` (dekripsi cast `encrypted`).
3. Bila `file` terisi: `$kode = BackupKode::normalisasi($request->input('kode'))`; null/kosong → galat seragam; `$kodePakai = $kode` (kode TERNORMALISASI); kode salah saat dekripsi → `Sandi arsip tidak cocok`.
4. `$target = warungTargetRestore($warung_id)`; null → 404 seperti sekarang (warung kosong milik admin login — aturan tidak berubah; restore tetap satu transaksi).
5. Path: arsip lokal → `pathLokal($a->nama_berkas)` (file fisik harus ada, else galat); unggahan → `$request->file('file')->getRealPath()`.
6. `pulihkan($path, $target, $admin, $kodePakai)`; catch RuntimeException → flash pesannya; Throwable → `Restore gagal. Tidak ada data yang berubah.` Setelah restore sukses via `arsip_id`: `session()->forget('backup_restore_kode_id')`.

---

## H. Perubahan view/UI (`resources/views/backup/index.blade.php`)

Urutan kartu baru (baris lama 13–17 dan 112–149 dipotong/diganti):

1. **Kartu "Kode pemulihan"** (paling atas):
   - Teks kode aktif `BackupKode::format($kodeAktif)` dalam `<code class="kode-pemulihan">` (monospace, berkelompok 4 karakter dengan `-`).
   - Tombol **"Salin"** (`type="button"`, JS clipboard `navigator.clipboard.writeText` + fallback `select()`/`document.execCommand('copy')`; JS inline kecil di view, TIDAK ada interpolasi teks ke string JS).
   - Form POST `backup.kode.ganti` tombol **"Ganti kode"** dengan konfirmasi: `data-konfirmasi="Ganti kode? Arsip berikutnya memakai kode baru; arsip lama tetap memakai kode lama."` + `onsubmit="return confirm(this.dataset.konfirmasi)"` (pola wajib, DILARANG interpolasi teks ke string JS).
   - Peringatan singkat `.pesan.info`: "Kode ini diperlukan untuk memulihkan arsip. Simpan di tempat aman."
   - **Daftar "Kode sebelumnya"** hanya bila `$kodeSebelumnya->isNotEmpty()`: tabel kecil (Dibuat, Diganti, Kode) — kode lama ditampilkan berkelompok juga (bisa dibaca karena tersimpan terenkripsi APP_KEY).
2. **Kartu "Backup lokal server Warungku"** (`LABEL_LOKAL` tidak berubah):
   - Hapus `@unless ($passphraseSiap)` dan seluruh blok galat "Sandi backup belum diatur — hubungi pemilik platform." (baris 13–17).
   - Tombol "Backup sekarang" **selalu aktif** (hapus `disabled`).
   - Info kuota: `formatUkuran(totalUkuranLokal) dari formatUkuran(kuotaLokalByte)` (kelas `.redup .kecil`).
3. **Kartu "Google Drive"**:
   - Terhubung: email + tombol "Putuskan" (tetap) + form POST baru `backup.drive.sync` tombol **"Sync ke Google Drive"**; bila mudah, tampilkan hitungan arsip lokal sukses belum tersinkron (`$arsipBelumSync` dihitung di controller: jumlah arsip lokal sukses tanpa baris `google_drive` sukses `nama_berkas` sama) sebagai keterangan `.redup` "N arsip belum tersinkron".
   - Belum terhubung: link "Hubungkan Google Drive" (tetap).
4. **Kartu "Daftar Arsip"**: tabel kolom sama (Nama Berkas/Tujuan/Ukuran/Waktu/Pemicu/Status/Aksi; Unduh, Unduh Drive, Hapus). Tambahan kolom opsional "Kode" tidak wajib — dipilih: TIDAK ada kolom baru (lebih bersih; kode selalu terbaca di kartu pemulihan).
5. **Kartu "Pulihkan dari arsip"** (ganti baris 112–149):
   - Sub-form **"Cari arsip dengan kode"**: input `kode` (name `kode`, required, class `kode-pelunih` normalisasi visual — placeholder `XXXX-XXXX-...`), tombol **"Cari arsip"** POST `backup.restore.cari`.
   - Bila `$arsipHasilCari` ada: daftar hasil (Nama berkas, Tanggal, Ukuran) — tiap baris form POST `backup.restore` hanya membawa hidden `arsip_id` + select `#warung-tujuan` name `warung_id` required (opsi `$warungKosong`), TANPA input `kode`, TANPA hidden `kode_id_pilihan` (lihat G); user cukup memilih warung kosong lalu tekan "Pulihkan" — kode tidak perlu diketik ulang (verifikasi lewat session `backup_restore_kode_id`).
   - Sub-form **"Unggah berkas .zip"** tetap: input file `#file-restore` name `file` + input `kode` wajib + select `warung_id` + tombol "Pulihkan".
   - Dropdown lama "Arsip lokal" (`#arsip-lokal`) DIHAPUS.

CSS: pakai kelas yang sudah ada (`.kartu`, `.form-baris`, `.baris-form`, `.tombol`, `.pesan.*`, `.tabel-bungkus`, `.redup`, `.kecil`); tambah satu kelas `.kode-pemulihan` (monospace, `word-break: break-all`) di `public/css/warungku.css`.

JS: hanya (a) tombol Salin dan (b) `onsubmit="return confirm(this.dataset.konfirmasi)"` — pola aman yang sudah dipakai proyek; tanpa string JS yang diinterpolasi Blade.

---

## I. Perubahan test (`tests/Feature/BackupTest.php`)

### I.1 12 test lama — kontrak baru (jumlah tidak berkurang)

setUp: hapus `config(['backup.passphrase' => 'sandi-backup-uji-123'])` (baris 56) dan `'backup.retensi' => 14` (baris 58) → ganti `'backup.retensi_hari' => 90` + `'backup.kuota_lokal_byte' => 2*1024*1024*1024` (atau nilai uji kecil di test retensi/kuota). Helper test baru `kodeAktif(Warung): string` memanggil `BackupKode::aktifUntuk($warung)->kode`.

1. `test_backup_menghasilkan_arsip_terenkripsi_yang_bisa_dibuka` (300) — buat backup via POST `backup.jalankan`; buka arsip dengan `ArchiveCrypto::buka($path, $kodeAktif($warung))` (bukan sandi uji); sukses.
2. `test_arsip_mengandung_tabel_dan_file_yang_benar` (336) — sama, entri daftar pakai passphrase = kode aktif.
3. `test_passphrase_salah_gagal_bersih` (372) → **rename `test_kode_pemulihan_salah_gagal_bersih`** — `ArchiveCrypto::buka($path,'KODE-SALAH...')` throw `Sandi arsip tidak cocok`; hapus `config(['backup.passphrase'=>'sandi-yang-salah'])` baris 391.
4. `test_retensi_memangkas_lebih_dari_14` (409) → **ubah ke aturan 90 hari + kuota**: split jadi dua aspek dalam test yang sama ATAU gunakan config uji (`retensi_hari` kecil / `kuota_lokal_byte` kecil) — arsip tua (dibuat_pada digeser DB) dan arsip berlebih kuota dipangkas, baris terbaru selamat.
5. `test_restore_ke_warung_kosong_menghasilkan_baris_fk_benar` (500) — alur restore menyertakan `kode` (kode aktif) di POST `backup.restore`; hasil FK benar.
6. `test_restore_ditolak_untuk_warung_berisi` (587) — tambah `kode`; perilaku 404/gagal sama.
7. `test_akses_non_admin_403` (638) — tetap.
8. `test_tidak_ada_string_maine_s01` (675) — tetap, tanpa perubahan.
9. `test_unduh_arsip_lokal` (696) — tetap.
10. `test_drive_disconnect_menyembunyikan_token` (723) — tetap.
11. `test_state_backup_drive_terverifikasi_melalui_hash_equals` (749) — tetap.
12. `test_zip_tanpa_entri_acak_ditolak_restore` (773) — tetap, restore POST kini wajib `kode`.

### I.2 Test baru (minimal, nama final)

1. `test_kode_pemulihan_otomatis_dibuat_dan_tampil_di_halaman` — halaman `/backup` `assertSee` kode terformat; baris `backup_kodes` aktif tercipta; `assertSee` tombol "Salin" dan "Ganti kode".
2. `test_ganti_kode_arsip_lama_tetap_dengan_kode_lama` — buat backup (kode A) → POST ganti kode (kode B) → backup berikutnya menyimpan `kode_id` B; arsip lama `kode_id` A; daftar "Kode sebelumnya" berisi kode A (assertSee); restore arsip lama dengan kode A tetap sukses.
3. `test_restore_lintas_warung_dengan_kode_pemulihan` — warung-1 backup → admin warung-2 mencari dengan kode warung-1 (`backup.restore.cari`; session `backup_restore_kode_id` terisi) → arsip warung-1 muncul → POST `backup.restore` hidden `arsip_id` + `warung_id` TANPA `kode`/`kode_id_pilihan` → restore ke warung kosong milik admin-2 sukses (portabilitas); setelah sukses, `backup_restore_kode_id` terhapus dari session.
4. `test_kode_tidak_dikenal_pesan_seragam` — POST `backup.restore.cari` dengan kode acak → flash persis `Kode pemulihan tidak ditemukan.`; TIDAK assertSee nama warung/berkas.
5. `test_sync_drive_manual_mengunggah_yang_belum_ada` — `Http::fake()`; backup 2× lokal → POST `backup.drive.sync` → 2 baris `google_drive` sukses dengan `nama_berkas`,`sha256`,`kode_id`,`pemicu='manual'`; sync lagi → `dilewati` = 2, tidak ada baris baru.
6. `test_jalankan_tidak_lagi_mengunggah_ke_drive` — koneksi Drive aktif + `Http::fake` → POST `backup.jalankan` → TIDAK ada request HTTP keluar; tidak ada baris `google_drive`.
7. `test_kuota_lokal_memangkas_arsip_tertua` — `config(['backup.kuota_lokal_byte' => kecil])`; buat beberapa arsip (dibuat_pada digeser) → terapkanRetensi → yang tertua dihapus (file fisik tidak ada, baris hilang), terbaru selamat.
8. `test_retensi_90_hari_menghapus_arsip_tua` — arsip sukses lokal+Drive (Drive di-fake/mock) `dibuat_pada` > 90 hari → terhapus dua tujuan; arsip 89 hari selamat.
9. `test_halaman_menampilkan_kode_tombol_sync_dan_input_kode` — `assertSee` kartu "Kode pemulihan", tombol "Sync ke Google Drive" (dengan koneksi terhubung), input name `kode`, TIDAK assertSee `passphraseSiap`/teks "Sandi backup belum diatur".

Total test ≥ 12 lama + 9 baru = ≥ 21.

---

## J. Langkah pasca-deploy milik pemilik

1. Dump DB (safety) → jalankan migrasi live: `2026_12_15_000005_create_backup_kodes_table.php` dan `2026_12_15_000006_add_kode_id_to_backup_arsips_table.php` (kode aktif per warung dibuat otomatis saat admin pertama membuka laman Backup / backup pertama berjalan).
2. Bind mount `/srv/maine-s01/data1/warungku-backup` → `storage/app/backup-lokal` TETAP (tidak berubah).
3. Cron host tetap `php artisan schedule:run` (jadwal 03:00 di `routes/console.php:11` tidak berubah).
4. **TIDAK perlu env passphrase lagi** — `.env.live` tidak butuh variabel baru; baris `WARUNGKU_BACKUP_PASSPHRASE=` (bila ada, kosong) boleh dihapus manual oleh pemilik, tidak wajib.
5. Google Drive tetap pakai GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI yang sudah ada; setiap admin warung menekan "Sync ke Google Drive" sendiri bila ingin salinan Drive.
6. Setelah deploy, admin warung membuka laman Backup sekali untuk melihat/mencatat kode pemulihan (atau langsung saat backup pertama jalan).

---

## K. Verifikasi mekanis (acceptance) + E2E

### K.1 Acceptance mekanis (bisa diperiksa orchestrator; Coder TIDAK menjalankan test/migrate)

1. **Tidak ada jejak sandi platform** (harus 0 hasil di app/config/resources/routes):
   `grep -rn "WARUNGKU_BACKUP_PASSPHRASE\|backup\.passphrase\|Sandi backup belum diatur\|passphraseSiap" app config resources routes`
   (di `tests/` disesuaikan: string `backup.passphrase` juga harus 0 hasil; nama env boleh muncul HANYA sebagai bacaan uji negatif bila test men-assert ketiadaannya — target: 0).
2. **Lint semua PHP yang disentuh:** `php -l app/Services/ArchiveCrypto.php app/Services/BackupService.php app/Http/Controllers/BackupController.php app/Console/Commands/BackupHarian.php app/Models/BackupKode.php app/Models/BackupArsip.php database/migrations/2026_12_15_000005_*.php database/migrations/2026_12_15_000006_*.php` (semua "No syntax errors").
3. **Rute terdaftar:** `php artisan route:list` berisi `backup.kode.ganti`, `backup.drive.sync`, `backup.restore.cari`, semua dengan throttle di grup `IsAdmin`, dan deklarasi statisnya berada SEBELUM `/backup/{arsip}/...` di `routes/web.php` (`grep -n "backup.kode.ganti\|backup.drive.sync\|backup.restore.cari\|backup/{arsip}" routes/web.php` — urutan cocok).
4. **Migrasi:** dua file baru ada dengan timestamp `2026_12_15_000005`/`000006` (> `000004`); `migrate:fresh` di lingkungan uji milik orchestrator harus lulus (kolom `kode_hash` unique, FK `kode_id` nullOnDelete).
5. **Config:** `grep -n "retensi_hari\|kuota_lokal_byte" config/backup.php` ada; `grep -n "'retensi'" config/backup.php` = 0; `grep -n "passphrase" config/backup.php` = 0.
6. **Hitungan test:** `grep -c "public function test_" tests/Feature/BackupTest.php` ≥ 21; nama baru ada semua (I.2).
7. **View:** `grep -n "passphraseSiap" resources/views/backup/index.blade.php` = 0; `grep -n "kode-pemulihan\|restore.cari\|drive.sync\|kode.ganti" resources/views/backup/index.blade.php` ≥ 1 masing-masing; tidak ada string JS yang diinterpolasi Blade (`grep -nE '"[^"]*\{\{' resources/views/backup/index.blade.php` = 0 di area JS).
8. **Model:** `grep -n "encrypted" app/Models/BackupKode.php` ada; `grep -n "random_bytes" app/Models/BackupKode.php` ada; `grep -rn "rand(" app/Models/BackupKode.php` = 0.
9. **Tidak ada kode di log/flash/URL:** `grep -rn "PESAN_PERLU_HUBUNG_ULANG" app/Services app/Http/Controllers` hanya dipakai sebagai PESAN (bukan isi kode); `grep -n "session.*kode\|->with('kode'\|withInput" app/Http/Controllers/BackupController.php` tidak men-flash kode.
10. **`.env` example:** `grep -n "WARUNGKU_BACKUP_PASSPHRASE" .env.docker.example .env.live.example` = 0; file `.env*` lain tidak berubah (`git diff --name-only` memuat hanya daftar F).
11. **CHANGELOG:** entri baru di bawah `### Diubah` pada `## [Belum Dirilis]` ada; entri `### Ditambahkan` job lain utuh.
12. **Tanpa `kode_id_pilihan`:** `grep -n "kode_id_pilihan" docs/RENCANA-2026-12-15-BACKUP-MANDIRI.md` = 0 dan `grep -n "backup_restore_kode_id" docs/RENCANA-2026-12-15-BACKUP-MANDIRI.md` ≥ 1.
13. **Global scope kode:** `grep -nE "where\('warung_id'.*aktif|aktifUntuk" docs/RENCANA-2026-12-15-BACKUP-MANDIRI.md` menunjukkan desain `aktifUntuk`/`ganti` memakai `withoutGlobalScope('warung')` (bukan `static::query()` polos).

### K.2 E2E (milik pemilik/orchestrator setelah deploy)

1. Admin buka `/backup` → kartu Kode pemulihan tampil (52 karakter berkelompok 13×4) tanpa pesan sandi platform.
2. Tekan "Backup sekarang" → arsip lokal muncul di Daftar Arsip, status sukses, file fisik terenkripsi AES-256 di `storage/app/backup-lokal`.
3. Unduh arsip → buka di utilitas zip dengan kode → terbuka; dengan kode salah → ditolak.
4. Tekan "Ganti kode" (konfirmasi) → kode baru muncul, kode lama masuk "Kode sebelumnya"; backup lagi → arsip baru memakai kode baru; restore arsip lama dengan kode lama sukses ke warung kosong.
5. Cari arsip dengan kode warung A dari admin warung B → arsip A muncul → restore ke warung kosong B sukses (FK benar).
6. Hubungkan Drive → "Backup sekarang" TIDAK mengunggah; "Sync ke Google Drive" mengunggah semua arsip lokal sukses; sync kedua → semua dilewati; file muncul di folder Drive `Warungku`.
7. Putuskan Drive → tombol Sync hilang / sync menampilkan "Akun Drive perlu dihubungkan ulang".
8. Retensi: tunggu/geser data → arsip > 90 hari hilang dua tujuan; kuota: tambah arsip melewati 2 GB → tertua terhapus; arsip gagal > 30 hari dibersihkan.
9. `warungku:backup-harian` manual (di server uji) → semua warung terbackup lokal dengan kode aktif masing-masing; `--tujuan=drive` error argumen (opsi dihapus).
10. Log server: tidak ada string kode pemulihan di `storage/logs` maupun log Laravel.

---

## L. Risiko & hal yang TIDAK boleh berubah

1. **Jangan sentuh live service / DB produksi** dan jangan tulis/menyebarkan `.env`, `.env.docker`, `.env.live`, atau secret apa pun. File `.env*` yang diubah HANYA dua `.example`.
2. **Isi arsip/manifest TIDAK berubah** — `TABEL_WARUNG` (44), `TABEL_LAIN` (75), `manifest_version`, `verifikasiArsip`, `parseSha256Sums`, `eksekusiRestore`, remap ID/FK, `salinGambarKeDaftar`, `pastikanAdminPemulih` tetap persis seperti sekarang. Yang berubah hanya sumber passphrase dan metadata `kode_id`.
3. **Keamanan restore TIDAK longgar:** restore hanya ke warung kosong milik admin login (`warungTargetRestore`), `pulihkan()` satu transaksi; akses lintas-tenant arsip HANYA lewat kode yang cocok (hash sha256), selain itu tetap 404 (`pastikanMilikWarungAktif` untuk jalur warung sendiri). Kode TIDAK BOLEH masuk log, flash, URL, atau old input; `$hidden=['kode']` di `BackupKode`.
4. **OAuth Drive & `backup_google_drives` tidak berubah** — skema, model, flow `hubungkan/callback/putuskan`, scopes, `unduhDrive`, `unduh` (proxy stream) tetap. `GoogleDriveBackup.php` tidak diedit; hanya dipanggil dari `sinkronDrive` dan `terapkanRetensi`.
5. **Jangan tambah paket composer/Node**, jangan gambar/aset raster, jangan file `.env` baru, jangan migrasi pengeditan data lama (re-enkripsi arsip lama TIDAK dilakukan — kode lama tetap valid via daftar kode sebelumnya).
6. **Jangan sentuh file WIP job lain**: `compose.yaml`, `.pipeline/`, `compose.yaml.bak-20261215-restart`, `docs/RENCANA-2026-12-15-BACKUP-WARUNG.md`, dokumen rencana/diagram lain, `warungku-share.7z`. `CHANGELOG.md` hanya ditambah entri (file dipakai sesi paralel — edit kecil, jangan reformat).
7. **Risiko diketahui:**
   - Arsip lama (sebelum fitur ini, bila ada di produksi) dibuat dengan passphrase platform lama — tidak bisa dipulihkan dengan kode pemulihan. Mitigasi: dokumentasikan di J bahwa arsip lama era passphrase perlu dibuka dengan passphrase lama secara manual bila ada; fitur baru selalu menghasilkan arsip baru berkode.
   - `kode_hash` unique global: dua warung TIDAK mungkin berbagi kode acak 52 karakter (probabilitas aba-aba); tetap satu indeks unik global untuk pencarian lintas warung.
   - Unggah Drive massal saat sync pertama bisa lambat untuk banyak arsip > `max_upload` (200 MB) — file > max_upload TIDAK dibatasi di lokal, tapi `unggah` Drive tetap mengikuti batas server; sync melewati kegagalan per-arsip (baris `gagal` + `pesan_gagal`) dan tidak menggagalkan seluruh batch.
   - Kuota 2 GB hanya menghitung baris DB; file yatim (tanpa baris) tidak terdeteksi — diterima, karena semua penulisan fitur baru selalu lewat `catat()`.
8. **Jangan ganti nama rute lama** (`backup.index/jalankan/restore/unduh/unduh-drive/hapus/drive.*`) — view dan test lain merujuknya; hanya TAMBAH tiga rute baru.

---

TASK DONE - RENCANA DITULIS, MENUNGGU PERSETUJUAN PEMILIK
