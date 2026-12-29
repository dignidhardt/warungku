<?php

namespace App\Providers;

use App\Models\AnggotaWarung;
use App\Models\Notifikasi;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Services\LaporanService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Data top-bar landing (tombol Surat + lonceng) untuk pengguna login
        // guard `pengguna`. Null-safe untuk tamu: semua koleksi/angka kosong.
        // Query di sini (bukan di Blade) supaya view tidak menyentuh DB.
        View::composer('layouts.landing', function ($view) {
            $pengguna = Auth::guard('pengguna')->user();

            if ($pengguna === null) {
                $view->with([
                    'undanganMenunggu' => collect(),
                    'notifikasi' => collect(),
                    'notifikasiBelum' => 0,
                ]);

                return;
            }

            // Undangan PENDING milik pengguna, lengkap nama warung dan nama
            // admin pertama warung itu (pengundang yang ditampilkan).
            $undanganMenunggu = DB::table('anggota_warung as aw')
                ->join('warungs as w', 'w.id', '=', 'aw.warung_id')
                ->where('aw.pengguna_id', $pengguna->getKey())
                ->where('aw.status', AnggotaWarung::STATUS_PENDING)
                ->orderBy('aw.created_at')
                ->get(['aw.warung_id', 'w.nama as warung_nama'])
                ->map(function ($baris) {
                    $admin = DB::table('anggota_warung as ad')
                        ->join('penggunas as p', 'p.id', '=', 'ad.pengguna_id')
                        ->where('ad.warung_id', $baris->warung_id)
                        ->where('ad.peran', AnggotaWarung::PERAN_ADMIN)
                        ->orderBy('ad.id')
                        ->value('p.nama');

                    return (object) [
                        'warung_id' => (int) $baris->warung_id,
                        'warung_nama' => (string) $baris->warung_nama,
                        'pengundang' => $admin !== null ? (string) $admin : null,
                    ];
                });

            $notifikasi = Notifikasi::query()
                ->where('pengguna_id', $pengguna->getKey())
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();

            $notifikasiBelum = Notifikasi::query()
                ->where('pengguna_id', $pengguna->getKey())
                ->belumDibaca()
                ->count();

            $view->with([
                'undanganMenunggu' => $undanganMenunggu,
                'notifikasi' => $notifikasi,
                'notifikasiBelum' => $notifikasiBelum,
            ]);
        });

        // Data sidebar kanan sesuai jenis laman:
        // - realtime: Stok Menipis, Terlaris Bulan Ini, Transaksi Terakhir
        // - kasir: dua tautan aksi (Tutup Buku, Riwayat Transaksi)
        // - inventaris: ringkasan Stok Habis & Stok Menipis
        // - buku-kas: menu tambah pemasukan/pengeluaran (popup existing)
        // - kosong: rail tetap ada tanpa isi (Data Warung & Keuangan lain)
        View::composer('layouts.app', function ($view) {
            $namaRute = (string) (request()->route()?->getName() ?? '');

            $mode = match (true) {
                $namaRute === 'transaksi.index' => 'kasir',
                $namaRute === 'stok.index' => 'inventaris',
                $namaRute === 'keuangan.buku-kas' => 'buku-kas',
                str_starts_with($namaRute, 'keuangan.'),
                str_starts_with($namaRute, 'master.') => 'kosong',
                default => 'realtime',
            };

            $sidebar = ['mode' => $mode];

            if ($mode === 'kasir' || $mode === 'kosong' || $mode === 'buku-kas') {
                $view->with(['sidebarKanan' => $sidebar]);

                return;
            }

            if ($mode === 'inventaris') {
                if (currentWarung() !== null) {
                    $sidebar['stokHabis'] = Stok::where('stok', '<=', 0)->count();
                    $sidebar['stokMenipis'] = Stok::where('stok', '>', 0)
                        ->whereColumn('stok', '<=', 'stok_minimal')
                        ->count();
                } else {
                    $sidebar['stokHabis'] = 0;
                    $sidebar['stokMenipis'] = 0;
                }

                $view->with(['sidebarKanan' => $sidebar]);

                return;
            }

            if (currentWarung() === null) {
                $sidebar += [
                    'stokMenipis' => collect(),
                    'terlarisBulanIni' => collect(),
                    'transaksiTerakhir' => collect(),
                ];

                $view->with(['sidebarKanan' => $sidebar]);

                return;
            }

            $laporan = app(LaporanService::class);

            $sidebar += [
                'stokMenipis' => Stok::whereColumn('stok', '<=', 'stok_minimal')
                    ->orderBy('stok')
                    ->orderBy('nama_produk')
                    ->get(),
                'terlarisBulanIni' => $laporan->produkTerlaris(
                    $laporan->transaksiRentang(
                        now()->startOfMonth()->startOfDay(),
                        Carbon::today()->endOfDay()
                    ),
                    5
                ),
                'transaksiTerakhir' => Transaksi::aktif()->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get(),
            ];

            $view->with(['sidebarKanan' => $sidebar]);
        });

        // Paksa skema https HANYA kalau diminta eksplisit lewat env FORCE_HTTPS.
        //
        // Jangan kunci ke APP_ENV=production: live bisa dilayani lewat http
        // (mis. di belakang reverse proxy yang menerminasi TLS, atau saat
        // diakses lewat IP lokal). Memaksa https di situ membuat semua URL
        // absolut menunjuk ke skema yang tidak dilayani server.
        //
        // Dibaca lewat config(), bukan env(): `env()` mengembalikan null kalau
        // konfigurasi sudah di-cache (`php artisan config:cache`).
        if (filter_var(config('warungku.force_https'), FILTER_VALIDATE_BOOL)) {
            URL::forceScheme('https');
        }
    }
}
