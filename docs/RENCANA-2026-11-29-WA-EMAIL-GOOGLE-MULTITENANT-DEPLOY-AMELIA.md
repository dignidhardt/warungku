# RENCANA 2026-11-29 — WA/Email Pemasok, Google SSO, Multi-tenant, Deploy Amelia (Warungku)

Keputusan pemilik: iPaymu **produksi** (`my.ipaymu.com`) · whitelist IP rumah ikut ditambah · domain callback **warungku.dignidhardt-node.com** · data **dev dipindah** ke Amelia · identitas warung = **nama unik + telepon**.

## P0 — Prasyarat (aksi pemilik, sebelum/di tengah pipeline)
1. Isi `IPAYMU_VA` + `IPAYMU_API_KEY` di `.env.docker` baris 58–59 (via nano — masih kosong, terverifikasi).
2. Tambahkan IP publik rumah saat ini ke whitelist iPaymu panel (untuk uji dev laptop).
3. Buat OAuth Client Google (type Web): Authorized redirect `http://127.0.0.1:8010/auth/google/callback` (+ nanti `https://warungku.dignidhardt-node.com/auth/google/callback`); kirim Client ID+Secret via nano ke `.env.docker` slot `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET`.

## S1 — Tombol WhatsApp & Email di laman Pemasok (sesi kecil)
- Kolom aksi baris pemasok: tombol **WhatsApp** → `https://wa.me/<E164>?text=<template>`; tombol **Email** → popup `window.open` Gmail compose (`mail.google.com/mail/?view=cm&to=..&su=..&body=..`) + fallback `mailto:` bila tidak mau popup.
- Template WA minta stok: sapaan + daftar produk milik pemasok itu yang stok ≤ ambang AMAN, dengan nama+qty butuh (diambil server-side, dikirim sebagai data tombol).
- Normalisasi nomor: reuse `formatTelepon()`; bila pola tidak dikenal → tombol WA disembunyikan.
- Test: render tombol, E.164 benar, template berisi produk benar.

## S2 — "Login dengan Google" (Socialite)
- Dep: `laravel/socialite`. Kolom `users.google_id` (nullable, unique) + `warungs.google_id` & `warungs.email_terverifikasi` (bool).
- Dua pemakaian: (a) **Verifikasi email saat daftar warung** — tombol "Verifikasi" di samping kolom Email membuka **popup OAuth** (window.open + postMessage): pengguna memilih akun Google → email terisi & ditandai terverifikasi; (b) **Login dengan Google** di laman warung → OAuth → cocokkan google_id/email warung → langsung ke laman Login User Warung.
- Aturan: satu akun Google = satu warung; kredensial OAuth di `.env.docker` (`GOOGLE_CLIENT_ID/SECRET`, diisi pemilik).
- Test: mock Socialite (unit); callback gagal → pesan rapi.

## S2.5 — OTP WhatsApp via Fonnte (registrasi warung)
- Dep: HTTP client (Laravel Http). Slot `.env.docker`: `FONNTE_TOKEN`. Syarat pemilik: akun fonnte.com + device ter-scan (QR di dashboard) — nomor pengirim WA untuk OTP.
- Flow: tombol "Verifikasi" di samping kolom Telepon → server generate OTP 6 digit (hash + expiry 5 menit di tabel `otp_verifikasis`) → kirim via `POST https://api.fonnte.com/send` (Authorization: token) → input OTP di form → verifikasi → telepon ditandai terverifikasi. Cooldown kirim ulang 60 dtk, maks 3/jam per nomor.
- Nomor tujuan harus E.164 (normalisasi `formatTelepon` dulu).
- Test: unit service OTP (mock Http); verifikasi benar/salah/expired; rate limit.
- Risiko (diterima pemilik): Fonnte = gateway tidak resmi — nomor pengirim berpotensi dibatasi WhatsApp; untuk tugas kampus ok.

## S3 — Multi-tenant (sesi besar; S3a lalu S3b berurutan)
### S3a — Skema & alur login/daftar
- Tabel `warungs`: id, nama (unique), telepon (ternormalisasi, unique), telepon_terverifikasi, email, email_terverifikasi, google_id, password (akun warung), aktif, timestamps. Tabel `login_logs`: warung_id, user_id, role, ip, user_agent, logged_in_at. Tabel `otp_verifikasis`.
- `users.warung_id` (FK, nullOnDelete) — backfill semua user existing ke warung "Warung Dev" (dibuat seeder/migrasi).
- **Laman 1 — Daftar/Login Warung**: form daftar PERSIS = Nama Warung, Nomor Telepon (+Verifikasi OTP Fonnte), Email Warung (+Verifikasi OAuth Google), Password, Confirm Password. Daftar → buat warung + akun admin pertama (email+password yang sama). Login warung = **Nama Warung + Password**, atau tombol "Login dengan Google" → OAuth → langsung ke Laman 2.
- **Laman 2 — Login User Warung**: container login user (admin/kasir/gudang) + **panel log login di kanan**: user, role, jam, tanggal, IP — 10 terbaru dari `login_logs`.
- Log dicatat pada setiap login sukses (password + Google callback).
### S3b — Scoping aplikasi
- Middleware tenant: setelah login, SEMUA query data (produk, transaksi, pemasok, metode bayar, keuangan, tutup buku) otomatis ter-scope `warung_id` dari session — dua warung tidak bisa melihat data satu sama lain walau mencoba URL langsung.
- Sidebar menampilkan nama warung; role admin/kasir/gudang berlaku PER warung.
- Dipisah dari S3a karena menyentuh hampir semua controller — butuh review sendiri.
- Test: dua warung tidak saling melihat data (termasuk akses URL langsung); log login tercatat; daftar warung baru → admin pertama jalan.

## P4 — Deploy Amelia + WG + callback (OPS — orchestrator langsung, bukan coder)
1. Dump data dev (guard `MYSQL_ROOT_PASSWORD`, verifikasi >0 byte) → restore ke stack baru di Amelia (docker compose, port 8010 internal).
2. Routing keluar: policy routing di Amelia — traffic ke `my.ipaymu.com` (dan `api.ipaymu.com` bila ada) diarahkan via WG tunnel ke Server-0; Server-0 MASQUERADE subnet WG → egress = 202.10.34.231 (sudah di-whitelist).
3. Callback masuk: nginx di Server-0 → `warungku.dignidhardt-node.com` (DNS A + Let's Encrypt) → reverse proxy ke IP WG Amelia :8010. `APP_URL` = domain tsb; `notifyUrl` iPaymu = `https://warungku.dignidhardt-node.com/transaksi/qris/notify`.
4. `.env` produksi di Amelia (kredensial diisi pemilik via nano di NAS). Slot GOOGLE callback produksi ditambah di Google Console.
5. E2E: login → transaksi QRIS kecil → scanning → status paid → callback masuk → record tercatat.

## Urutan & gerbang
S1 → S2 → S3a → S3b (satu tree, sesi berurutan, reviewer per sesi) → QA penuh B0→I1 → P4 deploy ops → E2E live QRIS. Test dijalankan orchestrator di tiap checkpoint; baseline 214/1077.

## Risiko
- Whitelist IP rumah dinamis → setelah ganti IP modem, uji dev QRIS berhenti sampai re-whitelist (migrasi ke Amelia menyelesaikannya permanen).
- Gmail compose popup butuh sesi Gmail login di browser; kalau tidak ada, fallback mailto.
- Socialite butuh kredensial OAuth — sesi S2 hanya bisa E2E setelah pemilik mengisi slot.
- Migrasi data dev → Amelia: dump & restore MariaDB 8.4; versi container disamakan.
