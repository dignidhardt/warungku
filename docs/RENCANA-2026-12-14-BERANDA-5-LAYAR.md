# Rencana Perombakan Beranda Publik Warungku — 5 Layar

Tanggal: 2026-12-14 · Status: rencana untuk disetujui pemilik

## Ringkasan

Halaman depan `warungku` (alamat `/`) saat ini berbentuk halaman panjang biasa: satu banner
besar di atas, lalu daftar kegunaan aplikasi, lalu penutup. Rencana ini mengubahnya menjadi
**5 layar penuh** yang digeser satu per satu saat pengunjung menggulir — seperti majalah mini
yang tiap halamannya memenuhi seluruh layar. Di sisi kanan desktop ditambahkan **indikator
navigasi** (kotak bernomor 1–5) yang bisa diklik untuk lompat ke bagian mana pun, dan otomatis
menyala mengikuti posisi gulir pengunjung.

Di ponsel, tampilan kembali seperti biasa: tiap bagian hanya setinggi isinya, dan indikator
kanan tidak ditampilkan.

## Table 5 Layar (container)

| # | Judul layar | Isi | Warna latar |
|---|-------------|-----|-------------|
| 1 | Pembuka | Headline saja: **"Satu akun untuk semua Warungku"**. Tombol daftar/masuk dan tulisan "Gratis selama uji coba" dihapus dari sini. | Toska (gradien) |
| 2 | Masalah | "Kalau Warung masih pakai buku tulis:" — 3 kalimat masalah sehari-hari warung (stok baru ketahuan saat habis; uang kas tercampur uang pribadi; laporan dihitung ulang tengah malam). Bagian kiri layar berupa panel warna dekoratif, kotak teks di kanan. | Panel toska + kotak putih |
| 3 | Yang dicatat Warungku | 4 kartu: **Kasir**, **Stok**, **Uang**, **Laporan** — masing-masing satu kalimat penjelasan. | Putih di atas latar terang |
| 4 | Dipakai bertiga pun bisa | 3 poin: peran terpisah (admin/kasir/gudang), undang anggota pakai kode lewat menu Surat, satu akun untuk banyak warung. | Putih di atas latar terang |
| 5 | Penutup | "Buat warung pertamamu sekarang." + "Cukup nama, nomor HP, dan sandi." + tombol **Daftar gratis** yang menuju halaman pendaftaran. | Toska (gradien) |

## Keputusan pemilik yang diterapkan

1. Tiap layar setinggi layar monitor dikurangi tinggi pita menu atas (60px), sehingga menu
   tetap terlihat.
2. Layar 1 hanya headline — sapaan "Halo, <nama>", tombol Daftar/Masuk, dan pil
   "Gratis selama uji coba" dihilangkan dari beranda.
3. Indikator kanan bisa diklik dan menyala otomatis mengikuti gulir.
4. Paragraf status "masih dalam pengembangan" dihapus dari beranda.
5. Di ponsel: tinggi mengikuti isi, indikator disembunyikan, layar 2 menjadi satu kolom.

## Yang tidak berubah

- Menu atas (top-bar), halaman Masuk/Daftar/Dokumentasi/Download, dan seluruh aplikasi
  dalam (Warungku) tidak disentuh.
- Warna, font, dan ikon tetap milik aplikasi sendiri — tidak ada tambahan layanan luar.
- Semua tulisan tetap bahasa Indonesia yang sudah disetujui, tidak diubah ejaannya.

## Risiko dan mitgasi

| Risiko | Dampak | Mitigasi |
|--------|--------|----------|
| Tinggi layar berbeda antar perangkat (browser lama, ponsel kecil) | Layar 1–5 bisa lebih tinggi/rendah dari harapan | Di ponsel tinggi dibuat otomatis; di desktop ada fallback `100dvh` untuk address bar seluler |
| Indikator kanan menutupi isi di layar sempit | Konten tertutup | Indikator otomatis disembunyikan di bawah lebar 720px |
| Tombol "Daftar gratis" lama hilang dari layar 1 | Pengunjung tidak langsung melihat tombol | Tombol tetap ada dan menonjol di layar 5, plus menu atas tetap punya tautan Masuk |
| Pengunjung dengan animasi dimatikan (aksesibilitas) | Lompatan layar terasa kasar | Lompatan halus otomatis dimatikan bila sistem meminta pengurangan animasi |
| Tulisan "Gratis selama uji coba" tidak lagi tampil | Info promo hilang dari beranda | Keputusan pemilik; info masa uji coba bisa dipindah ke halaman Daftar di masa depan |

## Checklist penerimaan

- [ ] 5 layar masing-masing punya tanda `id="layar-1"` s.d. `layar-5`.
- [ ] Indikator kanan berisi tepat 5 tautan bernomor.
- [ ] Tidak ada sisa tulisan "Gratis selama uji coba", "masih dalam pengembangan", atau
      sapaan "Halo, " di beranda.
- [ ] Tombol "Daftar gratis" muncul tepat satu kali (layar 5).
- [ ] Semua pengujian otomatis lulus: 8 pengujian halaman depan, 20 pengujian tema.
