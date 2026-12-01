# RENCANA — Patch UI & Alur Daftar/Login Terpadu Warungku

Tanggal: 2026-12-01 · Repo: `~/Documents/Workspace/warungku` (branch `Warungku-simplified`, B0 terakhir `560fbaa`)
Jalur eksekusi: **quickcode-pipeline** (permintaan eksplisit pengguna).

## Keputusan yang menunggu konfirmasi (default = rekomendasi saya)

Clarify 2026-12-01 timeout; 5 keputusan ini memakai default rekomendasi.
Bila kamu ingin beda, sebut nomornya saat menyetujui rencana.

| # | Pertanyaan | Default dipakai |
|---|---|---|
| K1 | Model login terpadu (item 3) | **Auto-provision akun panel per keanggotaan** — pivot `anggota_warung.peran` → `admin/kasir/gudang`; pilih warung → langsung masuk panel. Bukan refactor penuh ke guard pengguna. |
| K2 | Akun staff lama (admin/kasir/gudang via menu Karyawan) | **Dinonaktifkan** — tidak bisa login lagi, histori `user_id` utuh; anggota baru via undangan UID. |
| K3 | Pengganti tombol "Buka Panel" (item 5) | **Kartu warung diklik = langsung masuk panel**. |
| K4 | Laman "Home" yang dikosongkan (item 6) | **Home landing** (halaman top-bar Home/Warungku/Akun). Beranda panel (dashboard statistik) TIDAK disentuh. |
| K5 | Target menu "Dokumentasi" (item 7) | **Laman placeholder `/dokumentasi` kosong**, diisi kemudian. |

Jawaban atas pertanyaanmu di item 5 ("Tidak merusak alur, kan?"): **tidak**, selama kartu-klik menggantikan tombol dengan rute `warungku.pilih` yang sama (POST + CSRF tetap). Yang hilang cuma pemicunya, bukan alurnya.

## Item 1 — Alur Daftar (`/daftar`)

1. **Bug badge**: "✓ terverifikasi" tampil sebelum apa pun dimasukkan. Akar (hipotesis terverifikasi baca kode): marker verifikasi sesi (`Pengguna::teleponTerverifikasi()`) dari attempt sebelumnya masih hidup saat form dibuka ulang — `showDaftar` tidak membersihkannya. Fix: buka `/daftar` = mulai bersih (marker verifikasi dibuang di `showDaftar`); badge hanya muncul setelah verifikasi sukses di kunjungan itu.
2. **Hapus verifikasi email dari form Daftar**: tombol "Verifikasi", badge, popup Google, dan validasi wajib-terverifikasi dihilangkan dari daftar. Email = input opsional biasa. (Verifikasi email tetap ada — dipindah ke Pengaturan, lihat item 4.)
3. **Telepon**: teks tombol "Verifikasi" → **"Kirim OTP"**; badge tetap hanya setelah OTP sukses. Tombol "Kirim OTP" & "Periksa OTP" pakai kelas CSS yang sama (ukuran identik).
4. **"Daftar dengan Google"**: tombol baru di `/daftar` → rute Google eksisting (`pengguna.google`). Callback dibedakan intent daftar:
   - Google email sudah terikat akun pengguna → login normal (bukan error).
   - Akun baru → **laman lengkapi-data baru** (`/daftar/lengkapi`, terlindungi marker sesi): Nama, Nomor Telepon, Kata Sandi, Konfirmasi Kata Sandi. Email = email Google (terverifikasi, tampil readonly). **Telepon di alur ini TANPA OTP** (disimpan belum-terverifikasi).
   - Telepon duplikat / sandi < 8 karakter → validasi biasa.

## Item 2 — Laman Warung (panel)

1. **Toggle tema** di top-bar panel (`layouts/app.blade.php`), di samping judul: satu tombol ikon — bulan sabit saat gelap / matahari saat terang — menulis `data-tema` + `localStorage['warungku-tema']` (mekanisme eksisting, tanpa FOUC).
2. **Sidebar**: jarak antara blok "Warung <nama>" dan menu "Beranda" diperbesar (margin CSS).

## Item 3 — Login terpadu (default K1 + K2)

- **Migrasi**: `anggota_warung.peran` enum `pemilik|anggota` → `admin|kasir|gudang` (data: pemilik → admin, anggota → kasir; peran bisa diubah kemudian).
- **Pilih warung = langsung masuk**: `WarungkuController::pilih` — cek keanggotaan aktif → pastikan akun panel (tabel `users`) per pasangan (pengguna, warung) ada (username slug unik, password acak tak-terpakai) → sinkron `role` dari pivot → login guard `web` + set sesi warung (evict sesi warung lain, seperti sekarang) → redirect Beranda panel. **Tidak ada lagi laman login staff** di jalur ini.
- **Peran = sumber kebenaran di pivot** (tersimpan di akun utama). Akun panel hanyalah "shell" yang di-sync. Satu orang = satu peran per warung — pemilik tidak bisa "login sebagai Kasir/Gudang".
- **Rute login lama**: `/warung/user/login` (GET+POST) dan `/login` → redirect ke `/masuk`. Panel `login_logs` tetap terisi (akun panel, peran dari pivot).
- **Menu Karyawan** (dibatasi admin) → diganti **kelola anggota & peran**: daftar keanggotaan warung + ubah peran (admin/kasir/gudang). Undangan via UID tetap. Pembuatan akun dengan password manual dihentikan (K2).

## Item 4 — Pengaturan

1. **Indikator verifikasi**: Telepon & Email — centang hijau bila terverifikasi; bila belum, tombol **"Verifikasi"** ukuran identik keduanya. (Telepon hasil daftar OTP dianggap terverifikasi.)
2. **Edit (pena)** di kanan Nama, Telepon, Email:
   - Nama → simpan langsung.
   - Telepon → isi nomor baru → **Kirim OTP** → periksa → baru tersimpan (nomor lama utuh sampai verifikasi sukses).
   - Email → verifikasi via popup Google (mekanisme eksisting dipakai ulang), email terverifikasi → tersimpan.
3. **UID**: tombol "Salin" → ikon clipboard, ukuran = tombol edit.
4. **Jarak antar baris** diperbesar (CSS).
5. **Judul "Pengaturan"** diturunkan — beri ruang atas seperti laman Warungku.
6. **Toggle tema** dipindah ke top-bar, **di samping tombol Notifikasi (lonceng)**, gaya bulan/matahari sama dengan panel (item 2). Segmented control Gelap/Terang di konten dihapus. Toggle tampil di top-bar landing (berlaku global, termasuk Home/Warungku/Daftar).

## Item 5 — Laman Warungku

1. "+ Buat Warung" dan (eks-)tombol panel **ukuran sama**; karena "Buka Panel" dihapus (K3), kartu warung diklik = masuk panel (form POST `warungku.pilih`; warung non-aktif tak bisa diklik + tooltip alasan).
2. **Nama sendiri tidak lagi di daftar anggota dalam kartu** — cukup badge peran sendiri (Admin/Kasir/Gudang) di luar/bagian atas kartu, samping nama warung.

## Item 6 — Home dikosongkan (default K4)

`resources/views/landing/home.blade.php` → konten dikosongkan total (termasuk hero & container-nya); top-bar tetap. Beranda panel tidak disentuh.

## Item 7 — Menu "Dokumentasi" (default K5)

Menu "Dokumentasi" di top-bar landing, antara Warungku dan Akun → laman placeholder `/dokumentasi` (kontainer patokan + judul, isi kosong).

## Eksekusi (quickcode, 4 sesi coder)

Preflight: audit `git status --porcelain` (untracked `docs/diagram-*` milikmu — dibiarkan untracked, tidak masuk commit). **B0 = WIP commit** dulu.

| Sesi | Isi | File utama |
|---|---|---|
| S1 | Item 1 (alur daftar + daftar Google + laman lengkapi) | `pengguna/daftar.blade.php`, `PenggunaAuthController`, view lengkapi baru, `warungku.css`, rute |
| S2 | Item 3 (login terpadu, migrasi peran, Karyawan→Anggota) + item 5 | migrasi pivot, `WarungkuController`, `warungku/index.blade.php`, rute login lama, views karyawan |
| S3 | Item 2 (panel theme + sidebar) + item 6 + item 7 | `layouts/app.blade.php`, `layouts/landing.blade.php`, `landing/home.blade.php`, view dokumentasi, CSS |
| S4 | Item 4 (Pengaturan: verifikasi, edit, ikon, spasi) | `pengaturan.blade.php`, controller pengaturan, `warungku.css` |

Larangan coder (standar, diulang penuh tiap prompt): tanpa `php artisan test`/`make test`, tanpa `migrate`/`composer`/`docker`/`curl` ke app, tanpa mutasi git, tanpa `.env*`, tanpa menulis di luar repo. Migrasi DB **orchestrator** yang mengeksekusi (backup dump dev dulu, cek non-empty).

## Verifikasi

- Mekanis: tree bersih in-scope, `php -l` semua file berubah, diff dibaca orchestrator.
- **TEST VERDICT oleh orchestrator** (di luar default quickcode — direkomendasikan karena S1–S2 menyentuh auth; suite eksisting `PenggunaAuthTest`/`WarungAuthTest` ekspektasinya harus diselaraskan): `docker exec -e APP_ENV=testing -e DB_DATABASE=warungku_test -e CACHE_STORE=array warungku-dev-app php artisan test`.
- E2E browser dev :8010: daftar OTP → daftar Google → lengkapi data → pilih warung langsung masuk → panel per peran → Pengaturan edit telepon via OTP → tema toggle → Home kosong → Dokumentasi.
- Tanpa fix-round otomatis; hasil buruk dilaporkan apa adanya.
