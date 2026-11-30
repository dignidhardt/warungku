# RENCANA — Landing Page, Akun Pengguna (UID), dan Alur Masuk Warungku

- **Tanggal:** 2026-11-30
- **Status:** MENUNGGU PERSETUJUAN (belum ada kode ditulis)
- **Baseline repo:** `a231411` (working tree bersih, hanya `docs/diagram-*` untracked milik kuliah — tidak disentuh)
- **Keputusan pemilik (terkonfirmasi via tanya-jawab):** entitas akun pengguna baru + migrasi otomatis; daftar pakai OTP WhatsApp; undangan hanya memberi akses ke list; tema gelap seluruh aplikasi; daratan default pasca login = Home.

---

## 1. Latar & Masalah

Alur saat ini membingungkan: `/` langsung me-redirect ke login **warung** (`/warung/masuk`, guard `warung`) → lalu login **user staf** (`/warung/user/login`, guard `web`). Tidak ada:

- landing page publik yang menjelaskan alur,
- identitas "orang" — satu akun yang bisa punya akses ke **banyak** warung,
- UID untuk sistem undangan antar-pengguna.

## 2. Arsitektur: Identitas Tiga Lapis

| Lapis | Tabel | Guard | Peran |
|---|---|---|---|
| **Akun pengguna** (orang) | `penggunas` (BARU) | `pengguna` (BARU) | Login di landing, punya UID, pemilik/anggota warung |
| **Warung** (tenant) | `warungs` (ada) | `warung` (ada) | Konteks "warung aktif" dalam sesi — dipakai ulang apa adanya |
| **Staf panel** | `users` (ada) | `web` (ada) | Admin/Kasir/Gudang — alur lama butir 5, **tidak berubah** |
| **Pivot akses** | `anggota_warung` (BARU) | — | M:N pengguna↔warung (`pemilik`/`anggota`) |

Prinsip: alur lama `/warung/user/login` (login staf + panel log) **tetap utuh**. Lapisan pengguna hanya menambahkan "shell" di depannya.

## 3. Skema DB & Migrasi (4 file)

1. `create_penggunas_table` — `id`, `uid` char(8) **unique**, `nama` (100), `telepon` string(20) **unique** (E.164, wajib — verifikasi OTP), `email` nullable **unique**, `email_terverifikasi` bool default false, `google_id` nullable **unique**, `password`, `remember_token`, timestamps.
2. `create_anggota_warung_table` — `pengguna_id` FK cascade, `warung_id` FK cascade, `peran` enum(`pemilik`,`anggota`) default `anggota`, timestamps, **unique(pengguna_id, warung_id)**, index `warung_id`.
3. `migrasi_warung_ke_pengguna` — backfill idempoten: tiap baris `warungs` → `penggunas` (nama, telepon, email, `email_terverifikasi`, **hash sandi disalin**, `google_id` disalin) + baris pivot `pemilik`. ⚠️ Pitfall: cast `hashed` pada model bisa meng-hash ulang hash bcrypt — salin lewat jalur yang dijamin tidak double-hash, dan **test: login dengan sandi warung lama pasca-migrasi harus sukses**.
4. `warungs_telepon_nullable` — warung yang dibuat dari tab Warungku tidak lagi wajib punya telepon (login warung memakai **nama**; telepon hanyalah jejak daftar). MySQL unique index menerima banyak NULL. `down()` mengembalikan NOT NULL hanya bila tak ada NULL.

**UID:** 8 karakter, alfabet 32 karakter tanpa yang ambigu (tanpa `0 O 1 I L`), huruf besar, dibuat otomatis di hook `creating` + backfill, collision-safe (retry atas unique).

## 4. Rute

**Baru:**

| Rute | Fungsi |
|---|---|
| `GET /` | Landing Home (menggantikan redirect ke `/warung/masuk`) |
| `GET/POST /masuk` | Login akun pengguna: telepon **atau** email + sandi; tombol Google bila terikat |
| `GET/POST /daftar` | Daftar pengguna: Nama + Telepon (OTP) + sandi + konfirmasi; email opsional verifikasi popup Google |
| `POST /daftar/otp/periksa` | Verifikasi OTP daftar (reuse `OtpService` — konteks konstanta server tetap `daftar-warung`) |
| `GET /auth/google/pengguna` | Login Google pengguna (state prefix baru `login-pengguna:` via callback bersama) |
| `GET /warungku` | Tab Warungku: list warung dari pivot (guard `pengguna`; guest → `/masuk`) |
| `POST /warungku/buat` | Buat warung: nama + sandi admin pertama (+konfirmasi) → `SeedMasterWarung` + user admin pertama + pivot `pemilik` |
| `POST /warungku/{warung}/pilih` | Cek akses pivot → login guard `warung` untuk warung itu → redirect **`/warung/user/login` (alur lama)** |
| `POST /warungku/{warung}/undang` | Pemilik mengundang via UID anggota → baris pivot `anggota` |
| `GET /pengaturan` | Laman Pengaturan (tema + info akun/UID) — guard `pengguna` |
| `POST /keluar` | Logout pengguna + bersihkan juga guard `warung` & `web` (satu tombol keluar total) |

**Ditutup/dialihkan:** `GET/POST /warung/masuk` → 302 ke `/masuk`; `GET/POST /warung/daftar` → 302 ke `/daftar`; login Google warung lama (`/auth/google/warung`) dialihkan ke `/masuk` (binding `google_id` hasil migrasi membuat login Google tetap jalan sebagai pengguna).

**Tetap hidup:** `/warung/user/login`, `/warung/keluar`, seluruh rute panel, dan `/login` (guard web lama — kompatibilitas, tak lagi dilink dari UI).

## 5. Spesifikasi UI

Semua laman baru memakai CSS `public/css/warungku.css` (tanpa Node, sesuai konvensi).

**Top-bar landing** (layout baru `layouts/landing.blade.php`, terpisah dari panel): kiri = brand **Warungku** (toska); **tengah** = menu `Home` `Warungku` `Masuk` center-aligned; kanan = tombol lonceng (placeholder: dropdown kosong "Belum ada notifikasi"). Tab aktif ter-highlight. Sudah login → `Masuk` berubah jadi **`Akun`** (dropdown, **tanpa laman sendiri**): header nama + UID, item `Pengaturan`, item `Keluar` (POST).

**Home** — kosong sesuai permintaan: satu hero warna khas (toska) berisi nama app + satu kalimat; guest melihat CTA Masuk/Daftar; yang login melihat sapaan singkat. Tidak ada konten lain.

**Masuk / Daftar** — pola `.kotak-auth` yang sudah ada; daftar memakai alat OTP + popup verifikasi Google yang sudah ada (marker session pindah ke `Pengguna::tandai*Terverifikasi` dengan kunci `pengguna.verifikasi.*` — terpisah dari `warung.verifikasi.*`).

**Warungku** (login) — `.kontainer-patokan` (760px, center — patokan sama dengan Tutup Buku) berisi satu kartu: daftar warung milik akun (nama + lencana Pemilik/Anggota), tiap baris tombol **"Buka Panel"** (= pilih warung → alur login lama); pemilik melihat daftar anggota + form **"Undang (UID)"**; tombol **"+ Buat Warung"** di atas kartu (form: Nama Warung, Kata Sandi Admin Pertama + konfirmasi — sandi diminta eksplisit karena hash akun tidak bisa dipakai ulang). Empty state ramah bila belum tergabung.

**Pengaturan** (login) — `.kontainer-patokan` sama, kartu berisi: (1) blok **Tema** — toggle segmen dua pilihan, **kiri "Gelap", kanan "Terang"**; (2) blok **Akun** — nama, **UID + tombol salin**, telepon/email.

## 6. Tema Gelap/Terang (seluruh aplikasi)

- Override satu blok CSS `:root[data-tema='gelap'] { --teks, --latar, --putih, --garis, --tint, ... }` — CSS sudah var-based, komponen ikut otomatis.
- **Audit warna hardcode**: grep hex di `warungku.css` + inline style view; yang penting fungsional ditukar ke variabel.
- Persist **localStorage** (`warungku-tema`), default Terang; skrip inline di `<head>` semua layout (termasuk laman auth standalone) set `data-tema` **sebelum CSS** (anti-kedip). Toggle di Pengaturan menulis langsung (tanpa reload).
- Panel POS ikut otomatis lewat variabel; perubahan fungsional lain di panel: **nol**.

## 7. Keamanan & Ketahanan

- Limiter per-IP baru di `bootstrap/app.php`: `pengguna-masuk`, `pengguna-daftar` (30/menit) + kuota per-akun 5/menit di controller — pola identik alur warung.
- Throttle `warung-user-login` & `warung-masuk` lama tetap.
- `pilih warung` memvalidasi keanggotaan pivot **sebelum** login guard warung; logika `keluarkanSesiWebWarungLain` dipakai ulang (diekstrak helper agar tidak duplikat).
- Listener `login_logs` (event Login) dipastikan tidak gagal untuk login tanpa konteks warung (login pengguna) — masuk test.
- CSRF semua POST; konfirmasi JS memakai pola `data-konfirmasi` (anti-XSS); pesan UID tidak menjadi oracle enumerasi (UID acak 8 char).

## 8. Fase Eksekusi (pipeline, setelah persetujuan)

| Fase | Isi |
|---|---|
| **M** | Dump dev DB dulu (var `MYSQL_ROOT_PASSWORD`, cek non-empty) → 4 migrasi + backfill + test sandi-lama-masih-login |
| **S1** | Layout landing + top-bar + Home kosong + root route + CSS |
| **S2** | Guard/provider `pengguna`, model, masuk/daftar (+OTP, Google), tutup & redirect jalur warung lama |
| **S3** | Akun dropdown (Pengaturan/Keluar) + laman Pengaturan (toggle tema + UID) |
| **S4** | Tema gelap: blok CSS + audit hardcode + head script semua layout |
| **S5** | Tab Warungku: list, buat warung (seed + admin pertama), pilih warung → alur login lama |
| **S6** | Undangan via UID + lonceng placeholder |
| **QA** | Test suite ter-guard (`docker exec -e APP_ENV=testing -e DB_DATABASE=warungku_test -e CACHE_STORE=array warungku-dev-app php artisan test`) + E2E browser |

**E2E skenario utama:** daftar (OTP dari log dev) → login → top-bar berubah Akun → Pengaturan (toggle tema, persist refresh) → buat warung → muncul di list → pilih → laman login user lama → login admin → panel → undang akun kedua via UID → akun kedua melihat warung di listnya → Keluar.

## 9. Di Luar Scope (disengaja)

- Notifikasi nyata di lonceng (placeholder saja), hapus/keluar anggota, reset sandi pengguna, edit profil, perubahan panel POS selain tema, deploy live/Amelia (keputusan terpisah setelah dev lulus).

## 10. Kriteria Selesai

1. `/` = landing dengan top-bar center (Home, Warungku, Masuk, lonceng); guest ke `/warungku` dialihkan ke `/masuk`.
2. Daftar OTP → login → `Masuk` menjadi `Akun` (dropdown Pengaturan/Keluar berfungsi).
3. Pengaturan: lebar container identik Tutup Buku; toggle Gelap/Terang efektif di seluruh halaman dan persist.
4. Buat warung dari tab Warungku → ter-seed → pilih → alur login lama → panel jalan dengan data warung baru.
5. UID unik tampil & bisa disalin; undangan UID menambah warung ke list akun lain.
6. Warung existing (mis. Warung Dev) bisa login sebagai pengguna hasil migrasi dengan **sandi lama** dan berperan `pemilik`.
7. Test suite hijau (invokasi ter-guard) + E2E lulus.
