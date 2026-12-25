<?php

/**
 * Helper tampilan untuk format rupiah.
 *
 * Format tunggal untuk seluruh aplikasi: "Rp 100.000,00".
 *
 * Kenapa ada desimal padahal rupiah tidak memakai sen:
 * - Format dengan desimal selalu (",00") lebih konsisten dan tidak pernah
 *   berantakan antara tabel yang satu kolomnya "Rp 5.000" dan yang lain
 *   "Rp 5.000,00".
 * - Angka yang sudah berdesimal (dari perhitungan yang bisa pecah) tetap
 *   tampil utuh, tidak dibulatkan diam-diam.
 *
 * Sebelumnya setiap view menulis `number_format($n, 0, ',', '.')` sendiri, dan
 * itu mudah terlewat saat menambah halaman baru. Dikumpulkan di satu tempat
 * supaya format uang konsisten di seluruh aplikasi (termasuk pesan flash di
 * controller, yang tidak punya akses ke view).
 */
if (! function_exists('uang')) {
    /**
     * "Rp 100.000,00"
     *
     * Angka negatif ditulis dengan tanda minus Unicode ("−"), bukan
     * hyphen ("-"), supaya tampilan di tabel rapi dan sama dengan tanda
     * minus yang dipakai manual di beberapa tampilan.
     */
    function uang(int|float|null $nilai): string
    {
        $nilai = (float) ($nilai ?? 0);

        if ($nilai < 0) {
            return '− Rp '.number_format(abs($nilai), 2, ',', '.');
        }

        return 'Rp '.number_format($nilai, 2, ',', '.');
    }
}

if (! function_exists('uang_tanpa_prefix')) {
    /**
     * "100.000,00" — tanpa awalan "Rp".
     */
    function uang_tanpa_prefix(int|float|null $nilai): string
    {
        $nilai = (float) ($nilai ?? 0);

        if ($nilai < 0) {
            return '− '.number_format(abs($nilai), 2, ',', '.');
        }

        return number_format($nilai, 2, ',', '.');
    }
}

if (! function_exists('uang_tanpa_desimal')) {
    /**
     * "100.000" — untuk input form: angka bulat saja, tanpa ",00" yang
     * merepotkan saat diketik ulang.
     */
    function uang_tanpa_desimal(int|float|null $nilai): string
    {
        return number_format((float) ($nilai ?? 0), 0, ',', '.');
    }
}

if (! function_exists('rupiah_input')) {
    /**
     * Format angka input rupiah: "100000" -> "100.000" (pembatas ribuan
     * saja, tanpa desimal supaya tidak merepotkan saat diketik ulang).
     *
     * Dipakai untuk field input supaya nominal yang diketik lebih mudah
     * dibaca. Nilai yang dikirim ke server tetap angka biasa.
     */
    function rupiah_input(int|float|string|null $nilai): string
    {
        $angka = preg_replace('/[^0-9]/', '', (string) $nilai);

        if ($angka === '') {
            return '';
        }

        return number_format((float) $angka, 0, ',', '.');
    }
}

if (! function_exists('formatTelepon')) {
    /**
     * Normalisasi nomor telepon ke satu bentuk baku.
     *
     * Aturan warung (P2):
     * - 13 digit berawalan "62" -> "+62-XXX-XXXX-XXXX"
     * - 12 digit berawalan "0"  -> "0XXX-XXXX-XXXX"
     * - Panjang lain           -> apa adanya, hanya digitnya saja (tanpa
     *                             memaksa tanda plus/dash).
     *
     * Dipakai saat menyimpan (Pemasok) dan saat menampilkan di tabel, supaya
     * nomor yang diketik "0812 3456 7890" atau "+62 812-3456-7890" tampil
     * seragam. Nilai kosong menjadi string kosong.
     */
    function formatTelepon(?string $nilai): string
    {
        $digit = preg_replace('/\D+/', '', (string) $nilai);

        if ($digit === '') {
            return '';
        }

        $panjang = strlen($digit);

        if ($panjang === 13 && str_starts_with($digit, '62')) {
            return '+62-'.substr($digit, 2, 3).'-'.substr($digit, 5, 4).'-'.substr($digit, 9, 4);
        }

        if ($panjang === 12 && str_starts_with($digit, '0')) {
            return substr($digit, 0, 4).'-'.substr($digit, 4, 4).'-'.substr($digit, 8, 4);
        }

        return $digit;
    }
}

if (! function_exists('currentWarung')) {
    /**
     * Warung (tenant) yang sedang aktif, atau null bila tidak ada.
     *
     * Dipakai global scope `MilikWarung` sehingga SEMUA query data inti
     * otomatis ter-scope ke warung ini tanpa mengubah satu per satu.
     *
     * Urutan sumber:
     * 1. Sesi guard `warung` (login panel warung / laman Login User Warung).
     * 2. `warung_id` user guard `web` yang sedang login — jalur `/login`
     *    biasa tidak membuka sesi guard `warung`, tetapi user hasil backfill
     *    sudah terikat ke "Warung Dev" (S3a), sehingga data dev tetap
     *    terbaca.
     * 3. CLI non-test (tinker/seed): "Warung Dev", supaya seed idempoten
     *    terhadap baris yang sudah di-backfill. Test dan HTTP TIDAK memakai
     *    jalur ini.
     *
     * Null berarti "tidak ada warung aktif" — global scope lalu hanya
     * melihat baris `warung_id IS NULL` (lihat `MilikWarung`). Untuk user
     * yang login tapi belum terikat warung, itu berarti daftar kosong.
     *
     * Penjaga rekursi: membaca user guard `web` memicu query `users`, yang
     * global scopenya memanggil helper ini lagi. Selama resolusi berjalan,
     * helper mengembalikan null sehingga query user tidak ikut ter-scope
     * (autentikasi harus tetap menemukan akun).
     *
     * Hasil di-cache pada objek `Request` (bukan container/static): satu
     * request selalu mendapat objek baru, sehingga login/logout berikutnya
     * tidak memakai nilai basi walau proses PHP dipakai ulang (test client).
     */
    function currentWarung(): ?\App\Models\Warung
    {
        static $kedalaman = 0;

        if ($kedalaman > 0) {
            return null;
        }

        $request = app()->bound('request') ? request() : null;
        $kunci = '__warung_aktif';

        if ($request !== null && $request->attributes->has($kunci)) {
            return $request->attributes->get($kunci);
        }

        $kedalaman++;

        try {
            $warung = warungAktifDariSesi();
        } catch (\Throwable) {
            // Guard belum terdaftar / container sangat awal — anggap tidak ada
            // warung aktif daripada membuat halaman 500.
            $warung = null;
        } finally {
            $kedalaman--;
        }

        if ($request !== null) {
            $request->attributes->set($kunci, $warung);
        }

        return $warung;
    }
}

if (! function_exists('warungAktifDariSesi')) {
    /**
     * Resolusi warung aktif dari sesi login (tanpa cache/penjaga rekursi).
     *
     * @internal dipakai `currentWarung()`.
     */
    function warungAktifDariSesi(): ?\App\Models\Warung
    {
        // CLI non-test (tinker/seed): jadikan "Warung Dev" warung aktif supaya
        // baris baru ikut ter-backfill. Dicek LEBIH DULU, sebelum menyentuh
        // guard: di console tidak ada session, sehingga membaca guard bisa
        // melempar exception dan membuat data seed jatuh tanpa warung.
        // Request HTTP berjalan di SAPI `cli-server` (bukan `cli`), jadi
        // cabang ini tidak aktif untuk web.
        if (app()->runningInConsole() && ! app()->environment('testing')) {
            return \App\Models\Warung::query()->where('nama', 'Warung Dev')->first();
        }

        $panel = \Illuminate\Support\Facades\Auth::guard('warung')->user();

        if ($panel !== null) {
            return $panel;
        }

        $user = \Illuminate\Support\Facades\Auth::guard('web')->user();

        if ($user !== null) {
            return $user->warung_id !== null
                ? \App\Models\Warung::query()->find($user->warung_id)
                : null;
        }

        return null;
    }
}

if (! function_exists('huruf_awal_besar')) {
    /**
     * "toko adi" -> "Toko Adi", "dus" -> "Dus", "botol" -> "Botol".
     *
     * Huruf pertama setiap kata dibesarkan. Dipakai untuk master data
     * (kategori, satuan, satuan kemasan, supplier) supaya penamaannya
     * konsisten: tidak ada lagi "dus" di satu tempat dan "Dus" di tempat lain.
     */
    function huruf_awal_besar(string $teks): string
    {
        $teks = trim($teks);

        if ($teks === '') {
            return '';
        }

        // Kata-kata penghubung (dan, dari, untuk, dll) tetap lowercase
        // supaya nama seperti "Toko dan Grosir" tidak jadi "Toko Dan Grosir".
        $kecil = ['dan', 'di', 'dari', 'ke', 'untuk', 'pada', 'yang', 'di'];

        $kata = preg_split('/(\s+)/u', $teks, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($kata as $i => $bagian) {
            if ($bagian === '' || preg_match('/^\s+$/u', $bagian)) {
                continue;
            }

            $kata[$i] = in_array(mb_strtolower($bagian), $kecil, true)
                ? mb_strtolower($bagian)
                : mb_convert_case($bagian, MB_CASE_TITLE, 'UTF-8');
        }

        return implode('', $kata);
    }
}

if (! function_exists('ukuran_berkas')) {
    /**
     * Ukuran berkas ramah dibaca: "0 B", "512 B", "20,2 KB", "2,0 GB".
     */
    function ukuran_berkas(int|float|null $byte): string
    {
        $nilai = max(0, (float) ($byte ?? 0));

        if ($nilai < 1024) {
            return (int) round($nilai).' B';
        }

        $satuan = ['B', 'KB', 'MB', 'GB', 'TB'];
        $indeks = 0;

        while ($nilai >= 1024 && $indeks < count($satuan) - 1) {
            $nilai /= 1024;
            $indeks++;
        }

        return number_format($nilai, 1, ',', '.').' '.$satuan[$indeks];
    }
}
