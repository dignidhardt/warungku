<?php

namespace App\Services;

use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\MetodeBayar;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use App\Models\Warung;

/**
 * Master data bawaan untuk warung baru.
 *
 * Warung yang baru didaftarkan belum punya satuan, kategori keuangan, maupun
 * metode bayar. Tanpa seed ini, form produk tidak punya isi dropdown dan
 * pembayaran QRIS ditolak 422 ("Metode pembayaran QRIS tidak tersedia").
 *
 * Semua baris diberi `warung_id` eksplisit: saat pendaftaran, sesi guard
 * `warung` belum berisi warung baru sehingga hook `MilikWarung` tidak bisa
 * mengisinya. Pencarian juga memakai `withoutGlobalScope('warung')` agar tidak
 * tersaring warung lain yang kebetulan aktif.
 */
class SeedMasterWarung
{
    /**
     * @var list<string>
     */
    private const SATUAN = ['Pcs', 'Buah', 'Paket'];

    /**
     * @var list<string>
     */
    private const SATUAN_KEMASAN = ['Karton', 'Pak'];

    /**
     * Kategori keuangan mengikuti daftar `DatabaseSeeder`.
     *
     * @var list<string>
     */
    private const KATEGORI_PENGELUARAN = [
        'Transportasi',
        'Gaji Karyawan',
        'Sewa Tempat',
        'Perawatan',
        'Perlengkapan Toko',
        'Lainnya',
        'Prive',
    ];

    /**
     * @var list<string>
     */
    private const KATEGORI_PEMASUKAN = ['Penjualan', 'Lainnya', 'Prive'];

    public function untuk(Warung $warung): void
    {
        $warungId = (int) $warung->getKey();

        foreach (self::SATUAN as $nama) {
            Satuan::withoutGlobalScope('warung')->firstOrCreate([
                'warung_id' => $warungId,
                'nama' => $nama,
            ]);
        }

        foreach (self::SATUAN_KEMASAN as $nama) {
            SatuanKemasan::withoutGlobalScope('warung')->firstOrCreate([
                'warung_id' => $warungId,
                'nama' => $nama,
            ]);
        }

        foreach (self::KATEGORI_PENGELUARAN as $nama) {
            KategoriPengeluaran::withoutGlobalScope('warung')->updateOrCreate(
                ['warung_id' => $warungId, 'nama' => $nama],
                ['adalah_prive' => $nama === 'Prive']
            );
        }

        foreach (self::KATEGORI_PEMASUKAN as $nama) {
            KategoriPemasukan::withoutGlobalScope('warung')->firstOrCreate([
                'warung_id' => $warungId,
                'nama' => $nama,
            ]);
        }

        $metode = [
            ['nama' => 'Tunai', 'kode' => 'tunai', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => true, 'is_default' => false],
            ['nama' => 'QRIS (Default)', 'kode' => 'qris', 'tipe' => MetodeBayar::TIPE_QRIS, 'aktif' => true, 'is_default' => true],
            ['nama' => 'Transfer', 'kode' => 'transfer', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => false, 'is_default' => false],
            ['nama' => 'Kartu debit', 'kode' => 'debit', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => false, 'is_default' => false],
        ];

        foreach ($metode as $item) {
            MetodeBayar::withoutGlobalScope('warung')->updateOrCreate(
                ['warung_id' => $warungId, 'kode' => $item['kode']],
                [
                    'nama' => $item['nama'],
                    'tipe' => $item['tipe'],
                    'aktif' => $item['aktif'],
                    'is_default' => $item['is_default'],
                ]
            );
        }
    }
}
