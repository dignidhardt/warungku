# RENCANA — Chatbot Warungku: sumber tunggal combo 9Router Maine, arsip permanen, Riwayat Percakapan

Tanggal: 25 Des 2026 · Status: **SELESAI 25 Des 2026** — kode commit `903a1a4` + `2d20706` (CHANGELOG). Live Maine-S01 terpasang 25 Des 2026 (rsync 10 berkas + rebuild image + `migrate --force` + restart `warungku-live-app`). Bukti: `ChatbotTest` 24/24 lulus (suite 475 lulus, 1 gagal pra-ada `hero-landing`); 9Router .82 unit `9router-warungku-fwd.service` (:20130 WG-only) + key `warungku-chatbot` `access.restricted=1 allow=["warungku-chatbot"]`; probe key sama ke `orchestrator` ditolak; E2E live warung 2/pengguna 3 → jawaban "Jumlah transaksi hari ini adalah **1**." 6,18 dtk lewat combo `warungku-chatbot` (usageHistory apiKey `sk-165...390a`), 2 baris `chatbot_pesans` bertambah; uji sembunyi → count tetap 4, hidden 4, tampak 0.
Acuan: `docs/RENCANA-2026-12-15-CHATBOT-WARUNG.md` (fitur Chatbot sudah terpasang & live, tetapi `.env.live` belum diisi sehingga belum berfungsi).
Dokumen ini rencana; status akhir & bukti eksekusi ada di baris Status di atas.

---

## A. Keputusan pemilik (25 Des 2026 — mengikat)

| No | Keputusan | Nilai |
|----|-----------|-------|
| 1 | Sumber model | **Combo khusus** yang dibuat pemilik di 9Router Maine `<combo>` — satu-satunya id model yang boleh dikirim aplikasi |
| 2 | Kunci API | Key 9Router **khusus** yang dibatasi (`access.restricted=true`, `allow=[<combo>]`) — bukan key Default |
| 3 | Cakupan data | Semua data operasional warung aktif (whitelist 24 tabel yang sudah ada). `backup_arsips`, `backup_kodes`, `backup_google_drives`, `chatbot_pesans` tetap **ditolak** |
| 4 | Kapan data dibaca | **Hanya saat pengguna mengirim pesan** (POST kirim → loop tool). Buka panel / baca riwayat tidak menyentuh tabel data warung & tidak memanggil gateway |
| 5 | Letak & umur log | Tabel `chatbot_pesans` di MySQL live **Maine-S01**; **tanpa tenggat, tanpa pemangkasan**, baris tidak pernah di-DELETE oleh kode mana pun |
| 6 | Hapus riwayat | **Sembunyi dari tampilan** pengguna (kolom `disembunyikan_pada`); baris tetap di database |
| 7 | Konteks AI setelah hapus | **Mulai percakapan baru** — pesan tersembunyi tidak dikirim ke model |
| 8 | Riwayat Percakapan | **Halaman khusus `/chatbot/riwayat`**: daftar semua pesan terlihat urut waktu terbaru, 50/halaman, + tombol Hapus riwayat |

---

## B. Temuan audit (25 Des 2026, dicek langsung)

| ID | Temuan | Konsekuensi |
|----|--------|-------------|
| T1 | `chatbot_pesans` ada di DB live; 2 baris `user` (25 Des 05:44) | Kode Chatbot sudah live, tabel sudah termigrasi; tinggal konfigurasi & perubahan baru |
| T2 | `.env.live` (live `/srv/maine-s01/data1/warungku`) 0 variabel `CHATBOT_*` | Chatbot live belum bisa jalan: base default `127.0.0.1:20128` = dalam container sendiri |
| T3 | .82 hanya `127.0.0.1:20128` listen; tidak ada :20130; `/usr/bin/socat` ada; WG `10.77.77.1` reachable dari Maine-S01 | Perlu unit penerus WG-only (bukan buka 9Router) |
| T4 | 9Router Maine: 6 combo (orchestrator, planner, coder, reviewer, search, cron), 1 key "Default Key" `accessRestricted=0` | Belum ada combo & key khusus Chatbot. Fitur `accessRestricted/accessAllow` ("Allowed combos and models") ada di 9Router |
| T5 | `ChatbotController::hapus()` saat ini `delete()` permanen | Melanggar keputusan A.6 — harus diubah |
| T6 | `chatbot_pesans` punya 2 FK `cascadeOnDelete` (`chatbot_pesans_warung_id_foreign`, `chatbot_pesans_pengguna_id_foreign`) | Hapus warung/pengguna (SQL admin) akan ikut menghapus arsip — harus dilepas |
| T7 | JSON riwayat sudah ada (`chatbot.riwayat`) dipakai gelembung; belum ada halaman riwayat | Halaman baru + rute JSON dipindah agar tidak bentrok |
| T8 | Whitelist `ChatbotData` = 24 tabel operasional (termasuk `login_logs`) | Sesuai A.3, tidak perlu tabel baru; tanpa perubahan whitelist |
| T9 | `config/chatbot.php` default `'model' => env('CHATBOT_MODEL', 'orchestrator')` | Bila env lupa diisi, diam-diam memakai combo lain → default harus dihapus |
| T10 | `bootstrap/cache/config.php` tidak ada di live | Env dibaca langsung; cukup restart container app setelah `.env.live` diisi |
| T11 | `ChatbotData::jalankan()` hanya dipanggil dari `ChatbotService::kirim()`; index/riwayat hanya baca `chatbot_pesans` | Prinsip "data dibaca hanya saat pengguna memulai" sudah benar → dikunci dengan test |

---

## C. Perubahan di 9Router Maine (.82) — dikerjakan Tina, bukan Coder

1. **Combo (pemilik yang buat):** nama `<combo>` (usul `warungku-chatbot`), berisi model yang mendukung tool-calling. Sebelum dipakai, uji `POST /v1/chat/completions` + `tools` + `tool_choice:"auto"` → `choices[0].finish_reason == "tool_calls"`.
2. **API key khusus** `warungku-chatbot`: `POST /api/keys` (header `x-9r-cli-token`) atau Dashboard → API Keys, lalu `PUT /api/keys/<id>` body `{"access":{"restricted":true,"allow":["<combo>"]}}`. Key disimpan `0600` di .82 `/root/.9router/warungku-chatbot-key.txt`. **Key Default tidak diubah.**
3. **Unit systemd `9router-warungku-fwd.service`** di .82, `Restart=always`, enabled:
   `ExecStart=/usr/bin/socat TCP-LISTEN:20130,bind=10.77.77.1,reuseaddr,fork TCP:127.0.0.1:20128`
   Bind **hanya WG `10.77.77.1`** — bukan publik.
4. **Verifikasi dari Maine-S01:**
   - `curl http://10.77.77.1:20130/api/health` → `{"ok":true}`
   - `POST /v1/chat/completions` dengan key chatbot, `model=<combo>` → 200 + tool_calls
   - dengan key chatbot, `model=orchestrator` → **ditolak** (allow-list) → membuktikan kunci terbatas ke combo itu

---

## D. Perubahan Warungku (kode)

### D.1 Config — satu sumber model, tanpa fallback diam-diam
- `config/chatbot.php`: `'model' => env('CHATBOT_MODEL')` (**tanpa default**).
- `ChatbotService::panggilGateway()`: bila `config('chatbot.model')` kosong → lempar `ChatbotException` **sebelum** HTTP (pesan ramah: "Asisten AI belum siap dipakai."). Payload tetap hanya memakai `config('chatbot.model')`.

### D.2 Skema — migrasi baru `database/migrations/2026_12_25_000001_chatbot_pesans_arsip_dan_sembunyi.php`
- `chatbot_pesans` + kolom `disembunyikan_pada` timestamp **nullable** (sesudah `dibuat_pada`).
- Index `(warung_id, pengguna_id, disembunyikan_pada)` nama eksplisit pendek `chatbot_pesans_riwayat_idx`.
- Lepas FK: `dropForeign(['warung_id'])`, `dropForeign(['pengguna_id'])` — kolom & index tetap; `down()` mengembalikan keduanya + hapus kolom.
- **Aturan keras:** tidak ada `DELETE` ke `chatbot_pesans` di kode mana pun. Satu-satunya penulisan status = `UPDATE ... SET disembunyikan_pada = now() WHERE ... AND disembunyikan_pada IS NULL`.
- Model `ChatbotPesan`: `$fillable` + cast `disembunyikan_pada`; scope `tampak()` = `whereNull('disembunyikan_pada')`.

### D.3 Alur baca/tulis

| Aksi | Query / efek |
|------|--------------|
| `GET /chatbot`, `GET /chatbot/riwayat`, `GET /chatbot/riwayat/data` | Hanya `chatbot_pesans` untuk `warung_id`+`pengguna_id` login, `whereNull('disembunyikan_pada')`. **Tanpa** `ChatbotData`, tanpa HTTP gateway |
| `POST /chatbot/kirim` | Validasi → simpan `user` → riwayat 20 terakhir (`whereNull`) → loop tool (`ChatbotData` — satu-satunya pembacaan data warung) → simpan `assistant` |
| `DELETE /chatbot/hapus` | `UPDATE chatbot_pesans SET disembunyikan_pada=now() WHERE warung_id=? AND pengguna_id=? AND disembunyikan_pada IS NULL` — baris tetap ada |

### D.4 Rute (`routes/web.php`, grup `auth`, tanpa `IsAdmin`)

```
GET    /chatbot/riwayat       → riwayatHalaman  name chatbot.riwayat      (BARU: halaman)
GET    /chatbot/riwayat/data  → riwayatData     name chatbot.riwayat.data (JSON lama, dipindah)
GET    /chatbot               → index           name chatbot.index
POST   /chatbot/kirim         → kirim           name chatbot.kirim  (throttle:20,1)
DELETE /chatbot/hapus         → hapus           name chatbot.hapus
```

### D.5 `ChatbotController`
- `riwayatData()` (eks `riwayat`): sama seperti sekarang + `whereNull('disembunyikan_pada')`.
- `riwayatHalaman()` (baru): `view('chatbot.riwayat')`, `paginate(50)` urut `dibuat_pada desc, id desc`, `withQueryString()`; `currentWarung()` null → redirect `warungku.index` + flash error (pola `index()`).
- `hapus()`: soft-hide (D.3), respons JSON & redirect tetap.
- `kirim()` (JSON): query "dua pesan terakhir" + `whereNull`.
- `riwayatPesans()`: + `whereNull('disembunyikan_pada')`.

### D.6 Tampilan
- **Baru** `resources/views/chatbot/riwayat.blade.php`: judul "Riwayat Percakapan"; keterangan "Arsip percakapan tersimpan permanen. Hapus riwayat hanya menyembunyikan dari tampilan Anda."; daftar gelembung (peran kiri/kanan, isi `pre-wrap`, waktu `d-m-Y H:i`); pagination `$pesans->links()`; tombol **Hapus riwayat** (`DELETE chatbot.hapus`, konfirmasi JS) bila ada pesan; tautan "Kembali ke Chatbot" → `chatbot.index`.
- `partials/chatbot-gelembung.blade.php`: `data-riwayat` → `route('chatbot.riwayat.data')`; tautan "Riwayat" di kepala panel → `chatbot.riwayat`; label tombol "Hapus riwayat", teks konfirmasi "Hapus riwayat dari tampilan? Arsip percakapan tetap tersimpan di server."
- `chatbot/index.blade.php`: tautan "Riwayat Percakapan"; label & konfirmasi sama.
- CSS memakai kelas yang sudah ada; tanpa nama host/kunci API.

### D.7 Data tools & env contoh
- `ChatbotData.php`: **tidak diubah** (whitelist 24 tabel = semua data operasional; `backup_*` & `chatbot_pesans` tetap ditolak).
- `.env.docker.example` & `.env.live.example`: komentar di blok `CHATBOT_*` — `CHATBOT_MODEL` = nama combo khusus (wajib); `CHATBOT_API_KEY` = key yang dibatasi ke combo itu.

---

## E. Uji (`tests/Feature/ChatbotTest.php` — sesuaikan + tambah)

| Kasus | Kunci assertion |
|-------|-----------------|
| Sesuaikan `test_hapus…` | Setelah DELETE: **jumlah baris DB tidak berubah**, `disembunyikan_pada` terisi, riwayat JSON kosong, milik pengguna/warung lain tak tersentuh |
| Hapus lalu kirim lagi | Payload gateway **tidak memuat** isi pesan tersembunyi; baris lama tetap di DB |
| Halaman riwayat | `GET /chatbot/riwayat` 200, memuat pesan terlihat, tidak memuat yang tersembunyi, tombol Hapus ada; 51+ baris → halaman 2 berisi lebih lama |
| Data tidak dibaca saat buka | `DB::listen` saat `GET /chatbot`, `/chatbot/riwayat`, `/chatbot/riwayat/data`: tabel tersentuh hanya `chatbot_pesans`; `Http::assertNothingSent()` |
| Model kosong | `config(['chatbot.model' => ''])` → kirim → pesan ramah, **0** request HTTP |
| Sumber satu | Payload request `model` == nilai config persis |
| Skema | `Schema::getForeignKeys('chatbot_pesans')` kosong (tanpa FK ke warungs/penggunas) |
| Lama | 17 test lulus tetap lulus; rujukan nama rute JSON ikut disesuaikan |

Baseline 17 test → target 17 lulus + ≥6 baru.

---

## F. Berkas

**Baru:** migrasi `2026_12_25_000001_…`, `resources/views/chatbot/riwayat.blade.php`.
**Diubah:** `config/chatbot.php`, `app/Models/ChatbotPesan.php`, `app/Services/ChatbotService.php`, `app/Http/Controllers/ChatbotController.php`, `routes/web.php`, `resources/views/partials/chatbot-gelembung.blade.php`, `resources/views/chatbot/index.blade.php`, `tests/Feature/ChatbotTest.php`, `.env.docker.example`, `.env.live.example`, `CHANGELOG.md`.
**Di luar repo (.82):** combo (pemilik), API key terbatas, unit `9router-warungku-fwd.service`.

---

## G. Urutan eksekusi & gerbang

1. Persetujuan pemilik atas rencana ini.
2. Pemilik buat combo `<combo>` di 9Router Maine dan tetapkan namanya.
3. Tina: API key terbatas + unit socat :20130 + verifikasi C.4.
4. **Backup:** `mysqldump` DB live `warungku` (sebelum migrasi), salin `.env.live` → `.env.live.bak-20261225`, catat git baseline.
5. Delegasi Coder (quickcode-pipeline) untuk D → Tina jalankan gerbang: migrasi DB uji, `ChatbotTest` + suite terkait, `view:cache` lalu `view:clear`, `route:list | grep chatbot`, grep 0 nama host/kunci di view+controller.
6. Commit hanya berkas D.
7. Deploy live: rsync **tanpa `--delete`** → Maine-S01; isi `.env.live`: `CHATBOT_BASE_URL=http://10.77.77.1:20130/v1`, `CHATBOT_API_KEY=<key chatbot>`, `CHATBOT_MODEL=<combo>`; `docker exec warungku-live-app php artisan migrate --force`; restart `warungku-live-app`.
8. Verifikasi live (bagian H). Setelah lulus: entri `CHANGELOG.md`, arsip rencana ke `docs/_plan-archive/` (status SELESAI + commit).

---

## H. Verifikasi pasca-deploy (live)

- **9Router:** dari Maine-S01 key chatbot + `<combo>` → 200 tool_calls; key chatbot + `orchestrator` → ditolak; `/api/health` :20130 ok.
- **DB live:** kolom `disembunyikan_pada` ada; 0 FK di `chatbot_pesans`; index `chatbot_pesans_riwayat_idx` ada.
- **UI:** login peran (admin/kasir/gudang) → buka warung → gelembung → tanya "berapa penjualan hari ini?" → jawaban masuk ±2 dtk.
- **Riwayat:** `/chatbot/riwayat` menampilkan pesan; Hapus riwayat → tampilan kosong; `SELECT COUNT(*), SUM(disembunyikan_pada IS NOT NULL) FROM chatbot_pesans` → COUNT tetap, SUM bertambah.
- **Sumber satu:** riwayat permintaan 9Router (`requestDetails`/`usageHistory`) untuk key chatbot hanya model `<combo>`.
- **Tanpa pemangkas:** grep repo `chatbot_pesans` tidak ada `delete`; tidak ada job cron baru.

---

## I. Risiko & catatan

| Risiko | Mitigasi |
|--------|----------|
| Combo belum ada / env salah | Model kosong ditolak sebelum HTTP dengan pesan ramah — tidak ada fallback diam-diam ke combo lain |
| Combo berisi >1 model | Fallback internal di dalam chain combo tetap berlaku (definisi milik pemilik); batas kita = hanya id combo itu yang boleh dipanggil |
| 9Router Maine belum menegakkan `accessAllow` | Diuji di C.4; bila tidak ditegakkan, key khusus + model dari config tetap berlaku, dan pelanggaran dilaporkan sebelum lanjut |
| Tabel tumbuh tanpa batas | Keputusan pemilik (tanpa tenggat); isi dibatasi 2000 char/pesan; ikut tersalin di backup DB mandiri |
| Warung/pengguna dihapus | FK dilepas → arsip yatim tetap ada; riwayat tetap terikat pasangan `warung_id`+`pengguna_id` |
| Perubahan berkas bersama | Commit hanya berkas D; cek ulang `git diff` sebelum commit (repo dipakai paralel) |

---

## J. Konfirmasi terbuka

| Item | Status |
|------|--------|
| Nama combo `<combo>` di 9Router Maine | Menunggu pemilik membuat combo |
| Bentuk Riwayat Percakapan (halaman khusus), AI lupa setelah hapus, `backup_arsips` tetap ditolak | **Dikunci 25 Des 2026** dari jawaban pemilik |
