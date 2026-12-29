<?php

namespace Tests\Feature;

use App\Models\Pemasukan;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\TutupBuku;
use App\Models\User;
use App\Services\LaporanService;
use App\Services\ReturService;
use App\Services\TransaksiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BuatMasterData;
use Tests\TestCase;

/**
 * Test fitur keuangan: pembelian, pengeluaran, prive, laba rugi, retur,
 * dan tutup buku.
 *
 * Fokus test ini bukan "halaman bisa dibuka" (itu sudah diuji skrip HTTP),
 * tapi ATURAN BISNISNYA: prive bukan biaya, diskon mengurangi laba, harga
 * pokok memakai harga beli saat transaksi, dan selisih kas wajib ada
 * penjelasannya.
 */
class KeuanganTest extends TestCase
{
    use BuatMasterData;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function kasir(): User
    {
        return User::factory()->create(['role' => User::ROLE_KASIR]);
    }

    private function produk(array $ubah = []): Stok
    {
        // Produk butuh kategori & supplier dari master data (form produk
        // memakai dropdown, bukan teks bebas).
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('pcs');

        return Stok::create(array_merge([
            'barcode' => 'K-001',
            'nama_produk' => 'Kopi Sachet',
            'satuan' => 'pcs',
            'satuan_id' => $satuan->id,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 2000,
            'harga_jual' => 3000,
            'stok' => 20,
            'stok_minimal' => 5,
        ], $ubah));
    }

    /* ---------------- Pembelian ---------------- */

    public function test_pembelian_menambah_stok_dan_memperbarui_harga_beli(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 10, 'harga_beli' => 2000]);

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 5, 'harga_beli' => 2500],
            ],
        ])->assertRedirect();

        $produk->refresh();

        $this->assertSame(15, $produk->stok, 'Stok harus bertambah sesuai jumlah pembelian.');
        $this->assertSame(2500, $produk->harga_beli, 'Harga beli ikut mengikuti harga kulakan terakhir.');
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jumlah' => 5,
            'keterangan' => 'Pembelian '.Pembelian::first()->nomor_pembelian,
        ]);
    }

    public function test_supplier_pembelian_diambil_dari_produk_yang_dibeli(): void
    {
        // Supplier tidak diketik manual lagi: sistem mengambilnya dari
        // produk yang dipilih.
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 5, 'harga_beli' => 2500],
            ],
        ])->assertRedirect();

        $pembelian = Pembelian::firstOrFail();

        $this->assertSame('Toko Besar', $pembelian->supplier);
        $this->assertDatabaseHas('pembelian_items', [
            'pembelian_id' => $pembelian->id,
            'stok_id' => $produk->id,
            'supplier_id' => $produk->supplier_id,
        ]);
    }

    public function test_pembelian_mengubah_qty_ke_satuan_dasar(): void
    {
        $admin = $this->admin();
        // 1 karung = 25 kg. Membeli 2 karung harus menambah 50 kg, bukan 2.
        $satuanKg = $this->buatSatuan('kg');
        $kemasanKarung = $this->buatSatuanKemasan('karung');

        $produk = $this->produk([
            'satuan' => 'kg',
            'satuan_id' => $satuanKg->id,
            'satuan_kemasan' => 'karung',
            'satuan_kemisan_id' => $kemasanKarung->id,
            'isi_kemasan' => 25,
            'stok' => 0,
        ]);

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 2, 'harga_beli' => 10000, 'satuan' => 'karung'],
            ],
        ])->assertRedirect();

        $produk->refresh();

        $this->assertSame(50, $produk->stok, '2 karung x 25 kg harus jadi 50 kg.');
        $this->assertSame(400, $produk->harga_beli, 'Harga beli harus per satuan dasar (10000 / 25).');

        $pembelian = Pembelian::firstOrFail();
        $this->assertSame(20000, $pembelian->total);
        $this->assertDatabaseHas('pembelian_items', [
            'pembelian_id' => $pembelian->id,
            'stok_id' => $produk->id,
            'qty' => 50,
            'harga_beli' => 400,
            'subtotal' => 20000,
        ]);
    }

    public function test_pembatalan_pembelian_menolak_kalau_stok_sudah_terpakai(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 10]);

        // Beli 15 pcs (total stok 25).
        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 15, 'harga_beli' => 2000],
            ],
        ])->assertRedirect();

        $pembelian = Pembelian::first();
        $this->assertSame(25, $produk->refresh()->stok);

        // Lalu terjual 22 pcs, tersisa 3 — lebih sedikit dari jumlah pembelian.
        // Menarik 15 pcs akan membuat stok minus, jadi harus ditolak.
        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 22]], 66000, $admin
        );
        $this->assertSame(3, $produk->refresh()->stok);

        $this->actingAs($admin)->delete(route('pembelian.batal', $pembelian))
            ->assertSessionHas('error');

        $this->assertSame(3, $produk->refresh()->stok, 'Stok tidak boleh ditarik kalau sudah terpakai.');
        $this->assertDatabaseHas('pembelians', ['id' => $pembelian->id]);
    }

    public function test_kasir_tidak_bisa_mencatat_pembelian(): void
    {
        $kasir = $this->kasir();
        $produk = $this->produk();

        $this->actingAs($kasir)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 1, 'harga_beli' => 2000],
            ],
        ])->assertRedirect(route('home'));

        $this->assertDatabaseCount('pembelians', 0);
    }

    /* ---------------- Pengeluaran & prive ---------------- */

    public function test_prive_tercatat_sebagai_prive_bukan_biaya_operasional(): void
    {
        $admin = $this->admin();
        $prive = $this->buatKategoriPengeluaran('Prive', true);

        $this->actingAs($admin)->post(route('stok.pengeluaran.simpan'), [
            'kategori_id' => $prive->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 100000,
        ])->assertRedirect();

        $this->assertDatabaseHas('pengeluarans', [
            'kategori_id' => $prive->id,
            'kategori' => 'Prive',
            'jumlah' => 100000,
        ]);
    }

    public function test_pengeluaran_memakai_kategori_dari_master_data(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik & Air');

        $this->actingAs($admin)->post(route('stok.pengeluaran.simpan'), [
            'kategori_id' => $kategori->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 25000,
        ])->assertRedirect();

        $this->assertDatabaseHas('pengeluarans', [
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik & Air',
        ]);
    }

    public function test_pemasukan_memakai_kategori_dari_master_data(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPemasukan('Penjualan');

        $this->actingAs($admin)->post(route('stok.pemasukan.simpan'), [
            'kategori_id' => $kategori->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 75000,
            'keterangan' => 'Titipan',
        ])->assertRedirect();

        $this->assertDatabaseHas('pemasukans', [
            'kategori_id' => $kategori->id,
            'kategori' => 'Penjualan',
            'jumlah' => 75000,
        ]);
    }

    public function test_gudang_bisa_mencatat_pengeluaran_tapi_tidak_bisa_pemasukan(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $kategori = $this->buatKategoriPengeluaran('Transportasi');

        $this->actingAs($gudang)->post(route('stok.pengeluaran.simpan'), [
            'kategori_id' => $kategori->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 10000,
        ])->assertRedirect();

        $this->assertDatabaseHas('pengeluarans', ['kategori_id' => $kategori->id]);

        // Gudang kini BOLEH membuka tab Pemasukan di Buku Kas, tetapi menu
        // tambah Pemasukan tetap khusus admin.
        $this->actingAs($gudang)->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertDontSee('id="tombol-tambah-pemasukan"', false);
    }

    public function test_prive_tidak_mengurangi_laba_bersih(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        // Penjualan 3 x 3000 = 9000, HPP = 3 x 2000 = 6000, laba kotor 3000.
        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 3]], 9000, $admin
        );

        // Pengeluaran operasional 1000 -> laba bersih 2000.
        $operasional = $this->buatKategoriPengeluaran('Listrik');
        Pengeluaran::create([
            'kategori_id' => $operasional->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->toDateString(),
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);

        $sebelumPrive = app(LaporanService::class)->labaRugi(now()->month, now()->year);
        $this->assertSame(2000, $sebelumPrive['laba_bersih']);

        // Prive 500000: uang keluar, tapi TIDAK boleh jadi biaya usaha.
        $prive = $this->buatKategoriPengeluaran('Prive', true);
        Pengeluaran::create([
            'kategori_id' => $prive->id,
            'kategori' => 'Prive',
            'tanggal' => now()->toDateString(),
            'jumlah' => 500000,
            'user_id' => $admin->id,
        ]);

        $sesudahPrive = app(LaporanService::class)->labaRugi(now()->month, now()->year);

        $this->assertSame(2000, $sesudahPrive['laba_bersih'], 'Prive tidak boleh mengurangi laba.');
        $this->assertSame(500000, $sesudahPrive['prive']);
        $this->assertSame(1000, $sesudahPrive['biaya_operasional']);
    }

    /* ---------------- Diskon ---------------- */

    public function test_diskon_mengurangi_total_dan_laba(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 2]], 5000, $admin, 1000
        );

        $this->assertSame(5000, $trx->grand_total, 'Total = 6000 - diskon 1000.');
        $this->assertSame(1000, $trx->diskon);
        $this->assertSame(0, $trx->kembali);

        // Laba kotor: (3000-2000)*2 = 2000, dikurangi diskon 1000 = 1000.
        $laba = app(LaporanService::class)->labaRugi(now()->month, now()->year);
        $this->assertSame(1000, $laba['laba_kotor']);
    }

    public function test_diskon_tidak_boleh_melebihi_nilai_belanja(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        // Diskon 999999 untuk belanja 3000. Diskon dibatasi nilai belanja,
        // jadi hasilnya diskon 3000 (gratis) dan total 0 — bukan total
        // negatif yang akan membuat laporan omzet rusak.
        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $admin, 999999
        );

        $this->assertSame(3000, $trx->diskon, 'Diskon dibatasi nilai belanja.');
        $this->assertSame(0, $trx->grand_total, 'Total tidak boleh negatif.');
        $this->assertGreaterThanOrEqual(0, $trx->grand_total);
    }

    public function test_pembayaran_non_tunai_tidak_punya_kembalian(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 999999, $admin, 0, Transaksi::METODE_QRIS
        );

        $this->assertSame(3000, $trx->bayar);
        $this->assertSame(0, $trx->kembali);
        $this->assertSame('qris', $trx->metode_bayar);
    }

    /* ---------------- Harga pokok historis ---------------- */

    public function test_harga_pokok_memakai_harga_beli_saat_transaksi(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['harga_beli' => 2000]);

        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 2]], 6000, $admin
        );

        // Harga beli produk naik setelah penjualan. Laporan bulan ini tidak
        // boleh ikut berubah, karena HPP memakai harga yang tersimpan di nota.
        $produk->update(['harga_beli' => 2500]);

        $laba = app(LaporanService::class)->labaRugi(now()->month, now()->year);
        $this->assertSame(4000, $laba['hpp'], 'HPP harus 2 x 2000 (harga saat transaksi).');
        $this->assertSame(2000, $laba['laba_kotor']);
    }

    /* ---------------- Retur ---------------- */

    public function test_retur_mengembalikan_stok_dan_mengurangi_omzet(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 20]);

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 5]], 15000, $admin
        );

        $this->assertSame(15, $produk->refresh()->stok);

        $retur = app(ReturService::class)->simpan(
            $trx, [['id' => $produk->id, 'qty' => 2]], 'Barang rusak', $admin
        );

        $this->assertSame(6000, $retur->total);
        $this->assertSame(17, $produk->refresh()->stok, 'Stok harus kembali 2 pcs.');
        $this->assertSame(6000, $trx->refresh()->dikembalikan);

        $laba = app(LaporanService::class)->labaRugi(now()->month, now()->year);
        $this->assertSame(9000, $laba['omzet_bersih'], 'Omzet bersih = 15000 - 6000.');
    }

    public function test_retur_tidak_boleh_melebihi_yang_dibeli(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 20]);

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 2]], 6000, $admin
        );

        $this->expectException(\RuntimeException::class);

        app(ReturService::class)->simpan(
            $trx, [['id' => $produk->id, 'qty' => 5]], 'Kelebihan', $admin
        );
    }

    public function test_retur_kedua_ditolak_karena_melebihi_sisa(): void
    {
        $admin = $this->admin();
        $produk = $this->produk(['stok' => 20]);

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 3]], 9000, $admin
        );

        $service = app(ReturService::class);
        $service->simpan($trx, [['id' => $produk->id, 'qty' => 2]], 'Rusak', $admin);

        $this->expectException(\RuntimeException::class);
        $service->simpan($trx, [['id' => $produk->id, 'qty' => 2]], 'Rusak lagi', $admin);
    }

    /* ---------------- Tutup buku ---------------- */

    public function test_laman_tutup_buku_bisa_dibuka_kasir(): void
    {
        $kasir = $this->kasir();
        $produk = $this->produk();

        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $kasir
        );

        $this->actingAs($kasir)
            ->get(route('keuangan.tutup-buku'))
            ->assertOk()
            ->assertSee('Tutup Buku')
            ->assertSee('Rincian')
            ->assertSee('Alasan Selisih')
            // Nomor nota hari itu bisa diklik menuju laman struk.
            ->assertSee(Transaksi::firstOrFail()->nomor_transaksi);
    }

    public function test_halaman_tutup_buku_tidak_mengirim_nominal_seharusnya_sebagai_field(): void
    {
        $admin = $this->admin();

        $html = $this->actingAs($admin)
            ->get(route('keuangan.tutup-buku'))
            ->assertOk()
            ->getContent();

        // Nilai "seharusnya" hanya untuk hitung selisih di layar, bukan field
        // form yang ikut terkirim; server menghitung ulang sendiri.
        $this->assertStringNotContainsString('name="kas_seharusnya"', $html);
        $this->assertStringContainsString('data-kas-seharusnya=', $html);
    }

    /**
     * Tutup buku = pekerjaan akhir shift: admin & kasir boleh, gudang tidak.
     */
    public function test_gudang_tidak_bisa_membuka_atau_menyimpan_tutup_buku(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $this->actingAs($gudang)
            ->get(route('keuangan.tutup-buku'))
            ->assertRedirect(route('home'));

        $this->actingAs($gudang)->post(route('keuangan.tutup-buku.simpan'), [
            'tanggal' => now()->toDateString(),
            'kas_fisik' => 0,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseCount('tutup_bukus', 0);
    }

    public function test_tutup_buku_menyimpan_selisih_dengan_alasan_dan_snapshot(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $trx = app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $admin
        );

        $this->actingAs($admin)->post(route('keuangan.tutup-buku.simpan'), [
            'tanggal' => now()->toDateString(),
            'kas_fisik' => 2500,
            'alasan_selisih' => 'Ada kembalian yang salah hitung',
            'catatan' => 'Uang receh habis',
        ])->assertRedirect(route('keuangan.tutup-buku'));

        $tutup = TutupBuku::firstOrFail();

        $this->assertSame(3000, $tutup->kas_seharusnya);
        $this->assertSame(2500, $tutup->kas_fisik);
        $this->assertSame(-500, $tutup->selisih);
        $this->assertSame('Ada kembalian yang salah hitung', $tutup->alasan_selisih);
        $this->assertSame('Uang receh habis', $tutup->catatan);

        // Snapshot rincian kas tersimpan (bukan hanya hasil hitung ulang).
        $this->assertIsArray($tutup->rincian);
        $this->assertSame(3000, $tutup->rincian['penjualan']);

        // Snapshot daftar kode transaksi hari itu: nomor + id untuk tautan struk.
        $this->assertIsArray($tutup->daftar_kode_transaksi);
        $this->assertCount(1, $tutup->daftar_kode_transaksi);
        $this->assertSame($trx->id, $tutup->daftar_kode_transaksi[0]['id']);
        $this->assertSame($trx->nomor_transaksi, $tutup->daftar_kode_transaksi[0]['nomor']);
    }

    public function test_alasan_selisih_wajib_kalau_uang_tidak_cocok(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $admin
        );

        // Tanpa alasan_selisih (catatan saja tidak cukup).
        $this->actingAs($admin)->post(route('keuangan.tutup-buku.simpan'), [
            'tanggal' => now()->toDateString(),
            'kas_fisik' => 2500,
            'catatan' => 'Catatan bebas',
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('tutup_bukus', 0);
    }

    public function test_alasan_selisih_otomatis_kosong_saat_kas_pas(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $admin
        );

        // Kas pas: alasan yang dikirim tetap tidak disimpan karena selisih 0.
        $this->actingAs($admin)->post(route('keuangan.tutup-buku.simpan'), [
            'tanggal' => now()->toDateString(),
            'kas_fisik' => 3000,
            'alasan_selisih' => 'Tidak relevan, seharusnya dikosongkan',
        ])->assertRedirect(route('keuangan.tutup-buku'));

        $tutup = TutupBuku::firstOrFail();

        $this->assertSame(0, $tutup->selisih);
        $this->assertNull($tutup->alasan_selisih, 'Alasan harus kosong saat kas pas.');
        $this->assertNotNull($tutup->rincian);
        $this->assertNotNull($tutup->daftar_kode_transaksi);
    }

    public function test_kas_seharusnya_bisa_negatif_kalau_pengeluaran_melebihi_penjualan(): void
    {
        $admin = $this->admin();

        $kategori = $this->buatKategoriPengeluaran('Listrik');
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->toDateString(),
            'jumlah' => 500000,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('keuangan.tutup-buku.simpan'), [
            'tanggal' => now()->toDateString(),
            'kas_fisik' => 0,
            'alasan_selisih' => 'Belum ada omzet hari ini',
        ])->assertRedirect();

        $this->assertDatabaseHas('tutup_bukus', [
            'tanggal' => now()->toDateString(),
            'kas_seharusnya' => -500000,
        ]);
    }

    /* ---------------- Laman keuangan (tab) ---------------- */

    public function test_halaman_keuangan_menyajikan_tiga_tab_dari_satu_route(): void
    {
        $admin = $this->admin();

        // Sejak UI lanjutan: Ringkasan di keuangan.index; Laba Rugi dan
        // Buku Kas dirender langsung di route kanoniknya (200), bukan ?tab=.
        $this->actingAs($admin)->get(route('keuangan.index'))->assertOk();
        $this->actingAs($admin)->get(route('keuangan.laba-rugi'))->assertOk();
        $this->actingAs($admin)->get(route('keuangan.buku-kas'))->assertOk();
    }

    public function test_query_tab_lama_laba_rugi_dialihkan_ke_route_kanonik(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['bulan' => 3, 'tahun' => 2026, 'tab' => 'laba-rugi']))
            ->assertStatus(302)
            ->assertRedirect(route('keuangan.laba-rugi', ['bulan' => 3, 'tahun' => 2026]));
    }

    public function test_query_tab_lama_buku_kas_dialihkan_ke_route_kanonik(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['bulan' => 3, 'tahun' => 2026, 'tab' => 'buku-kas']))
            ->assertStatus(302)
            ->assertRedirect(route('keuangan.buku-kas', ['bulan' => 3, 'tahun' => 2026]));
    }

    /* ---------------- Buku kas ---------------- */

    public function test_buku_kas_mencatat_semua_arus_uang(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        app(TransaksiService::class)->simpanPenjualan(
            [['id' => $produk->id, 'qty' => 1]], 3000, $admin
        );

        $kategori = $this->buatKategoriPengeluaran('Listrik');
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->toDateString(),
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);

        $baris = app(LaporanService::class)->bukuKas(now()->month, now()->year);

        $this->assertCount(2, $baris);
        $this->assertSame(3000, (int) $baris->sum('masuk'));
        $this->assertSame(1000, (int) $baris->sum('keluar'));
    }

    public function test_semua_buku_kas_memuat_pemasukan_manual_dan_kolom_lengkap(): void
    {
        $admin = $this->admin();
        Pemasukan::create([
            'kategori' => 'Setoran Modal',
            'tanggal' => now()->toDateString(),
            'jumlah' => 75000,
            'keterangan' => 'Modal awal test',
            'user_id' => $admin->id,
        ]);

        $html = $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'semua']))
            ->assertOk()
            ->getContent();

        // Kolom tabel Semua disamakan dengan tab Pemasukan/Pengeluaran.
        foreach (['<th>Tanggal</th>', '<th>No. Transaksi</th>', '<th>Kategori</th>', '<th>Keterangan</th>', '<th class="angka">Jumlah</th>'] as $kolom) {
            $this->assertStringContainsString($kolom, $html);
        }
        $this->assertStringContainsString('Setoran Modal', $html);
        $this->assertStringContainsString('Modal awal test', $html);

        // Modal pemasukan kini dimuat juga di tab Semua (untuk sidebar kanan).
        $this->assertStringContainsString('id="modal-pemasukan"', $html);
        $this->assertStringContainsString('data-buka-modal="pemasukan"', $html);
        $this->assertStringContainsString('data-buka-modal="pengeluaran"', $html);
    }

    public function test_semua_bareng_aksi_sesuai_sumber_baris(): void
    {
        // Tahap 1 penyatuan: renderer tabel satu untuk semua jenis, tetapi
        // aksi tetap sesuai sumber baris — hapus hanya untuk pemasukan/
        // pengeluaran manual, detail untuk pembelian.
        $admin = $this->admin();
        $out = Pemasukan::create([
            'kategori' => 'Setoran Aksi',
            'tanggal' => now()->toDateString(),
            'jumlah' => 41000,
            'keterangan' => 'baris aksi test',
            'user_id' => $admin->id,
        ]);
        $out->forceFill(['nomor_transaksi' => 'PM-AKSI-1'])->save();

        $html = $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'semua']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('PM-AKSI-1', $html);
        $this->assertStringContainsString('data-konfirmasi="Hapus pemasukan Setoran Aksi', $html);
    }

    public function test_sidebar_buku_kas_gudang_hanya_mendapat_tambah_pengeluaran(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $html = $this->actingAs($gudang)
            ->get(route('keuangan.buku-kas', ['jenis' => 'semua']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-buka-modal="pengeluaran"', $html);
        $this->assertStringNotContainsString('data-buka-modal="pemasukan"', $html);
        $this->assertStringContainsString('id="modal-pengeluaran"', $html);
        $this->assertStringNotContainsString('id="modal-pemasukan"', $html);
    }

    public function test_kasir_tidak_bisa_melihat_laba_rugi(): void
    {
        $kasir = $this->kasir();

        $this->actingAs($kasir)->get(route('keuangan.laba-rugi'))->assertRedirect(route('home'));
    }

    /* ---------------- Riwayat: default rentang bulan berjalan ---------------- */

    public function test_pengeluaran_default_rentang_bulan_berjalan(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik');

        // Dua entri di bulan berbeda; default hanya menampilkan rentang
        // bulan berjalan (awal s.d. akhir bulan).
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->startOfMonth()->toDateString(),
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'jumlah' => 2000,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString())
            ->assertViewHas('riwayat', fn ($daftar) => $daftar->total() === 1);
    }

    public function test_pengeluaran_filter_tanggal_harian(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik');

        $bulanLalu = now()->subMonthNoOverflow();

        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->startOfMonth()->toDateString(),
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => $bulanLalu->copy()->startOfMonth()->toDateString(),
            'jumlah' => 2000,
            'user_id' => $admin->id,
        ]);

        // Filter satu tanggal dikirim (fallback lama) -> dari = sampai = tanggal.
        $tanggalFilter = $bulanLalu->copy()->startOfMonth()->toDateString();

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran', 'tanggal' => $tanggalFilter]))
            ->assertOk()
            ->assertViewHas('dariInput', $tanggalFilter)
            ->assertViewHas('sampaiInput', $tanggalFilter)
            ->assertViewHas('riwayat', fn ($daftar) => $daftar->total() === 1);
    }

    public function test_pemasukan_default_menampilkan_semua_entri_dan_filter_tanggal(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPemasukan('Titipan');

        Pemasukan::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Titipan',
            'tanggal' => now()->startOfMonth()->toDateString(),
            'jumlah' => 5000,
            'user_id' => $admin->id,
        ]);
        Pemasukan::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Titipan',
            'tanggal' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'jumlah' => 7000,
            'user_id' => $admin->id,
        ]);

        // Default: hanya entri rentang bulan berjalan.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString())
            ->assertViewHas('pemasukans', fn ($daftar) => $daftar->total() === 1);

        // Filter satu tanggal (fallback lama): dari = sampai = tanggal itu.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'tanggal' => now()->startOfMonth()->toDateString()]))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('pemasukans', fn ($daftar) => $daftar->total() === 1);

        // Rentang lintas bulan menjangkau entri bulan lalu juga.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'dari' => now()->subMonths(2)->startOfMonth()->toDateString(), 'sampai' => now()->toDateString()]))
            ->assertOk()
            ->assertViewHas('pemasukans', fn ($daftar) => $daftar->total() === 2);

        // Preset hari ini.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'rentang' => 'hari-ini']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_pemasukan_dan_pengeluaran_memakai_filter_satu_tanggal(): void
    {
        $admin = $this->admin();

        foreach ([
            route('keuangan.buku-kas', ['jenis' => 'pemasukan']) => 'Simpan Pemasukan',
            route('keuangan.buku-kas', ['jenis' => 'pengeluaran']) => 'Simpan Pengeluaran',
        ] as $url => $label) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('name="tanggal"', false)
                ->assertSee('name="dari"', false)
                ->assertSee('name="sampai"', false)
                ->assertSee('name="rentang"', false)
                ->assertSee('31 Hari')
                ->assertSee('7 Hari')
                ->assertSee('aria-label="Tampilkan"', false)
                ->assertDontSee('name="bulan"', false)
                ->assertDontSee('name="tahun"', false)
                ->assertDontSee('— Semua')
                ->assertSee('data-rupiah-bulat', false)
                ->assertSee('aria-label="'.$label.'"', false);
        }

        $tanggal = now()->toDateString();

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'tanggal' => $tanggal]))
            ->assertOk()
            ->assertViewHas('dariInput', $tanggal)
            ->assertViewHas('sampaiInput', $tanggal)
            ->assertDontSee('Riwayat Pemasukan —');

        // Tanggal tidak valid tidak boleh membuat error; jatuh ke default
        // rentang bulan berjalan.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan', 'tanggal' => '0000-13-45']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString());
    }

    public function test_riwayat_pembelian_default_bulan_berjalan_dan_filter_rentang(): void
    {
        $admin = $this->admin();

        Pembelian::create([
            'nomor_pembelian' => 'PB-BULAN-INI',
            'supplier' => 'Toko Bulan Ini',
            'tanggal' => now()->startOfMonth()->toDateString(),
            'total' => 5000,
            'user_id' => $admin->id,
        ]);
        Pembelian::create([
            'nomor_pembelian' => 'PB-BULAN-LALU',
            'supplier' => 'Toko Bulan Lalu',
            'tanggal' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'total' => 7000,
            'user_id' => $admin->id,
        ]);

        // Default: hanya pembelian bulan berjalan.
        $this->actingAs($admin)
            ->get(route('pembelian.index'))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString())
            ->assertViewHas('pembelians', fn ($daftar) => $daftar->total() === 1)
            ->assertDontSee('Semua');

        // Preset 7-hari: dari = today-7.
        $this->actingAs($admin)
            ->get(route('pembelian.index', ['rentang' => '7-hari']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->subDays(7)->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());

        // Preset 31-hari: dari = today-31.
        $this->actingAs($admin)
            ->get(route('pembelian.index', ['rentang' => '31-hari']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->subDays(31)->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());

        // Dari/sampai eksplisit melintasi bulan menjangkau keduanya.
        $this->actingAs($admin)
            ->get(route('pembelian.index', [
                'dari' => now()->subMonths(2)->startOfMonth()->toDateString(),
                'sampai' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('pembelians', fn ($daftar) => $daftar->total() === 2);
    }

    /* ---------------- Filter rentang tanggal Keuangan ---------------- */

    public function test_keuangan_default_rentang_awal_sampai_akhir_bulan_berjalan(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString());
    }

    public function test_keuangan_memfilter_tabel_berdasarkan_rentang_tanggal(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik');

        // Satu entri di dalam rentang, satu di luar (bulan sebelumnya).
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => '2026-12-10',
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);
        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => '2026-11-15',
            'jumlah' => 7000,
            'user_id' => $admin->id,
        ]);

        // Laman laba rugi: hanya biaya dalam rentang yang terhitung.
        $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', [
                'dari' => '2026-12-01',
                'sampai' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertViewHas('data', fn ($data) => $data['biaya_operasional'] === 1000);

        // Laman buku kas: hanya arus dalam rentang yang muncul. Tiga
        // container statistik lama sudah dihapus dari Buku Kas.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', [
                'dari' => '2026-12-01',
                'sampai' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertDontSee('Uang Masuk')
            ->assertDontSee('Uang Keluar')
            ->assertDontSee('Selisih Saldo')
            ->assertViewHas('baris', fn ($baris) => $baris->count() === 1 && (int) $baris->sum('keluar') === 1000);
    }

    public function test_keuangan_menukar_dari_sampai_bila_terbalik(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index', [
                'dari' => '2026-12-31',
                'sampai' => '2026-12-01',
            ]))
            ->assertOk()
            ->assertViewHas('dariInput', '2026-12-01')
            ->assertViewHas('sampaiInput', '2026-12-31');
    }

    public function test_keuangan_tanggal_tidak_valid_jatuh_ke_default_tanpa_500(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['dari' => 'abcd-13-99', 'sampai' => 'xyz']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString());
    }

    public function test_ringkasan_keuangan_memfilter_kartu_terbaru_dengan_rentang(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik');

        $dalamRentang = Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => '2026-12-10',
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);
        $luarRentang = Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Listrik',
            'tanggal' => '2026-11-15',
            'jumlah' => 7000,
            'user_id' => $admin->id,
        ]);

        Pembelian::create([
            'nomor_pembelian' => 'PB-DALAM',
            'supplier' => 'Toko Dalam',
            'tanggal' => '2026-12-12',
            'total' => 5000,
            'user_id' => $admin->id,
        ]);
        Pembelian::create([
            'nomor_pembelian' => 'PB-LUAR',
            'supplier' => 'Toko Luar',
            'tanggal' => '2026-11-20',
            'total' => 9000,
            'user_id' => $admin->id,
        ]);

        // Ringkasan kini menampilkan empat metrik yang mengikuti filter
        // tanggal (kartu Pengeluaran/Pembelian Terbaru lama sudah dihapus):
        // pengeluaran dalam rentang menekan laba bersih.
        $this->actingAs($admin)
            ->get(route('keuangan.index', [
                'dari' => '2026-12-01',
                'sampai' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertDontSee('Pengeluaran Terbaru')
            ->assertDontSee('Pembelian Terbaru')
            ->assertViewHas('metrik', function (array $metrik) {
                $nilai = array_column($metrik, 'nilai', 'kunci');

                return $nilai['laba_bersih'] === -1000;
            });

        // Rentang bulan lain tidak membawa biaya Desember.
        $this->actingAs($admin)
            ->get(route('keuangan.index', [
                'dari' => '2026-11-01',
                'sampai' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertViewHas('metrik', function (array $metrik) {
                $nilai = array_column($metrik, 'nilai', 'kunci');

                return $nilai['laba_bersih'] === -7000;
            });
    }

    public function test_tautan_tab_dan_buku_kas_membawa_rentang_tanggal(): void
    {
        $admin = $this->admin();

        // Prive > 0 supaya tautan "Lihat di Buku Kas" ikut ter-render.
        $prive = $this->buatKategoriPengeluaran('Prive', true);
        Pengeluaran::create([
            'kategori_id' => $prive->id,
            'kategori' => 'Prive',
            'tanggal' => '2026-12-10',
            'jumlah' => 250000,
            'user_id' => $admin->id,
        ]);

        $dari = '2026-12-01';
        $sampai = '2026-12-31';

        $response = $this->actingAs($admin)
            ->get(route('keuangan.index', ['dari' => $dari, 'sampai' => $sampai]))
            ->assertOk()
            ->assertDontSee('name="periode"', false);

        // Buku Kas adalah laman kanonik tersendiri; tautan ringkasan membawa
        // rentang tanggal. Menu sidebar menaut ke tiap laman kanonik.
        // "Lihat di Buku Kas" dari Ringkasan lama sudah tidak ada; menu
        // sidebar menaut ke tiap laman kanonik.
        $response->assertSee(route('keuangan.laba-rugi'))
            ->assertSee(route('keuangan.buku-kas'));

                // Jenis Buku Kas kini lewat dropdown Filter Jenis (corong) dalam
        // satu form gabungan; rentang tanggal tetap terbawa sebagai field
        // form (dari/sampai), bukan sebagai tautan tab terpisah.
        $respBukuKas = $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['dari' => $dari, 'sampai' => $sampai]));
        $respBukuKas->assertOk()
            ->assertSee('id="tombol-filter-jenis"', false)
            ->assertSee('data-jenis="pemasukan"', false)
            ->assertSee('data-jenis="pengeluaran"', false)
            ->assertSee('data-jenis="semua"', false)
            ->assertSee('name="dari" value="'.$dari.'"', false)
            ->assertSee('name="sampai" value="'.$sampai.'"', false)
            // Label "Cari Transaksi" hanya untuk screen reader, bukan visual:
            // bentuk visualnya (tanpa kelas label-sr) tidak boleh muncul.
            ->assertDontSee('<label for="cari">Cari Transaksi</label>', false)
            ->assertSee('<label for="cari" class="label-sr">Cari Transaksi</label>', false);    }

    public function test_periode_bulanan_lama_tetap_diterima_keuangan(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['periode' => '2026-11', 'tab' => 'buku-kas']))
            ->assertRedirect(route('keuangan.buku-kas', ['periode' => '2026-11']));

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['periode' => '2026-11']))
            ->assertOk()
            ->assertViewHas('dariInput', '2026-11-01')
            ->assertViewHas('sampaiInput', '2026-11-30');
    }

    public function test_rentang_preset_hari_ini(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => 'hari-ini']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_rentang_preset_bulan_ini(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => 'bulan-ini']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_rentang_preset_minggu_ini(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => 'minggu-ini']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_rentang_preset_31_hari(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => '31-hari']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->subDays(31)->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_rentang_preset_7_hari(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => '7-hari']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->subDays(7)->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());
    }

    public function test_rentang_preset_tidak_valid_diabaikan(): void
    {
        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => 'abc', 'dari' => '2026-12-01', 'sampai' => '2026-12-31']))
            ->assertOk()
            ->assertViewHas('dariInput', '2026-12-01')
            ->assertViewHas('sampaiInput', '2026-12-31');

        $this->actingAs($this->admin())
            ->get(route('keuangan.index', ['rentang' => 'abc']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString());
    }

    public function test_form_keuangan_punya_tombol_preset_dan_kontrol_ikon(): void
    {
        $ringkasan = $this->actingAs($this->admin())
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertSee('31 Hari')
            ->assertSee('Bulan ini')
            ->assertSee('Hari ini')
            ->assertSee('Minggu ini')
            ->assertSee('7 Hari')
            ->assertSee('aria-label="Tampilkan"', false)
            ->assertSee('value="bulan-ini"', false)
            ->assertSee('value="hari-ini"', false)
            ->assertSee('value="minggu-ini"', false)
            ->assertSee('value="31-hari"', false)
            ->assertSee('value="7-hari"', false);

        $html = $ringkasan->getContent();
        $this->assertLessThan(strpos($html, 'Bulan ini'), strpos($html, '31 Hari'));
        $this->assertLessThan(strpos($html, 'Hari ini'), strpos($html, 'Bulan ini'));
        $this->assertLessThan(strpos($html, 'Minggu ini'), strpos($html, 'Hari ini'));
        $this->assertLessThan(strpos($html, '7 Hari'), strpos($html, 'Minggu ini'));

        $this->actingAs($this->admin())
            ->get(route('keuangan.laba-rugi'))
            ->assertOk()
            ->assertSee('aria-label="Cetak"', false);

        $this->actingAs($this->admin())
            ->get(route('keuangan.buku-kas'))
            ->assertOk()
            ->assertSee('aria-label="Cetak"', false);
    }

    /* ---------------- Relasi Pembelian / Pengeluaran ---------------- */

    public function test_riwayat_pengeluaran_memuat_baris_pembelian_tanpa_menambah_pengeluaran(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 2, 'harga_beli' => 5000],
            ],
        ])->assertRedirect();

        $pembelian = Pembelian::firstOrFail();
        $sebelum = Pengeluaran::count();

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee($pembelian->nomor_pembelian)
            ->assertSee(route('pembelian.show', $pembelian))
            ->assertSee('Pembelian')
            ->assertSee('Detail')
            ->assertDontSee('Pembelian Barang')
            ->assertDontSee('Buka Riwayat Pembelian')
            ->assertDontSee('Total pembelian');

        $this->assertSame($sebelum, Pengeluaran::count());
    }

    public function test_modal_pemasukan_dan_pengeluaran_tersembunyi_default_dan_punya_tombol_tambah(): void
    {
        $admin = $this->admin();

        // Tombol ＋ di kepala tabel dihapus (29 Des 2026): tambah transaksi
        // kini lewat menu sidebar kanan. Modal tetap tersembunyi default
        // dan menu sidebar membuka modal yang sama.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('id="modal-pengeluaran" hidden', false)
            ->assertSee('data-buka-modal="pengeluaran"', false)
            ->assertDontSee('id="tombol-tambah-pengeluaran"', false)
            ->assertSee('class="tab-judul-laman"', false)
            ->assertDontSee('class="baris-tambah"', false)
            ->assertDontSee('Riwayat Pengeluaran —');

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertSee('id="modal-pemasukan" hidden', false)
            ->assertSee('data-buka-modal="pemasukan"', false)
            ->assertDontSee('id="tombol-tambah-pemasukan"', false)
            ->assertSee('class="tab-judul-laman"', false)
            ->assertDontSee('class="baris-tambah"', false)
            ->assertDontSee('Riwayat Pemasukan —');
    }

    public function test_validasi_gagal_membuka_kembali_popup_dengan_isian_lama(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->followingRedirects()
            ->post(route('stok.pengeluaran.simpan'), [
                'kategori_id' => 999999,
                'tanggal' => now()->toDateString(),
                'jumlah' => 0,
                'keterangan' => 'listrik lama',
            ])
            ->assertOk()
            ->assertSee('id="modal-pengeluaran">', false)
            ->assertDontSee('id="modal-pengeluaran" hidden', false)
            ->assertSee('value="listrik lama"', false);

        $this->actingAs($admin)
            ->from(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->followingRedirects()
            ->post(route('stok.pemasukan.simpan'), [
                'kategori_id' => 999999,
                'tanggal' => now()->toDateString(),
                'jumlah' => 0,
                'keterangan' => 'titipan lama',
            ])
            ->assertOk()
            ->assertSee('id="modal-pemasukan">', false)
            ->assertDontSee('id="modal-pemasukan" hidden', false)
            ->assertSee('value="titipan lama"', false);
    }

    public function test_riwayat_pengeluaran_menggabungkan_pengeluaran_dan_pembelian_terurut_tanggal(): void
    {
        $admin = $this->admin();
        $kategoriListrik = $this->buatKategoriPengeluaran('Listrik');
        $kategoriSewa = $this->buatKategoriPengeluaran('Sewa');

        Pengeluaran::create([
            'kategori_id' => $kategoriListrik->id,
            'kategori' => 'Listrik',
            'tanggal' => now()->startOfMonth()->addDays(4)->toDateString(),
            'jumlah' => 1000,
            'user_id' => $admin->id,
        ]);

        Pembelian::create([
            'nomor_pembelian' => 'PB-GABUNG-1',
            'supplier' => 'Toko Gabung',
            'tanggal' => now()->startOfMonth()->addDays(6)->toDateString(),
            'total' => 5000,
            'user_id' => $admin->id,
        ]);

        Pengeluaran::create([
            'kategori_id' => $kategoriSewa->id,
            'kategori' => 'Sewa',
            'tanggal' => now()->startOfMonth()->addDays(1)->toDateString(),
            'jumlah' => 2000,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertViewHas('riwayat', fn ($daftar) => $daftar->total() === 3)
            ->assertSeeInOrder(['Toko Gabung', 'Listrik', 'Sewa'])
            ->assertSee('PB-GABUNG-1')
            ->assertSee('lencana abu">Pembelian', false);
    }

    public function test_riwayat_pengeluaran_dua_puluh_per_halaman_dengan_paginasi_bernomor(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Listrik');

        for ($i = 0; $i <= 20; $i++) {
            Pengeluaran::create([
                'kategori_id' => $kategori->id,
                'kategori' => 'Listrik',
                'tanggal' => now()->startOfMonth()->addDays($i)->toDateString(),
                'jumlah' => 1000 + $i,
                'user_id' => $admin->id,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertViewHas('riwayat', fn ($daftar) => $daftar->perPage() === 20 && $daftar->count() === 20 && $daftar->total() === 21 && $daftar->lastPage() === 2)
            ->assertSee('class="paginasi"', false)
            ->assertSee('page=2', false);

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran', 'page' => 2]))
            ->assertOk()
            ->assertViewHas('riwayat', fn ($daftar) => $daftar->count() === 1 && $daftar->currentPage() === 2);

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran', 'dari' => '2099-01-01', 'sampai' => '2099-01-31']))
            ->assertOk()
            ->assertDontSee('class="paginasi"', false);
    }

    public function test_nomor_transaksi_hanya_diisi_sistem_dan_tampil_di_kolom(): void
    {
        $admin = $this->admin();
        $kategoriPengeluaran = $this->buatKategoriPengeluaran('Listrik');
        $kategoriPemasukan = $this->buatKategoriPemasukan('Titipan');

        $this->actingAs($admin)
            ->post(route('stok.pengeluaran.simpan'), [
                'kategori_id' => $kategoriPengeluaran->id,
                'tanggal' => now()->toDateString(),
                'jumlah' => 1000,
                'nomor_transaksi' => 'SYS-BOCOR',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('stok.pemasukan.simpan'), [
                'kategori_id' => $kategoriPemasukan->id,
                'tanggal' => now()->toDateString(),
                'jumlah' => 1000,
                'nomor_transaksi' => 'SYS-BOCOR',
            ])
            ->assertRedirect();

        $pengeluaran = Pengeluaran::firstOrFail();
        $pemasukan = Pemasukan::firstOrFail();

        $this->assertSame(null, $pengeluaran->nomor_transaksi);
        $this->assertSame(null, $pemasukan->nomor_transaksi);

        $pengeluaran->forceFill(['nomor_transaksi' => 'SYS-001'])->save();
        $pemasukan->forceFill(['nomor_transaksi' => 'SYS-002'])->save();

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('No. Transaksi')
            ->assertSee('SYS-001');

        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertSee('No. Transaksi')
            ->assertSee('SYS-002');
    }

    public function test_gudang_melihat_tombol_tambah_pengeluaran_dan_tidak_bisa_buka_pemasukan(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        // Menu sidebar kanan Tambah Pengeluaran tampil untuk gudang;
        // tombol ＋ lama tidak ada lagi untuk peran mana pun.
        $this->actingAs($gudang)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('data-buka-modal="pengeluaran"', false)
            ->assertDontSee('id="tombol-tambah-pengeluaran"', false);

        // Tab Pemasukan kini terbuka untuk gudang, tetapi menu tambah
        // Pemasukan tetap khusus admin.
        $this->actingAs($gudang)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertDontSee('data-buka-modal="pemasukan"', false)
            ->assertDontSee('id="tombol-tambah-pemasukan"', false);
    }

    public function test_pembelian_tidak_menambah_biaya_operasional_laba_rugi(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 2, 'harga_beli' => 5000],
            ],
        ])->assertRedirect();

        $hasil = app(LaporanService::class)->labaRugiRentang(now()->startOfDay(), now()->endOfDay());

        $this->assertSame(0, (int) $hasil['biaya_operasional']);
    }

    public function test_pembelian_tidak_dicatat_sebagai_pengeluaran(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 2, 'harga_beli' => 5000],
            ],
        ])->assertRedirect();

        $this->assertSame(0, Pengeluaran::count());
    }
}
