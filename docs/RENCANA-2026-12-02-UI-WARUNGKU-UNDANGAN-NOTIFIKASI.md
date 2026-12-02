# RENCANA 2026-12-02 — UI Warungku: Undangan Tertunda, Notifikasi, Konfigurasi Warung

Pipeline: **quickcode-pipeline**. Tree baseline: **B0** = commit terpisah atas
kerja patch 1 Des (login terpadu, disetujui user), lalu kerja baru di atasnya.

## Keputusan terkunci (clarify 2 Des)
1. Baseline: patch 1 Des di-commit dulu sebagai commit sendiri; B0 = HEAD baru.
2. Undangan tertunda disimpan sebagai kolom `status` di pivot `anggota_warung`:
   PENDING saat diundang → AKTIF saat diterima; baris dihapus saat ditolak.
3. Tombol Surat = dropdown panel topbar (pola lonceng) + badge jumlah undangan.
4. Lonceng fungsional: tabel `notifikasis` + badge belum dibaca + tandai dibaca.
5. Laman "Anggota" panel dibiarkan hidup; Konfigurasi Warung = jalur baru.

## S1 — Migrasi + model
- Migrasi A: tambah kolom `status` (string 12, default `AKTIF`) +
  index `(warung_id, status)` di `anggota_warung`; backfill = tidak perlu
  (default menutup baris lama).
- Migrasi B: tabel `notifikasis` — `pengguna_id` FK nullOnDelete, `tipe`
  (string 24), `judul` (100), `isi` (nullable), `dibaca_at` (nullable
  timestamp), timestamps; index `(pengguna_id, dibaca_at)`.
- `AnggotaWarung`: konstanta `STATUS_PENDING`/`STATUS_AKTIF`, `status`
  masuk fillable, helper `label()/lencana()` untuk status.
- Model `Notifikasi` (+ scope `belumDibaca()`).

## S2 — Undangan tertunda + tombol Surat
- `WarungkuController::undang`: buat pivot `status=PENDING` (idempoten —
  baris PENDING/AKTIF yang ada → pesan "sudah anggota"/"undangan masih
  menunggu") + notifikasi `UNDANGAN` ke pengguna yang diundang.
- Rute + aksi `terima` (PENDING→AKTIF) & `tolak` (hapus baris) — hanya
  pemilik baris undangan; keduanya menotifikasi admin pengundang
  (`UNDANGAN_DITERIMA` / `UNDANGAN_DITOLAK`).
- `pilih()`: hanya baris `AKTIF` boleh masuk panel (PENDING → pesan error).
- Layout landing: tombol Surat (ikon amplop SVG) di antara lonceng dan
  toggle tema; dropdown = daftar undangan PENDING milik pengguna dengan
  tombol Terima/Tolak (POST per undangan); badge jumlah PENDING; klik luar
  menutup (pola JS dropdown lonceng). Tamu/tanpa undangan → panel kosong.
- Data panel disuntik via view composer (guard `pengguna`), bukan query di
  Blade.

## S3 — Laman Warungku
- Container **Warungku** = warung peran admin; container baru **Warung
  Rekan** = peran kasir/gudang. Keduanya bernomor 1..n.
- Kartu warung = sub-container; memencet sub-container keseluruhan = masuk
  panel warung itu (form `warungku.pilih` eksisting dipertahankan).
  - Warungku: tombol roda gerigi (ikon SVG) right-aligned → Konfigurasi
    Warung; klik gerigi TIDAK ikut masuk panel (button type di luar area
    submit / stopPropagation).
  - Warung Rekan: tombol **Keluar** (ikon pintu terbuka, merah) → popup
    konfirmasi (data-konfirmasi, BUKAN interpolasi inline-JS) → POST hapus
    baris pivot + notifikasi `ANGGOTA_KELUAR` ke admin warung.
- Daftar nama peserta + form "Undang Anggota" DIHAPUS dari laman ini
  (pindah ke Konfigurasi Warung).
- Garis memanjang (border-bottom) di bawah judul tiap panel/laman:
  Warungku, Warung Rekan, Pengaturan, dan Konfigurasi Warung.

## S4 — Laman Konfigurasi Warung
- Rute GET `/warungku/{warung}/konfigurasi` — hanya admin warung itu
  (403 selain itu), guard `pengguna`.
- Container **Anggota**: nama + lencana peran; di kanan nama → tombol
  **Ganti Peran** (dropdown Kasir/Gudang, POST saat berubah) + tombol
  **Hapus** (ikon tempat sampah, merah) → popup konfirmasi → hapus baris
  pivot + notifikasi `AKSES_DIHAPUS` ke pengguna terkait.
  - Baris admin sendiri: tanpa Ganti Peran/Hapus (peran Admin tetap).
  - Admin tak boleh menghapus dirinya sendiri.
- Tombol **+** di paling bawah list → popup undang UID (form UID eksisting
  dipindah ke sini, kini membuat undangan PENDING).
- Container **Log Akses Warung**: `login_logs` warung tsb, terbaru dulu,
  format `Senin, 02/12/2026 14:05:09` — menangkap semua masuk ke warung
  (termasuk admin; sumbernya listener `CatatLogin` yang sudah ada).

## S5 — Laman Akun (topbar + panel)
- Dropdown Akun: hapus `akun-nama` (tombol cukup "Akun") dan baris UID di
  kepala dropdown (UID tetap tampil di Pengaturan).
- CSS: samakan alignment Pengaturan & Keluar di dalam akun-menu.
- Menu topbar: tautan **Download** (placeholder `href="#"`) di antara
  Dokumentasi dan tombol Akun.

## S6 — Test & verifikasi
- Coder wajib menyelaraskan test lama yang terkunci perilaku (grep
  `PENDING|anggota|undang|pilih|lonceng` di tests/Feature/):
  `UndanganWarungTest`, `WarungkuTest`, `TenantScopingTest`, dst.
- PLAN ini eksplisit menyuruh **Orchestrator menjalankan suite test**
  (pengecualian keputusan no-test quickcode): docker exec guarded,
  migrate test DB dulu bila ada migrasi baru.
- Verifikasi mekanis: `php -l` semua file PHP berubah; git diff dibaca
  sendiri; E2E browser dev :8010 — daftar OTP/login → terima undangan →
  masuk warung → Konfigurasi → hapus anggota → cek lonceng kedua pihak.

## Urutan dispatch (2 sesi coder berurutan, tanpa commit antar sesi kecuali B0)
1. **C1 (S1+S2)** — migrasi, model, undangan tertunda, tombol Surat,
   lonceng fungsional, `pilih()` guard.
2. **C2 (S3+S4+S5)** — restructure laman Warungku, Konfigurasi Warung,
   polish Akun/Download/garis judul.
- Verifikasi mekanis + suite test + E2E oleh Orchestrator setelah C2.

## Di luar scope
- Menu "Anggota" panel tidak diubah.
- Notif peran diganti (tidak diminta); event notifikasi hanya yang terdaftar di atas.
- Tombol Download tetap kosong (tanpa backend).
