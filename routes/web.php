<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KeuanganController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\PembelianController;
use App\Http\Controllers\Pengguna\Auth\PenggunaAuthController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\QrisController;
use App\Http\Controllers\StokController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TransaksiController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarungkuController;
use App\Http\Controllers\Warung\Auth\GoogleVerifikasiController;
use App\Http\Controllers\Warung\Auth\WarungAuthController;
use App\Http\Middleware\EnsurePengguna;
use App\Http\Middleware\EnsureUserIsAdminOrKasir;
use App\Http\Middleware\IsAdmin;
use App\Http\Middleware\IsAdminOrGudang;
use App\Http\Middleware\RedirectIfPengguna;
use App\Http\Middleware\TanganiVerifikasiGoogle;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UmpanBalikController;

/*
|--------------------------------------------------------------------------
| Rute Warungku
|--------------------------------------------------------------------------
| Struktur sengaja eksplisit (bukan Route::resource) karena controller hanya
| mengimplementasikan aksi yang benar-benar dipakai. Route::resource mendaftar
| 7 aksi; kalau controller tidak punya method-nya, halaman 500.
|
| URUTAN PENTING: rute statis harus didaftarkan SEBELUM rute berparameter
| dengan prefiks sama. `/stok/create` wajib didaftarkan sebelum `/stok/{stok}`
| (detail produk di akhir file), kalau tidak "create" akan dianggap id produk
| dan halaman jadi 404.
|
| PEMISAHAN HAK AKSES:
| - Kasir: kasir (jual), struk, riwayat, stok (lihat), tutup buku.
| - Gudang: stok (lihat + tambah/sesuaikan barang masuk), pengeluaran,
|   pembelian, supplier. TIDAK menjual (kasir/QRIS) dan TIDAK membuat produk.
| - Admin: semua di atas, ditambah laporan penjualan, retur, pemasukan,
|   laba rugi, buku kas, master data, karyawan, dan pembatalan transaksi.
| Alasan tutup buku boleh kasir: itu pekerjaan akhir shift, bukan wewenang
| pemilik. Tapi melihat laporan penjualan, laba rugi, dan buku kas tetap
| admin, karena di situ terlihat seluruh kondisi keuangan usaha.
*/

// Landing publik: halaman pertama sebelum pengguna masuk ke panel. Menggantikan
// redirect lama ke laman Warung. Selalu didaftarkan paling atas agar tidak
// tertimpa rute lain.
Route::get('/', [LandingController::class, 'home'])->name('landing.home');

// Laman Dokumentasi publik (tanpa auth): placeholder di menu top-bar landing.
// Tamu maupun pengguna login bisa membukanya.
Route::get('/dokumentasi', fn () => view('dokumentasi', ['aktif' => 'dokumentasi']))->name('dokumentasi');

// Halaman placeholder publik; APK belum tersedia.
Route::get('/download', fn () => view('download', ['aktif' => 'download']))->name('download');

Route::get('/privasi', fn () => view('privasi', ['aktif' => 'privasi']))->name('privasi');
Route::get('/syarat', fn () => view('syarat', ['aktif' => 'syarat']))->name('syarat');

Route::post('/umpan-balik', [UmpanBalikController::class, 'simpan'])
    ->middleware('throttle:20,1')
    ->name('umpan-balik.simpan');

// Jalur login staff lama DITUTUP sejak login terpadu: /login (GET+POST)
// dialihkan ke laman masuk pengguna. Nama rute `login`/`login.attempt` tetap
// didaftarkan karena middleware `auth` bawaan dan controller lama masih
// merujuknya sebagai tujuan redirect; keduanya kini hanya meneruskan ke
// /masuk. Login Google lama tetap menuju /auth/google (dipakai alur
// verifikasi email panel).
Route::get('/login', fn () => redirect()->route('pengguna.masuk'))->name('login');
Route::post('/login', fn () => redirect()->route('pengguna.masuk'))->name('login.attempt');

Route::get('/auth/google', [GoogleController::class, 'redirectToGoogle'])->name('auth.google');

// Callback Google sengaja di LUAR middleware guest: bila sesi pengguna
// setengah jadi (mis. sudah login dari percobaan sebelumnya), middleware
// guest akan memantulkannya ke /home sebelum callback sempat diproses,
// sehingga login Google "tidak terjadi apa-apa". Controller sendiri yang
// memutuskan akun mana yang dipakai.
//
// TanganiVerifikasiGoogle berjalan lebih dulu: bila callback ini berasal dari
// popup verifikasi email daftar warung (state berawalan `verifikasi-daftar:`
// dan cocok dengan penanda acak di session), middleware itu menangani dan
// mengembalikan halaman popup TANPA login. Selain itu request diteruskan ke
// controller login seperti biasa.
Route::get('/auth/google/callback', [GoogleController::class, 'handleCallback'])
    ->middleware([TanganiVerifikasiGoogle::class, 'throttle:30,1'])
    ->name('auth.google.callback');

// ---------- Akun pengguna platform (S2) ----------
// Gerbang masuk akun pengguna ("orang"): masuk/daftar dengan telepon/email.
// Laman ini khusus tamu — pengguna yang sudah login dipantulkan ke Home.
Route::middleware(RedirectIfPengguna::class)->group(function () {
    Route::get('/masuk', [PenggunaAuthController::class, 'showMasuk'])->name('pengguna.masuk');
    // Cap per-IP tambahan di atas kuota per-akun 5/menit di controller:
    // menahan credential spraying lintas banyak akun dari satu IP. Limiter
    // bernama `pengguna-masuk` didefinisikan di bootstrap/app.php.
    Route::post('/masuk', [PenggunaAuthController::class, 'masuk'])
        ->middleware('throttle:pengguna-masuk')
        ->name('pengguna.masuk.attempt');

    Route::get('/daftar', [PenggunaAuthController::class, 'showDaftar'])->name('pengguna.daftar');
    Route::post('/daftar', [PenggunaAuthController::class, 'daftar'])
        ->middleware('throttle:pengguna-daftar')
        ->name('pengguna.daftar.simpan');

    // OTP WhatsApp untuk form daftar pengguna. Pengiriman memakai rute
    // /otp/kirim yang sudah ada (service memaksa konteks daftar-warung).
    // Periksa memakai endpoint di bawah karena ia juga menandai nomor
    // terverifikasi di session. OTP TIDAK pernah dikembalikan di respons;
    // mode dev menulisnya ke log.
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/daftar/otp/periksa', [PenggunaAuthController::class, 'otpPeriksa'])
            ->name('pengguna.otp.periksa');
    });

    // "Login dengan Google" untuk akun pengguna. Callback memakai rute
    // bersama /auth/google/callback yang SUDAH terdaftar di Google Console:
    // tidak ada URI baru. State OAuth berawalan `login-pengguna:` ditandai di
    // session oleh googleRedirect, lalu TanganiVerifikasiGoogle menyerahkan
    // callback ke PenggunaAuthController::googleCallback. Throttle per-IP
    // menahan penyalahgunaan rute.
    Route::get('/auth/google/pengguna', [PenggunaAuthController::class, 'googleRedirect'])
        ->middleware('throttle:30,1')
        ->name('pengguna.google');

    // "Daftar dengan Google" — jalur OAuth intent daftar. Callback tetap
    // memakai /auth/google/callback (sudah terdaftar); state berawalan
    // `daftar-pengguna:` diserahkan middleware ke googleDaftarCallback.
    Route::get('/auth/google/daftar', [PenggunaAuthController::class, 'googleDaftarRedirect'])
        ->middleware('throttle:30,1')
        ->name('pengguna.google.daftar');

    // Laman lengkapi-data daftar Google (nama/telepon/sandi). Tamu-only dan
    // wajib punya marker sesi (5 menit) dari callback; tanpa itu dipantulkan
    // ke /daftar oleh controller.
    Route::get('/daftar/lengkapi', [PenggunaAuthController::class, 'showLengkapi'])
        ->name('pengguna.daftar.lengkapi');
    Route::post('/daftar/lengkapi', [PenggunaAuthController::class, 'lengkapi'])
        ->middleware('throttle:pengguna-daftar')
        ->name('pengguna.daftar.lengkapi.simpan');
});

// Keluar total (pengguna + warung + web) — satu tombol sesuai keputusan
// pemilik. Sengaja TANPA middleware auth: logout harus selalu bisa dilakukan.
Route::post('/keluar', [PenggunaAuthController::class, 'keluar'])->name('pengguna.keluar');

// ---------- Pengaturan akun pengguna (S3/S4) ----------
// Laman info akun + aksi edit per baris (nama langsung, telepon via OTP,
// email via Google).
// Tamu diarahkan ke /masuk lewat EnsurePengguna (bukan middleware `auth`
// bawaan yang menuju /login). Rute /warungku memakai middleware yang sama.
Route::middleware(EnsurePengguna::class)->group(function () {
    Route::get('/pengaturan', [PengaturanController::class, 'show'])->name('pengaturan.show');

    // Edit nama: disimpan langsung (tanpa verifikasi tambahan).
    Route::post('/pengaturan/nama', [PengaturanController::class, 'ubahNama'])
        ->middleware('throttle:10,1')
        ->name('pengaturan.nama');

    // Ubah telepon: OTP ke nomor BARU (konteks server `ubah-telepon`). Nomor
    // lama utuh sampai periksa OTP berhasil — hanya `periksa` yang menulis.
    Route::post('/pengaturan/telepon/kirim', [PengaturanController::class, 'kirimOtpTelepon'])
        ->middleware('throttle:10,1')
        ->name('pengaturan.telepon.kirim');
    Route::post('/pengaturan/telepon/periksa', [PengaturanController::class, 'periksaOtpTelepon'])
        ->middleware('throttle:20,1')
        ->name('pengaturan.telepon.periksa');

    // Ubah email: hanya diterima bila sudah diverifikasi lewat popup Google
    // (marker sesi `pengguna.verifikasi.email`). Rute popup verifikasinya
    // tetap `warung.google.verifikasi` yang sudah ada.
    Route::post('/pengaturan/email', [PengaturanController::class, 'ubahEmail'])
        ->middleware('throttle:10,1')
        ->name('pengaturan.email');
});

// ---------- Tab Warungku (S4) ----------
// Daftar warung milik akun pengguna, buat warung baru, dan pilih warung aktif.
// Tamu diarahkan ke /masuk lewat EnsurePengguna. Urutan `/warungku/buat`
// (2 segmen) sebelum `/warungku/{warung}/pilih` (3 segmen) sekadar konvensi
// keterbacaan — keduanya tak mungkin saling tertelan.
// `buat` menulis berat (warung + seed + user + pivot): dibatasi 10/menit per IP.
Route::middleware(EnsurePengguna::class)->group(function () {
    Route::get('/warungku', [WarungkuController::class, 'index'])->name('warungku.index');
    Route::post('/warungku/buat', [WarungkuController::class, 'buat'])
        ->middleware('throttle:10,1')
        ->name('warungku.buat');
    // Undang anggota via UID (S5) — hanya pemilik warung yang boleh (403
    // ditegakkan di controller). Path 3 segmen, tidak tertelan rute statis.
    Route::post('/warungku/{warung}/undang', [WarungkuController::class, 'undang'])
        ->middleware('throttle:10,1')
        ->name('warungku.undang');
    Route::post('/warungku/{warung}/pilih', [WarungkuController::class, 'pilih'])->name('warungku.pilih');

    // Keluar dari warung rekan (hapus baris pivot AKTIF milik pengguna login)
    // + notifikasi ANGGOTA_KELUAR ke para admin warung.
    Route::post('/warungku/{warung}/keluar', [WarungkuController::class, 'keluar'])
        ->name('warungku.keluar');

    // Konfigurasi Warung (hanya admin warung itu; 403 selain itu): kelola
    // anggota, undang UID baru, dan log akses warung.
    Route::get('/warungku/{warung}/konfigurasi', [WarungkuController::class, 'konfigurasi'])
        ->name('warungku.konfigurasi');
    Route::post('/warungku/{warung}/konfigurasi/peran', [WarungkuController::class, 'ubahPeranKonfigurasi'])
        ->name('warungku.konfigurasi.peran');
    Route::post('/warungku/{warung}/konfigurasi/hapus', [WarungkuController::class, 'hapusAnggotaKonfigurasi'])
        ->name('warungku.konfigurasi.hapus');

    // Jawab undangan tertunda lewat tombol Surat di top-bar. Hanya baris pivot
    // PENDING milik pengguna login yang diproses (lihat controller).
    Route::post('/warungku/{warung}/undangan/terima', [WarungkuController::class, 'terimaUndangan'])
        ->name('warungku.undangan.terima');
    Route::post('/warungku/{warung}/undangan/tolak', [WarungkuController::class, 'tolakUndangan'])
        ->name('warungku.undangan.tolak');

    // Tandai semua notifikasi pengguna login sudah dibaca (tombol di panel
    // lonceng). Tamu diarahkan ke /masuk oleh EnsurePengguna.
    Route::post('/notifikasi/tandai-dibaca', [WarungkuController::class, 'tandaiNotifikasiDibaca'])
        ->name('notifikasi.tandai-dibaca');
});

// ---------- Warung (multi-tenant S3a) ----------
// Pendaftaran/login akun warung DITUTUP sejak S2: akun platform kini memakai
// jalur pengguna (/masuk, /daftar). Rute lama tetap hidup sebagai redirect
// 302 permanen supaya tautan/bookmark lama tidak mati. Nama rute lama
// dipertahankan karena controller warung (login user/keluar) masih merujuknya.
Route::get('/warung/masuk', fn () => redirect()->route('pengguna.masuk'))->name('warung.masuk');
Route::post('/warung/masuk', fn () => redirect()->route('pengguna.masuk'))->name('warung.masuk.attempt');
Route::get('/warung/daftar', fn () => redirect()->route('pengguna.daftar'))->name('warung.daftar');
Route::post('/warung/daftar', fn () => redirect()->route('pengguna.daftar'))->name('warung.daftar.simpan');
Route::get('/auth/google/warung', fn () => redirect()->route('pengguna.masuk'))->name('warung.google');

// Endpoint periksa OTP daftar warung lama tidak dipakai klien baru (endpoint
// OTP pengguna kini `/daftar/otp/periksa`). Redirect 302 supaya tautan lama
// tidak berakhir 404; GET & POST sama-sama dialihkan ke laman daftar.
Route::get('/warung/otp/periksa', fn () => redirect()->route('pengguna.daftar'))->name('warung.otp.periksa');
Route::post('/warung/otp/periksa', fn () => redirect()->route('pengguna.daftar'))->name('warung.otp.periksa.simpan');

// Verifikasi email lewat popup OAuth Google (tidak login). Callback-nya
// memakai rute /auth/google/callback yang sama, ditangani TanganiVerifikasiGoogle.
// Dipakai form daftar pengguna untuk memverifikasi email opsional.
Route::get('/auth/google/verifikasi', [GoogleVerifikasiController::class, 'redirect'])
    ->name('warung.google.verifikasi');

// Laman login staff lama DITUTUP (login terpadu): pilih warung langsung masuk
// panel. Rute lama tetap hidup sebagai redirect ke laman masuk pengguna supaya
// tautan/bookmark tidak 404. Nama rute dipertahankan untuk rujukan lama.
Route::get('/warung/user/login', fn () => redirect()->route('pengguna.masuk'))
    ->name('warung.user.login');
Route::post('/warung/user/login', fn () => redirect()->route('pengguna.masuk'))
    ->name('warung.user.login.attempt');

Route::post('/warung/keluar', [WarungAuthController::class, 'keluar'])->name('warung.keluar');

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ---------- OTP WhatsApp (Fonnte) untuk form daftar warung S3a ----------
// Publik (belum login): dipakai tombol "Verifikasi" di samping kolom
// Telepon. Dibatasi 10 permintaan/menit per IP agar tidak jadi alat spam.
// OTP TIDAK pernah dikembalikan di respons; mode dev menulisnya ke log.
// `konteks` TIDAK diterima dari klien: service memakai konstanta server
// supaya cooldown/batas tidak bisa dilewati dengan konteks acak.
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/otp/kirim', function (\Illuminate\Http\Request $request, \App\Services\OtpService $otp) {
        $data = $request->validate([
            'telepon' => ['required', 'string', 'max:30'],
        ]);

        $hasil = $otp->kirim($data['telepon']);

        return response()->json($hasil, $hasil['success'] ? 200 : 422);
    })->name('otp.kirim');

    Route::post('/otp/verifikasi', function (\Illuminate\Http\Request $request, \App\Services\OtpService $otp) {
        $data = $request->validate([
            'telepon' => ['required', 'string', 'max:30'],
            'kode' => ['required', 'string', 'max:10'],
        ]);

        $sah = $otp->verifikasi($data['telepon'], $data['kode']);

        return response()->json([
            'success' => $sah,
            'message' => $sah
                ? 'Nomor berhasil diverifikasi.'
                : 'Kode verifikasi salah atau sudah kedaluwarsa.',
        ], $sah ? 200 : 422);
    })->name('otp.verifikasi');
});

Route::middleware('auth')->group(function () {

    // ---------- Dashboard ----------
    Route::get('/home', DashboardController::class)->name('home');
    Route::get('/dashboard', DashboardController::class);

    // ---------- Kasir / transaksi (admin & kasir) ----------
    // Gudang tidak menjual: guard-nya ditegakkan di rute, bukan hanya di UI.
    // Route `struk` & `riwayat` dibiarkan terbuka untuk semua peran (gudang
    // boleh mencetak/melihat arsip), tetapi Kasir & QRIS khusus admin/kasir.
    Route::middleware(EnsureUserIsAdminOrKasir::class)->group(function () {
        Route::get('/transaksi', [TransaksiController::class, 'index'])->name('transaksi.index');
        Route::post('/transaksi', [TransaksiController::class, 'store'])->name('transaksi.store');

        // QRIS Default (iPaymu): buat draft lalu polling status sampai lunas.
        Route::post('/transaksi/qris', [QrisController::class, 'store'])->name('transaksi.qris');
        Route::get('/transaksi/qris/{draft}/status', [QrisController::class, 'status'])->name('transaksi.qris.status');
    });

    Route::get('/transaksi/{transaksi}/struk', [TransaksiController::class, 'struk'])->name('transaksi.struk');

    // Riwayat: semua peran boleh melihat, hanya admin yang boleh mengoreksi.
    Route::get('/riwayat', [TransaksiController::class, 'riwayat'])->name('transaksi.riwayat');

    // ---------- Laporan penjualan (khusus admin) ----------
    // Berisi data penjualan seluruh usaha; gudang & kasir tidak boleh.
    Route::middleware(IsAdmin::class)->group(function () {
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/export-excel', [LaporanController::class, 'exportExcel'])->name('laporan.excel');
        Route::get('/laporan/export-pdf', [LaporanController::class, 'exportPdf'])->name('laporan.pdf');
    });

    // ---------- Backup (khusus admin) ----------
    // Arsip .zip terenkripsi per warung: tujuan "Backup lokal server
    // Warungku" + Google Drive admin warung. Rute statis wajib SEBELUM
    // rute berparameter `/backup/{arsip}/...`.
    Route::middleware(IsAdmin::class)->group(function () {
        Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
        Route::post('/backup/jalankan', [BackupController::class, 'jalankan'])
            ->middleware('throttle:5,1')
            ->name('backup.jalankan');
        Route::post('/backup/kode/ganti', [BackupController::class, 'gantiKode'])
            ->middleware('throttle:5,1')
            ->name('backup.kode.ganti');
        Route::post('/backup/drive/sync', [BackupController::class, 'sinkronDrive'])
            ->middleware('throttle:5,1')
            ->name('backup.drive.sync');
        Route::post('/backup/restore/cari', [BackupController::class, 'cariArsip'])
            ->middleware('throttle:5,1')
            ->name('backup.restore.cari');
        Route::get('/backup/drive/hubungkan', [BackupController::class, 'hubungkanDrive'])->name('backup.drive.hubungkan');
        Route::post('/backup/drive/putuskan', [BackupController::class, 'putuskanDrive'])->name('backup.drive.putuskan');
        Route::post('/backup/warung', [BackupController::class, 'buatWarung'])
            ->middleware('throttle:5,1')
            ->name('backup.warung.buat');
        Route::post('/backup/restore', [BackupController::class, 'restore'])
            ->middleware('throttle:3,1')
            ->name('backup.restore');
        Route::get('/backup/{arsip}/unduh', [BackupController::class, 'unduh'])->name('backup.unduh');
        Route::get('/backup/{arsip}/unduh-drive', [BackupController::class, 'unduhDrive'])->name('backup.unduh-drive');
        Route::delete('/backup/{arsip}', [BackupController::class, 'hapus'])->name('backup.hapus');
    });

    // ---------- Chatbot (semua peran) ----------
    Route::get('/chatbot/sesi', [ChatbotController::class, 'sesiIndex'])->name('chatbot.sesi.index');
    Route::get('/chatbot/sesi/{id}/pesan', [ChatbotController::class, 'sesiPesan'])->name('chatbot.sesi.pesan');
    Route::post('/chatbot/sesi', [ChatbotController::class, 'sesiBaru'])->name('chatbot.sesi.baru');
    Route::delete('/chatbot/sesi/{id}/hapus', [ChatbotController::class, 'sesiHapus'])->name('chatbot.sesi.hapus');
    Route::get('/chatbot/unduh', [ChatbotController::class, 'unduh'])->middleware('signed')->name('chatbot.unduh');
    Route::get('/chatbot/riwayat', fn () => redirect()->route('chatbot.index'))->name('chatbot.riwayat');
    Route::get('/chatbot', [ChatbotController::class, 'index'])->name('chatbot.index');
    Route::post('/chatbot/kirim', [ChatbotController::class, 'kirim'])->middleware('throttle:20,1')->name('chatbot.kirim');
    Route::post('/chatbot/kirim/stream', [ChatbotController::class, 'kirimStream'])->middleware('throttle:20,1')->name('chatbot.kirim.stream');

    // ---------- Tutup buku: pekerjaan akhir shift, admin & kasir ----------
    // Laman sendiri (di atas grup admin) supaya kasir bisa membukanya tanpa
    // hak admin; tombol gerbangnya ada di laman Kasir.
    Route::middleware(EnsureUserIsAdminOrKasir::class)->group(function () {
        Route::get('/tutup-buku', [KeuanganController::class, 'tutupBuku'])->name('keuangan.tutup-buku');
        Route::post('/tutup-buku', [KeuanganController::class, 'simpanTutupBuku'])->name('keuangan.tutup-buku.simpan');
    });

    // ---------- Stok: daftar & riwayat boleh semua peran ----------
    Route::get('/stok', [StokController::class, 'index'])->name('stok.index');
    Route::get('/stok/riwayat', [StokController::class, 'riwayat'])->name('stok.riwayat');

    // ---------- Stok, Pembelian, Pengeluaran: admin + gudang ----------
    //
    // Hak akses "Gudang": baca Inventaris (stok), tambah/sesuaikan stok
    // sebagai jalur barang masuk, Pembelian, Pengeluaran, dan Supplier.
    // Yang tetap khusus admin saja: CRUD produk, pemasukan, laporan
    // penjualan, master data, retur, dan karyawan.
    Route::middleware(IsAdminOrGudang::class)->group(function () {

        // ---------- Pembelian: riwayat (input lewat controller ini) ----------
        Route::get('/pembelian', [PembelianController::class, 'index'])->name('pembelian.index');
        Route::post('/pembelian', [PembelianController::class, 'store'])->name('pembelian.store');
        Route::get('/pembelian/{pembelian}', [PembelianController::class, 'show'])->name('pembelian.show');
        Route::delete('/pembelian/{pembelian}', [PembelianController::class, 'destroy'])
            ->name('pembelian.batal');

        // ---------- Pengeluaran (log + input di lamannya sendiri) ----------
        Route::get('/keuangan/pengeluaran', [KeuanganController::class, 'pengeluaran'])->name('keuangan.pengeluaran');
        Route::post('/stok/pengeluaran', [StokController::class, 'simpanPengeluaran'])
            ->name('stok.pengeluaran.simpan');
        Route::delete('/keuangan/pengeluaran/{pengeluaran}', [KeuanganController::class, 'hapusPengeluaran'])
            ->name('keuangan.pengeluaran.hapus');

        // ---------- Supplier ----------
        Route::get('/supplier', [SupplierController::class, 'index'])->name('master.supplier');
        Route::get('/supplier/create', [SupplierController::class, 'create'])->name('master.supplier.create');
        Route::post('/supplier', [SupplierController::class, 'store'])->name('master.supplier.store');
        // Edit per-field dari tabel (pena): payload `field` + `value`.
        // Didaftarkan sebelum `{supplier}` yang lebih umum.
        Route::put('/supplier/{supplier}/field', [SupplierController::class, 'ubahField'])->name('master.supplier.field');
        Route::get('/supplier/{supplier}/edit', [SupplierController::class, 'edit'])->name('master.supplier.edit');
        Route::put('/supplier/{supplier}', [SupplierController::class, 'update'])->name('master.supplier.update');
        Route::delete('/supplier/{supplier}', [SupplierController::class, 'destroy'])->name('master.supplier.hapus');

        // Produk: CRUD khusus admin (lihat grup IsAdmin di bawah). Gudang
        // hanya lewat jalur tambah/sesuaikan stok di sini.

        // Penyesuaian & penambahan stok (stok opname, barang datang). Jalur
        // barang masuk untuk gudang sejak form Pembelian dihapus dari
        // Inventaris.
        Route::post('/stok/{stok}/sesuaikan', [StokController::class, 'sesuaikan'])->name('stok.sesuaikan');
        Route::post('/stok/{stok}/tambah', [StokController::class, 'tambah'])->name('stok.tambah');
    });

    // ---------- Khusus admin ----------
    Route::middleware(IsAdmin::class)->group(function () {

        // Koreksi transaksi yang sudah terjadi.
        Route::post('/transaksi/{transaksi}/batal', [TransaksiController::class, 'batal'])
            ->name('transaksi.batal');

        Route::get('/transaksi/{transaksi}/retur', [TransaksiController::class, 'formRetur'])
            ->name('transaksi.retur');
        Route::post('/transaksi/{transaksi}/retur', [TransaksiController::class, 'simpanRetur'])
            ->name('transaksi.retur.simpan');

        // ---------- Keuangan ----------
        // Laba rugi & buku kas kini tab di /keuangan (LabaRugi/BukuKas
        // hanya redirect 302; nama rute dipertahankan agar tautan lama hidup).
        Route::get('/keuangan', [KeuanganController::class, 'index'])->name('keuangan.index');
        Route::get('/keuangan/laba-rugi', [KeuanganController::class, 'labaRugi'])->name('keuangan.laba-rugi');
        Route::get('/keuangan/buku-kas', [KeuanganController::class, 'bukuKas'])->name('keuangan.buku-kas');
        // ---------- Pemasukan (khusus admin) ----------
        Route::get('/keuangan/pemasukan', [KeuanganController::class, 'pemasukan'])->name('keuangan.pemasukan');
        Route::post('/stok/pemasukan', [StokController::class, 'simpanPemasukan'])
            ->name('stok.pemasukan.simpan');
        Route::delete('/keuangan/pemasukan/{pemasukan}', [KeuanganController::class, 'hapusPemasukan'])
            ->name('keuangan.pemasukan.hapus');

        // ---------- Produk: CRUD khusus admin ----------
        // Gudang boleh menambah/menyesuaikan stok (barang masuk), tetapi
        // tidak boleh membuat/mengubah/menghapus produk — itu keputusan
        // pemilik, sama seperti UI yang menyembunyikan tombolnya.
        // Rute statis didaftarkan sebelum yang berparameter.
        Route::get('/stok/create', [StokController::class, 'create'])->name('stok.create');
        Route::post('/stok', [StokController::class, 'store'])->name('stok.store');
        Route::get('/stok/{stok}/edit', [StokController::class, 'edit'])->name('stok.edit');
        Route::put('/stok/{stok}', [StokController::class, 'update'])->name('stok.update');
        Route::delete('/stok/{stok}', [StokController::class, 'destroy'])->name('stok.destroy');

        // Kelola anggota & peran (dulu "Manajemen Karyawan").
        // Daftar keanggotaan warung aktif + ubah peran. Pembuatan akun dengan
        // kata sandi manual dihentikan; anggota baru masuk lewat undangan UID.
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::put('/users/{keanggotaan}/peran', [UserController::class, 'ubahPeran'])
            ->name('users.peran');

        // ---------- Master data: kategori, satuan, kategori keuangan ----------
        // Laman gabungan Data Warung (satu tombol sidebar ke 7 laman master).
        Route::get('/master/data-warung', [MasterDataController::class, 'dataWarung'])->name('master.data-warung');

        Route::get('/master/kategori', [MasterDataController::class, 'kategori'])->name('master.kategori');
        Route::post('/master/kategori', [MasterDataController::class, 'simpanKategori'])->name('master.kategori.simpan');
        Route::put('/master/kategori/{kategori}', [MasterDataController::class, 'ubahKategori'])->name('master.kategori.ubah');
        Route::delete('/master/kategori/{kategori}', [MasterDataController::class, 'hapusKategori'])->name('master.kategori.hapus');

        // ---------- Satuan dipecah dua laman ----------
        // Satuan Jual = satuan kemasan (karung, dus, renceng) yang dipakai
        // saat menjual. Satuan Beli = satuan dasar (pcs, kg, liter).
        Route::get('/master/satuan-jual', [MasterDataController::class, 'satuanJual'])->name('master.satuan-jual');
        Route::post('/master/satuan-jual', [MasterDataController::class, 'simpanSatuanJual'])->name('master.satuan-jual.simpan');
        Route::put('/master/satuan-jual/{id}', [MasterDataController::class, 'ubahSatuanJual'])->name('master.satuan-jual.ubah');
        Route::delete('/master/satuan-jual/{id}', [MasterDataController::class, 'hapusSatuanJual'])->name('master.satuan-jual.hapus');

        Route::get('/master/satuan-beli', [MasterDataController::class, 'satuanBeli'])->name('master.satuan-beli');
        Route::post('/master/satuan-beli', [MasterDataController::class, 'simpanSatuanBeli'])->name('master.satuan-beli.simpan');
        Route::put('/master/satuan-beli/{id}', [MasterDataController::class, 'ubahSatuanBeli'])->name('master.satuan-beli.ubah');
        Route::delete('/master/satuan-beli/{id}', [MasterDataController::class, 'hapusSatuanBeli'])->name('master.satuan-beli.hapus');

        // Rute lama tetap hidup supaya tautan lama tidak mati:
        // `/master/satuan` -> redirect 302 ke Satuan Jual.
        Route::get('/master/satuan', fn () => redirect()->route('master.satuan-jual'))->name('master.satuan');
        // Tautan lama satuan kemasan juga ke Satuan Jual.
        Route::get('/master/satuan-kemasan', fn () => redirect()->route('master.satuan-jual'))->name('master.satuan-kemasan');

        // Aksi lama dipertahankan (klien lama/tautan) dan memilih tabel dari
        // input `tipe` seperti sebelumnya. Tidak dipakai UI baru.
        Route::post('/master/satuan', [MasterDataController::class, 'simpanSatuan'])->name('master.satuan.simpan');
        Route::put('/master/satuan/{id}', [MasterDataController::class, 'ubahSatuan'])->name('master.satuan.ubah');
        Route::delete('/master/satuan/{id}', [MasterDataController::class, 'hapusSatuan'])->name('master.satuan.hapus');

        Route::get('/master/kategori-pengeluaran', [MasterDataController::class, 'kategoriPengeluaran'])->name('master.kategori-pengeluaran');
        Route::post('/master/kategori-pengeluaran', [MasterDataController::class, 'simpanKategoriPengeluaran'])->name('master.kategori-pengeluaran.simpan');
        Route::put('/master/kategori-pengeluaran/{kategoriPengeluaran}', [MasterDataController::class, 'ubahKategoriPengeluaran'])->name('master.kategori-pengeluaran.ubah');
        Route::delete('/master/kategori-pengeluaran/{kategoriPengeluaran}', [MasterDataController::class, 'hapusKategoriPengeluaran'])->name('master.kategori-pengeluaran.hapus');

        Route::get('/master/kategori-pemasukan', [MasterDataController::class, 'kategoriPemasukan'])->name('master.kategori-pemasukan');
        Route::post('/master/kategori-pemasukan', [MasterDataController::class, 'simpanKategoriPemasukan'])->name('master.kategori-pemasukan.simpan');
        Route::put('/master/kategori-pemasukan/{kategoriPemasukan}', [MasterDataController::class, 'ubahKategoriPemasukan'])->name('master.kategori-pemasukan.ubah');
        Route::delete('/master/kategori-pemasukan/{kategoriPemasukan}', [MasterDataController::class, 'hapusKategoriPemasukan'])->name('master.kategori-pemasukan.hapus');

        Route::get('/master/metode-bayar', [MasterDataController::class, 'metodeBayar'])->name('master.metode-bayar');
        Route::post('/master/metode-bayar', [MasterDataController::class, 'simpanMetodeBayar'])->name('master.metode-bayar.simpan');
        Route::put('/master/metode-bayar/{metodeBayar}', [MasterDataController::class, 'ubahMetodeBayar'])->name('master.metode-bayar.ubah');
        Route::post('/master/metode-bayar/{metodeBayar}/toggle', [MasterDataController::class, 'toggleMetodeBayar'])->name('master.metode-bayar.toggle');
        Route::delete('/master/metode-bayar/{metodeBayar}', [MasterDataController::class, 'hapusMetodeBayar'])->name('master.metode-bayar.hapus');
    });

    // Detail produk didaftarkan TERAKHIR agar tidak menelan /stok/create
    // maupun /stok/{id}/edit.
    Route::get('/stok/{stok}', [StokController::class, 'show'])->name('stok.show');
});
