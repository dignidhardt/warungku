# Rencana — Ringkasan: kartu metrik ala gambar bersih, grafik mengikuti rentang, perbandingan periode sebelumnya

Tanggal: 28 Desember 2026 · Status: **SELESAI DIEKSEKUSI** — disetujui pemilik 1 Jan 2027, di-commit `6d95d58` dan di-deploy ke Live 1 Jan 2027 · Eksekusi: langsung oleh Tina (tanpa Coder).
Satu tambahan di luar rencana saat verifikasi browser: atribut `data-y` pada kisi/label sumbu Y di `partials/grafik-metrik.blade.php` diubah dari persen (0/50/100) menjadi fraksi (0/0.5/1) supaya cocok dengan JS `gambarUlang` — sebelumnya garis kisi dan label Y tergambar di luar viewBox (y=4210/8410) setelah redraw.

Laman: **Ringkasan** = `KeuanganController@index` (route `keuangan.index`, `/keuangan`), kartu di `resources/views/keuangan/_metrik.blade.php` (dipakai `_ringkasan.blade.php:1`). Empat kartu: Omzet, Omzet Bersih, Laba Kotor, Laba Bersih.

Referensi gambar pemilik: sketsa kasar (`egg-ocean-bell.png` — hijau kecil kiri, oren besar kanan, tab biru kanan atas) dan gambar bersih Gemini (`square-old-jump.webp` — tab judul biru kanan atas, nominal hijau kiri, grafik kanan, garis perbandingan di bawah nominal).

---

## 1. Keputusan pemilik (terkunci 28 Des 2026)

| # | Keputusan |
|---|---|
| Q1 | **Ikuti gambar bersih/sketsa:** nominal kiri, grafik kanan, tab judul kanan atas. Tidak ada tukar posisi dari kode sekarang (nominal memang sudah kiri) — yang berubah bentuk container. |
| Q2 | **Grafik harian mengikuti rentang terpilih sepenuhnya** — preset maupun isian manual Dari/Sampai. |
| Q3 | **Pertahankan garis harian** (data nyata), gaya bersih seperti referensi: grid horizontal tipis, tanpa label sumbu yang ramai. Bukan candlestick, bukan batang. |
| Q4 | Perbandingan tampil **keduanya**: `▲ +7,4% (Rp12.500)` vs periode sebelumnya; bila pembanding Rp0 → hanya selisih rupiah. |
| Q5 | Nominal: **font tetap 20px, satu baris**, panel nominal dikunci ±22% seperti gambar bersih. |

### Default Tina (bisa dibatalkan per nomor saat menyetujui)

- **D1 — Tinggi kartu:** mengikuti gambar bersih secara proporsional, artinya kartu dibuat lebih landai dari sekarang (sekarang 169px untuk Beranda lama; di Ringkasan kartu-kartu terbuka penuh). Usulan: desktop tinggi tetap **132px** per kartu (tab menonjol ke atas, tidak makan ruang kartu), mobile menumpuk. Bisa diubah nomornya.
- **D2 — Warna tab judul:** biru referensi `#2F5BFF`; nominal hijau memakai `--hijau` toska-gelap yang sudah ada (`#0B7E72`), negatif tetap `--merah-teks`. Tab warna biru baru hanya untuk tab judul.
- **D3 — Isi tab:** hanya teks judul metrik (Omzet dst.) + ikon panah kecil; tanpa ikon tren naik palsu — panah di tab mengikuti arah perbandingan bila ada (▲/▼), selain itu tanpa panah.
- **D4 — Perbandingan hanya dari preset:** perbandingan tampil **hanya bila request membawa `rentang`** (tombol preset 31 Hari/Bulan ini/Hari ini/Minggu ini/7 Hari), persis permintaan pemilik. Buka halaman tanpa preset (default bulan berjalan) dan isian manual Dari/Sampai → **tanpa baris perbandingan**. Bila pemilik mau manual juga dibandingkan, sebutkan saat menyetujui.
- **D5 — Rumus pembanding:** periode sama panjang tepat sebelum periode terpilih. Panjang dihitung dalam **hari kalender termasuk kedua ujung**: `panjang = (sampai − dari) + 1 hari`; pembanding = `[dari − panjang hari, dari − 1 hari]`. Contoh preset 7-hari sekarang: `RentangTanggal:42` = H−7 s.d. H (8 hari), jadi pembandingnya H−15 s.d. H−8. (Pemilik menyebut H+8 s.d. H+14 dengan H = hari ini dari sisi lain; hitungan inklusif di atas yang dipakai agar tidak ada hari terlewat/terhitung dobel — sebutkan bila maksudnya 7 hari penuh H−6 s.d. H.)
- **D6 — Arah & nol:** persen = `(nilai − pembanding) / |pembanding| × 100`, satu desimal koma Indonesia (`+7,4%`), ▲ hijau bila ≥0, ▼ merah bila <0; selisih rupiah selalu ikut dalam kurung, tanda mengikuti arah. Pembanding 0 → tanpa persen, tanpa panah, hanya selisih (`Rp12.500 vs periode sebelumnya`). Nilai dan pembanding sama-sama 0 → baris tetap tampil `Rp0 vs periode sebelumnya` (bukan disembunyikan), supaya perilaku mudah ditebak.
- **D7 — Label periode pembanding:** teks kecil abu di baris yang sama: `vs 7 hari sebelumnya` / `vs kemarin` (Hari ini) / `vs bulan lalu` (Bulan ini) / `vs minggu lalu` (Minggu ini) / `vs 31 hari sebelumnya` (31-hari); preset manual tidak tampil (D4).
- **D8 — Grafik tanpa data:** bila semua nilai harian Rp0, garis tetap digambar di garis dasar (bukan area kosong tanpa apa pun) dengan label Y `Rp0` — perilaku `GrafikMetrik:54-59` sekarang dipertahankan. Yang membuatnya "langsung tampil" adalah grafik kini memakai rentang yang sama dengan nominal (Q2), bukan bulan tetap.
- **D9 — Info `!` lama:** tooltip info per kartu (`!` — jumlah nota/HPP/setelah biaya) dipertahankan di panel nominal, tidak dihapus.
- **D10 — Mobile ≤720px:** tab judul tetap di kanan atas kartu; panel nominal melebar 100% di atas grafik (pola `isi-dashboard` mobile sekarang di `warungku.css:4886-4899`), nominal tetap 20px satu baris dengan `white-space: nowrap` dan panel `min-width: 0` + overflow terlihat diatur di CSS agar tidak mendorong halaman.

---

## 2. Akar masalah grafik kosong (terbukti, bukan dugaan)

Diukur 28 Des 2026 lewat tinker container terhadap DB dev:

- `metrikDashboard(2026-12-01, 2026-12-31)` → keempat metrik: `nilai=0, segmen=27, titik=28, min=0, max=1 (skala internal), label=[Rp0,Rp0,Rp0]`.
- Seri harian Desember: hari 1–28 = 0, 29–31 = null.
- DB dev: transaksi warung 1 hanya `2026-11-05 Rp12.000` dan `2026-11-28 Rp144.000` (id 3–4); Desember kosong. Transaksi id 5–6 `warung_id NULL` (sisa uji).

Jadi: (a) Desember memang belum ada penjualan; (b) grafik digambar datar menempel sumbu bawah sehingga terlihat kosong; (c) lebih penting, **grafik selalu mengambil sebulan kalender dari awal bulan `dari`** (`LaporanService:265-266` → `seriHarianBulan($awalBulan)`), tidak mengikuti `sampai`/preset. Contoh nyata: buka Ringkasan dengan Dari/Sampai November → nominal November terisi, grafiknya tetap Desember (kosong). Inilah yang diperbaiki Q2.

---

## 3. Yang berubah

### 3.1 Backend — `app/Services/LaporanService.php`

1. **Seri harian mengikuti rentang baru.** Tambah metode `seriHarianRentang(Carbon $dari, Carbon $sampai)`: titik harian untuk **setiap tanggal dalam rentang inklusif**, memakai sumber yang sama persis dengan `seriHarianBulan` (`transaksiRentang` untuk penjualan/retur/HPP/jumlah transaksi per `created_at->day` → diganti tanggal penuh; `pengeluaran` per `tanggal` untuk biaya operasional/prive; turunan omzet_bersih/laba_kotor/laba_bersih per hari sama). Kunci seri = string tanggal `Y-m-d`, bukan nomor hari 1–31.
   - `metrikDashboard($dari, $sampai)` memakai seri ini untuk rentang terpilih (Q2); `bulanGrafik` diganti label rentang (mis. `22–28 Des 2026` / satu tanggal) untuk judul aksesibilitas grafik.
   - `seriHarianBulan()` **tidak diubah** (masih dipakai Beranda lama lewat `GrafikMetrik::susun` bila ada pemanggil lain — cek grep saat eksekusi; saat ini satu-satunya pemanggil adalah `metrikDashboard`, jadi setelah Q2 boleh dinilai ulang, tapi jangan hapus tanpa grep pemanggil).
2. **Perbandingan periode sebelumnya (Q4, D4–D7).** Di `KeuanganController::halaman()` cabang ringkasan (`KeuanganController:106-110`): bila request membawa `rentang` yang valid (daftar preset `RentangTanggal:37-43`), hitung rentang pembanding (D5) lalu `labaRugiRentang(pembandingDari, pembandingSampai)` — **metode yang sama** yang sudah dipakai nominal (`LaporanService:110`, `metrikDashboard:263`), jadi definisi Omzet/Omzet Bersih/Laba Kotor/Laba Bersih identik, tidak ada rumus baru.
   - Tiap baris metrik ditambah kunci `banding` (null bila tanpa preset):
     ```php
     ['persen' => float|null, 'selisih' => int, 'label' => string] // label: '7 hari sebelumnya' dst.
     ```
     `persen` null bila pembanding 0 (D6). `selisih = nilai − pembanding`.
   - Tanpa preset (default/manual/`rentang` tidak dikenal): `banding = null` → view tidak me-render baris perbandingan (D4).
3. **`metrikDashboard` tetap dipakai Beranda?** — verifikasi saat eksekusi: grep pemanggil `metrikDashboard` (saat ini hanya `KeuanganController:107`). Kunci `seri` pada tiap baris metrik diganti dari peta nomor hari menjadi peta `Y-m-d`; test `DashboardTest:104-115` meng-assert `count(seri) === 31` pada default bulan berjalan akan di-relock ke jumlah hari dalam rentang (D9/test §5).

### 3.2 Grafik — `app/Support/GrafikMetrik.php` + `resources/views/partials/grafik-metrik.blade.php`

1. `GrafikMetrik::susun()` saat ini terikat bulan kalender (31 titik tetap, X = nomor hari). Tambah jalur rentang: metode baru `susunRentang(array $seriTanggal, Carbon $dari, Carbon $sampai)` dengan kontrak sama (`label_y`, `segmen`, `titik` fraksi 0–1) tetapi:
   - satu titik per tanggal dalam rentang; X tersebar merata dari tanggal pertama s.d. terakhir (rentang 1 hari → satu titik di tengah, segmen tidak ada — grafik tetap punya titik data, bukan kosong);
   - `min = min(0, ...nilai)`, `max = max(0, ...nilai)`; semua nol → skala internal +1 seperti sekarang (`GrafikMetrik:54-59`), label tetap `Rp0` (D8);
   - warna segmen/titik: pertahankan kelas existing (`segmen-lama/-lewat/-hari-ini`) semurah mungkin: titik pada tanggal hari ini = `hari-ini`, tanggal sebelum hari ini dalam rentang = `lewat`/`lama` mengikuti aturan `kelasTanggal` sekarang (`GrafikMetrik:72-82`) digeneralisasi ke rentang.
   - `susun()` lama **tidak diubah** (kontrak `GrafikMetrikTest` tetap hijau); `metrikDashboard` beralih ke `susunRentang`.
2. Partial `grafik-metrik.blade.php`: sumbu X sekarang menggambar 31 label hari (`:30-35`) — pada jalur rentang label X diganti **tanggal ganjil terpilih saja** (mis. maks 5 label: pertama, tengah-tengah seimbang, terakhir) atau tanpa label X sama sekali sesuai Q3 "tanpa label ramai"; label Y pertahankan 3 baris (`Rp…`). JS `gambarUlang` di `_metrik.blade.php:33-95` membaca `data-x/data-y` fraksi — kontrak fraksi tidak berubah, jadi JS tidak perlu diubah selain margin kiri bila label Y hilang (pertahankan margin agar geometri stabil).
3. Gaya bersih referensi di area oren: grid horizontal tipis saja (sudah ada `.kisi-garis`), tanpa garis sumbu menonjol, garis utama memakai warna toska (`--toska`) agar menyatu dengan tema; warna lama per umur tanggal (biru/ungu/hitam) dipertahankan hanya bila tidak bertabrakan dengan keterbacaan garis rentang pendek — keputusan akhir saat implementasi via screenshot (langkah verifikasi §6).

### 3.3 Tampilan kartu — `resources/views/keuangan/_metrik.blade.php` + `public/css/warungku.css`

Struktur baru per kartu (mengikuti gambar bersih + sketsa):

```
<article class="kartu-metrik" data-metrik="omzet">
  <span class="tab-metrik">Omzet ▲</span>                 {{-- biru, kanan atas, menonjol --}}
  <div class="panel-nilai">                               {{-- kiri ±22%, pembatas vertikal --}}
      <div class="nominal">Rp148.250.000</div>            {{-- hijau, 20px tetap (Q5) --}}
      <div class="banding naik">▲ +7,4% (Rp12.500) <span>vs 7 hari sebelumnya</span></div>
      <span class="tanda-info">!</span>                   {{-- D9, dipertahankan --}}
  </div>
  <div class="panel-grafik"> @include('partials.grafik-metrik', …) </div>  {{-- area oren, ±78% --}}
</article>
```

CSS baru ber-scope (kelas lama `.baris-dashboard`/`.isi-dashboard` di `warungku.css:4380-4484` dan blok tumpukan `4735-4904` **tidak dihapus** — masih dipakai Beranda lama; aturan baru memakai kelas `.kartu-metrik` dst. di blok baru di akhir file, menimpa hanya untuk Ringkasan):

- `.kartu-metrik`: `position: relative; display: grid; grid-template-columns: 22% 1fr;` tinggi tetap D1 (132px desktop), `border: 1px solid var(--garis); border-radius: 14px; background: var(--putih); box-shadow: var(--bayang); margin-top: 26px` (ruang untuk tab menonjol), padding dalam panel.
- `.tab-metrik`: absolut kanan atas `top: -14px; right: 18px;` latar biru `#2F5BFF` (D2), teks putih 12px 700 uppercase, sudut atas membulat, sisi kiri miring ala tab gambar bersih (`clip-path` poligon) — tanpa ikon tren; panah bila D3.
- `.panel-nilai`: `border-right: 1px solid var(--garis)` (garis pembatas gambar bersih), rata tengah vertikal.
- `.nominal`: `font-size: 20px; font-weight: 700; color: var(--hijau); white-space: nowrap;` negatif → `var(--merah-teks)`. Ukuran **tidak** memakai `clamp`/vw — tetap 20px di semua lebar (Q5). Panel dikunci 22% di ≥721px; bila nominal lebih panjang dari panel, `overflow: hidden` pada panel + nominal tetap satu baris (rizki terpotong diterima sesuai Q5; mobile D10 melebar 100%).
- `.banding`: 12px; `.naik` hijau, `.turun` merah-teks; label periode `var(--abu)`.
- `.panel-grafik`: grafik mengisi penuh area (`width/height: 100%`), grid tipis ala referensi.
- Mobile ≤720px: `grid-template-columns: 1fr` — panel nominal di atas (tab tetap kanan atas kartu), grafik di bawah dengan tinggi 150px (pola existing `4886-4899`).

Nominal existing juga dipakai tempat lain (Beranda lama `.baris-dashboard .nilai-besar` 26px) — **tidak diubah**; yang 20px hanya `.kartu-metrik .nominal` Ringkasan.

### 3.4 Yang tidak berubah

- Filter bersama (`partials/filter-rentang`) dan tombol preset: tidak diubah sama sekali. Perbandingan dibaca dari `rentang` yang memang sudah dikirim tombol (D4).
- Definisi keempat metrik, `labaRugiRentang`, `uang()`, rute `keuangan.index`, judul laman "Ringkasan".
- Beranda lama dan partial `_metrik` lain di luar Ringkasan (`_ringkasan.blade.php` hanya include `_metrik`): Beranda tidak memakai `_metrik` (grep 28 Des: hanya `_ringkasan.blade.php:1`). Bila Beranda ternyata memakai `metrikDashboard`/`GrafikMetrik::susun` lama, jalurnya tidak disentuh (§3.1.3, §3.2.1).

---

## 4. Berkas yang disentuh

| Berkas | Perubahan |
|---|---|
| `app/Services/LaporanService.php` | `seriHarianRentang()` baru; `metrikDashboard` memakai rentang + kunci `seri` ber-tanggal; terima rentang pembanding opsional → kunci `banding` |
| `app/Support/GrafikMetrik.php` | `susunRentang()` baru; `susun()` lama utuh |
| `app/Http/Controllers/KeuanganController.php` | cabang ringkasan: baca `rentang` valid, hitung pembanding (D5), oper ke service |
| `resources/views/keuangan/_metrik.blade.php` | struktur kartu baru (tab, panel nilai, baris banding), JS gambar ulang disesuaikan margin bila perlu |
| `resources/views/partials/grafik-metrik.blade.php` | label X jalur rentang (maks 5 / tanpa label), judul aksesibilitas label rentang |
| `public/css/warungku.css` | blok baru `.kartu-metrik` dkk. di akhir file; kelas lama tidak dihapus |
| `tests/Unit/GrafikMetrikTest.php` | test baru `susunRentang` (rentang 1 hari = 1 titik; rentang 8 hari = 8 nilai; semua nol label Rp0) — test lama tetap |
| `tests/Feature/DashboardTest.php` | relock: `ambilJudulBaris` XPath `h3.judul-baris` → judul di `.tab-metrik`; assert `count(seri)` = jumlah hari rentang default; test baru perbandingan per preset |

## 5. Test yang di-relock / ditambah

1. `GrafikMetrikTest`: + test `susunRentang` (1 hari, 8 hari, semua nol, rentang lintas bulan mis. 28 Nov–4 Des). Test lama `susun()` tidak berubah.
2. `DashboardTest::test_urutan_empat_judul_baris…` — XPath judul diarahkan ke tab baru; urutan Omzet/Omzet Bersih/Laba Kotor/Laba Bersih dan tanpa frasa waktu tetap.
3. `DashboardTest::test_default_rentang…` — `count(seri) === 31` → jumlah hari bulan berjalan (default tetap sebulan kalender penuh awal–akhir bulan, jadi angka sama tetapi kini berasal dari rentang, bukan konstanta 31).
4. Baru: GET `?rentang=7-hari` dengan transaksi hari ini + 8–15 hari lalu → view `metrik[].banding` berisi persen & selisih benar; GET tanpa `rentang` → `banding === null` dan HTML tanpa kelas `.banding`; GET `?rentang=hari-ini` dengan pembanding kemarin Rp0 → `persen === null`, selisih = nominal.
5. `KeuanganTest` (bila menyentuh Ringkasan): grep `metrikDashboard|_metrik|banding` di `tests/Feature/KeuanganTest.php` saat eksekusi, relock 1:1 bila ada.

## 6. Langkah eksekusi (langsung oleh Tina, tanpa Coder, tanpa commit)

1. Baseline: `git status --short && git log --oneline -3` (catat HEAD `b67427b` saat rencana ditulis; ada berkas untracked lama — jangan disentuh).
2. Implementasi §3 berurutan: service → GrafikMetrik → controller → view → CSS.
3. `docker exec warungku-dev-app php artisan view:cache` lalu `view:clear`.
4. Test terisolasi container (guard DB uji):
   `docker exec -e APP_ENV=testing -e DB_DATABASE=warungku_test -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync warungku-dev-app php artisan test --filter=GrafikMetrikTest` lalu `--filter=DashboardTest`.
5. Verifikasi browser sesi login (cookie-inject per skill): buka `/keuangan` tanpa preset, `?rentang=7-hari`, `?rentang=hari-ini`, isian manual November 2026 (transaksi nyata 5 & 28 Nov wira 1) → grafik tampil garisnya pada rentang yang sama dengan nominal; ukur `getComputedStyle(.nominal).fontSize === '20px'` untuk nominal Rp0 maupun Rp144.000; screenshot desktop 1280 + mobile 390; sampling/ukur posisi tab (`top < 0` relatif kartu) dan pembatas vertikal panel.
6. Isi data uji bila DB dev Desember kosong: **jangan** menambah transaksi palsu ke DB dev tanpa izin pemilik — verifikasi grafik memakai rentang November yang sudah berisi data. Bila perlu data Desember, minta izin dulu.
7. Laporan ke pemilik: diff ringkas per berkas + hasil test + screenshot. **Tidak commit, tidak deploy live** sampai pemilik bilang.

## 7. Risiko

- Nominal sangat panjang (≥ Rp1 miliar, 13+ karakter) di panel 22% pada lebar kartu kecil bisa terpotong (Q5 menerima). Di mobile panel 100% sehingga aman.
- Rentang manual sangat panjang (mis. setahun) → titik harian 365; SVG tetap digambar semua titik (pola existing juga 31). Rentang > 366 hari belum dibatasi — bila pemilik ingin, tambah batas di `RentangTanggal` sebagai job terpisah.
- `seriHarianRentang` memuat transaksi seluruh rentang sekali (`transaksiRentang`) — sama beratnya dengan nominal sekarang; tidak ada query per hari.
