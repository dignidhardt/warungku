<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Pembelian;
use App\Models\Stok;
use App\Models\StokMutasi;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BuatMasterData;
use Tests\TestCase;

class StokTest extends TestCase
{
    use BuatMasterData;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function produk(array $ubah = []): Stok
    {
        // Produk sekarang butuh kategori & supplier dari master data: form
        // produk memakai dropdown, bukan teks bebas. Satuan juga tertaut
        // lewat `satuan_id`; kolom teks `satuan` tetap disimpan sebagai
        // salinan tampilan.
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('pcs');

        return Stok::create(array_merge([
            'barcode' => 'BRG-001',
            'nama_produk' => 'Kopi Sachet',
            'satuan' => 'pcs',
            'satuan_id' => $satuan->id,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 2000,
            'harga_jual' => 3000,
            'stok' => 10,
            'stok_minimal' => 5,
        ], $ubah));
    }

    public function test_daftar_stok_bisa_dibuka_kasir(): void
    {
        $this->produk();
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get(route('stok.index'))
            ->assertOk()
            ->assertSee('Kopi Sachet');
    }

    public function test_admin_bisa_menambah_produk_dan_stok_awal_tercatat(): void
    {
        $admin = $this->admin();

        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $this->actingAs($admin)->post(route('stok.store'), [
            'barcode' => 'BRG-999',
            'nama_produk' => 'Teh Botol',
            'satuan' => $this->buatSatuan('pcs')->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 3000,
            'harga_jual' => 5000,
            'stok' => 7,
            'stok_minimal' => 3,
        ])->assertRedirect(route('stok.index'));

        $produk = Stok::where('barcode', 'BRG-999')->firstOrFail();

        $this->assertSame(7, $produk->stok);

        // Stok awal harus jadi mutasi sekaligus dokumen Pembelian.
        $pembelian = Pembelian::firstOrFail();
        $this->assertSame(Pembelian::SUMBER_STOK_AWAL, $pembelian->sumber);
        $this->assertSame(21000, $pembelian->total);
        $this->assertDatabaseHas('pembelian_items', [
            'pembelian_id' => $pembelian->id,
            'stok_id' => $produk->id,
            'qty' => 7,
            'harga_beli' => 3000,
            'subtotal' => 21000,
        ]);
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 7,
            'stok_sesudah' => 7,
            'keterangan' => 'Pembelian '.$pembelian->nomor_pembelian,
        ]);
    }

    public function test_barcode_ganda_ditolak(): void
    {
        $this->produk(['barcode' => 'SAMA-1']);

        $kategori = $this->buatKategori('Snack');
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'SAMA-1',
            'satuan' => $this->buatSatuan('pcs')->id,
            'nama_produk' => 'Produk Lain',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertSessionHasErrors('barcode');
    }

    public function test_harga_jual_di_bawah_harga_beli_ditolak(): void
    {
        $kategori = $this->buatKategori('Snack');
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'BRG-002',
            'satuan' => $this->buatSatuan('pcs')->id,
            'nama_produk' => 'Rugi',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 5000,
            'harga_jual' => 4000,
            'stok' => 1,
        ])->assertSessionHasErrors('harga_jual');
    }

    public function test_kasir_tidak_bisa_menambah_produk(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $kategori = $this->buatKategori('Snack');
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($kasir)->post(route('stok.store'), [
            'barcode' => 'BRG-003',
            'satuan' => $this->buatSatuan('pcs')->id,
            'nama_produk' => 'Tidak Boleh',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('stok', ['barcode' => 'BRG-003']);
    }

    public function test_edit_produk_tidak_boleh_mengubah_stok_langsung(): void
    {
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($this->admin())->put(route('stok.update', $produk), [
            'barcode' => $produk->barcode,
            'nama_produk' => 'Kopi Sachet Baru',
            'satuan' => $produk->satuan_id,
            'kategori_id' => $produk->kategori_id,
            'supplier_id' => $produk->supplier_id,
            'harga_beli' => 2000,
            'harga_jual' => 3500,
            'stok' => 999,
            'stok_minimal' => 5,
        ])->assertRedirect(route('stok.index'));

        $produk->refresh();

        $this->assertSame('Kopi Sachet Baru', $produk->nama_produk);
        $this->assertSame(10, $produk->stok, 'Stok tidak boleh berubah lewat form produk.');
    }

    public function test_penyesuaian_stok_mencatat_alasan_dan_selisih(): void
    {
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($this->admin())->post(route('stok.sesuaikan', $produk), [
            'stok_baru' => 6,
            'keterangan' => 'Rusak 4 pcs',
        ])->assertRedirect();

        $this->assertSame(6, $produk->refresh()->stok);

        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_PENYESUAIAN,
            'jumlah' => 4,
            'stok_sesudah' => 6,
            'keterangan' => 'Rusak 4 pcs',
        ]);
    }

    public function test_penambahan_stok_menambah_dan_mencatat_mutasi(): void
    {
        $produk = $this->produk(['stok' => 5]);

        $this->actingAs($this->admin())->post(route('stok.tambah', $produk), [
            'jumlah' => 20,
            'harga_beli' => 4000,
            'keterangan' => 'Kiriman supplier',
        ])->assertRedirect();

        $this->assertSame(25, $produk->refresh()->stok);
        $this->assertSame(4000, $produk->harga_beli);

        $pembelian = Pembelian::firstOrFail();
        $this->assertSame(Pembelian::SUMBER_RESTOK, $pembelian->sumber);
        $this->assertSame('Kiriman supplier', $pembelian->keterangan);
        $this->assertSame(80000, $pembelian->total);
        $this->assertDatabaseHas('pembelian_items', [
            'pembelian_id' => $pembelian->id,
            'stok_id' => $produk->id,
            'qty' => 20,
            'harga_beli' => 4000,
            'subtotal' => 80000,
        ]);

        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 20,
            'stok_sesudah' => 25,
            'keterangan' => 'Pembelian '.$pembelian->nomor_pembelian,
        ]);
    }

    public function test_status_stok_menipis_dan_habis_dihitung_benar(): void
    {
        $this->produk(['barcode' => 'A', 'stok' => 10, 'stok_minimal' => 5]);
        $this->produk(['barcode' => 'B', 'stok' => 3, 'stok_minimal' => 5]);
        $this->produk(['barcode' => 'C', 'stok' => 0, 'stok_minimal' => 5]);

        $this->assertSame('aman', Stok::where('barcode', 'A')->first()->status_stok);
        $this->assertSame('menipis', Stok::where('barcode', 'B')->first()->status_stok);
        $this->assertSame('habis', Stok::where('barcode', 'C')->first()->status_stok);
    }

    public function test_pencarian_produk_menyaring_hasil(): void
    {
        $this->produk(['barcode' => 'X1', 'nama_produk' => 'Kopi Sachet']);
        $this->produk(['barcode' => 'X2', 'nama_produk' => 'Sabun Mandi']);

        $this->actingAs($this->admin())
            ->get(route('stok.index', ['cari' => 'Kopi']))
            ->assertOk()
            ->assertSee('Kopi Sachet')
            ->assertViewHas('produk', fn ($produk) => $produk->total() === 1);
    }

    public function test_halaman_stok_menampilkan_riwayat_stok_masuk_dan_keluar(): void
    {
        $produk = $this->produk(['stok' => 10]);

        StokMutasi::create([
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 10,
            'stok_sesudah' => 10,
            'keterangan' => 'Stok awal produk',
        ]);

        StokMutasi::create([
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_KELUAR,
            'jumlah' => 3,
            'stok_sesudah' => 7,
            'keterangan' => 'Penjualan TRX-1',
        ]);

        $html = $this->actingAs($this->admin())->get(route('stok.riwayat'))->assertOk()->getContent();

        // Riwayat stok pindah ke laman sendiri.
        $this->assertStringContainsString('>Riwayat Stok<', $html);

        // Kedua jenis mutasi harus muncul di riwayat.
        $this->assertStringContainsString('Masuk', $html);
        $this->assertStringContainsString('Keluar', $html);
        $this->assertStringContainsString('Penjualan TRX-1', $html);
    }

    public function test_riwayat_stok_kosong_tetap_merender_tanpa_error(): void
    {
        $this->produk();

        $this->actingAs($this->admin())
            ->get(route('stok.riwayat'))
            ->assertOk()
            ->assertSee('Riwayat Stok');
    }

    public function test_paginasi_produk_dan_riwayat_stok_terpisah(): void
    {
        // Dua tabel di satu halaman harus punya parameter paginasi sendiri.
        // Kalau tidak, menggulir riwayat stok akan menggeser halaman daftar
        // produk.
        $this->produk();

        $response = $this->actingAs($this->admin())->get(route('stok.index'))->assertOk();

        $response->assertViewHas('produk', function ($produk) {
            return $produk->getPageName() === 'pageProduk';
        });

        $response = $this->actingAs($this->admin())->get(route('stok.riwayat'))->assertOk();

        $response->assertViewHas('mutasis', function ($mutasis) {
            return $mutasis->getPageName() === 'pageMutasi';
        });
    }

    public function test_filter_produk_tetap_berlaku_saat_riwayat_stok_dibuka(): void
    {
        $apel = $this->produk(['barcode' => 'F-1', 'nama_produk' => 'Apel']);
        $sabon = $this->produk(['barcode' => 'F-2', 'nama_produk' => 'Sabun']);

        $this->actingAs($this->admin())
            ->get(route('stok.index', ['cari' => 'Apel']))
            ->assertOk()
            ->assertSee('Apel')
            ->assertViewHas('produk', fn ($produk) => $produk->total() === 1);
    }

    public function test_kategori_dan_supplier_wajib_diisi(): void
    {
        // Form produk memakai dropdown dari master data: kategori dan
        // supplier wajib dipilih, tidak boleh diisi teks bebas.
        $this->buatSatuan('pcs');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'WAJIB-1',
            'nama_produk' => 'Tanpa Kategori',
            'satuan' => $this->buatSatuan('pcs')->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertSessionHasErrors(['kategori_id', 'supplier_id']);
    }

    public function test_satuan_harus_terdaftar_di_master_data(): void
    {
        // Satuan yang diketik bebas (mis. "kg") ditolak kalau tidak ada
        // di master data Satuan.
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'SAT-1',
            'nama_produk' => 'Satuan Aneh',
            'satuan' => 'gallon',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertSessionHasErrors('satuan');
    }

    public function test_kode_barang_otomatis_dari_kategori(): void
    {
        // Kategori "AAA" -> produk pertama di kategori itu dapat "AAA-001",
        // produk kedua "AAA-002".
        $kategori = Kategori::create(['nama' => 'Minuman Set', 'kode_barang' => 'AAA']);
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $this->assertSame('AAA-001', Stok::kodeBarangOtomatis($kategori));

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'AAA-001',
            'nama_produk' => 'Produk Pertama',
            'satuan' => $this->buatSatuan('pcs')->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertRedirect(route('stok.index'));

        $this->assertSame('AAA-002', Stok::kodeBarangOtomatis($kategori));
    }

    public function test_halaman_tambah_produk_menampilkan_dropdown_dari_master_data(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $html = $this->actingAs($this->admin())->get(route('stok.create'))->assertOk()->getContent();

        // Opsi kategori & supplier harus ada di dalam <select>.
        $this->assertStringContainsString('value="'.$kategori->id.'"', $html);
        $this->assertStringContainsString('value="'.$supplier->id.'"', $html);
        $this->assertStringContainsString('Minuman ('.$kategori->kode_barang, $html);
        $this->assertStringContainsString('Toko Besar ('.$supplier->kode, $html);

        // Input teks kustom tidak boleh ada: kategori & satuan wajib lewat
        // dropdown.
        $this->assertStringNotContainsString('name="kategori"', $html);
        $this->assertStringNotContainsString('list="daftar-kategori"', $html);
    }

    /* ---------------- Satuan berbasis ID (S3) ---------------- */

    public function test_produk_disimpan_dengan_satuan_id_dan_salinan_teks(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('Pcs');
        $kemasan = $this->buatSatuanKemasan('Dus');

        $this->actingAs($admin)->post(route('stok.store'), [
            'barcode' => 'ID-001',
            'nama_produk' => 'Kopi ID',
            'satuan' => $satuan->id,
            'satuan_kemasan' => $kemasan->id,
            'isi_kemasan' => 12,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 0,
            'stok_minimal' => 1,
        ])->assertRedirect(route('stok.index'));

        $produk = Stok::where('barcode', 'ID-001')->firstOrFail();

        // Relasi ID terisi dan salinan teks lama ikut diperbarui.
        $this->assertSame($satuan->id, $produk->satuan_id);
        $this->assertSame($kemasan->id, $produk->satuan_kemisan_id);
        $this->assertSame('Pcs', $produk->satuan);
        $this->assertSame('Dus', $produk->satuan_kemasan);
        $this->assertSame('Pcs', $produk->nama_satuan);
        $this->assertSame('Dus', $produk->nama_satuan_kemasan);
    }

    public function test_form_produk_memakai_id_satuan_dari_master(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('Pcs');
        $kemasan = $this->buatSatuanKemasan('Dus');

        $html = $this->actingAs($this->admin())->get(route('stok.create'))->assertOk()->getContent();

        // Dropdown satuan memakai ID sebagai value, bukan nama.
        $this->assertStringContainsString('name="satuan"', $html);
        $this->assertStringContainsString('<option value="'.$satuan->id.'"', $html);
        $this->assertStringContainsString('<option value="'.$kemasan->id.'"', $html);
    }

    public function test_satuan_relasi_null_jatuh_ke_salinan_teks(): void
    {
        // Satuan dihapus dari master -> satuan_id NULL, tetapi kolom teks
        // lama tetap terbaca sebagai tampilan.
        $produk = $this->produk(['satuan' => 'pcs']);
        $produk->satuanRelasi->delete();
        $produk->refresh();

        $this->assertNull($produk->satuan_id);
        $this->assertSame('pcs', $produk->nama_satuan);
    }

    public function test_kasir_memakai_nama_satuan_dari_relasi(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('Pcs');
        $kemasan = $this->buatSatuanKemasan('Dus');

        Stok::create([
            'barcode' => 'KSR-1',
            'nama_produk' => 'Kopi Kasir',
            // Salinan teks sengaja beda dari nama relasi, untuk membuktikan
            // kasir membaca dari relasi.
            'satuan' => 'teks-lama',
            'satuan_id' => $satuan->id,
            'satuan_kemasan' => 'dus',
            'satuan_kemisan_id' => $kemasan->id,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $this->buatSupplier('Toko Besar')->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertViewHas('daftarProduk', function ($daftar) {
                $baris = collect($daftar)->firstWhere('barcode', 'KSR-1');

                return $baris !== null && $baris['satuan'] === 'Pcs';
            });
    }

    public function test_menghapus_satuan_tidak_menghapus_produk(): void
    {
        $produk = $this->produk();
        $satuan = $produk->satuanRelasi;

        $this->actingAs($this->admin())
            ->delete(route('master.satuan-beli.hapus', $satuan->id))
            ->assertRedirect(route('master.satuan-beli'));

        $produk->refresh();

        // Produk tetap ada, relasinya kosong, salinan teks tetap terbaca.
        $this->assertDatabaseHas('stok', ['id' => $produk->id]);
        $this->assertNull($produk->satuan_id);
        $this->assertSame('pcs', $produk->satuan);
        $this->assertSame('pcs', $produk->nama_satuan);
    }

    /* ---------------- S4: Inventaris dibersihkan ---------------- */

    public function test_inventaris_tidak_lagi_memuat_form_pembelian_pengeluaran_pemasukan(): void
    {
        $this->produk();

        $html = $this->actingAs($this->admin())
            ->get(route('stok.index'))
            ->assertOk()
            ->getContent();

        // Container Pembelian Barang dihapus total dari Inventaris.
        // (Tidak memeriksa route('pembelian.index') karena URL-nya sama
        // dengan sidebar "Riwayat Pembelian".)
        $this->assertStringNotContainsString('Pembelian Barang', $html);
        $this->assertStringNotContainsString('Catat Pembelian Barang', $html);
        $this->assertStringNotContainsString('Simpan Pembelian', $html);
        $this->assertStringNotContainsString('id="tambah-item"', $html);

        // Form pengeluaran & pemasukan pindah ke lamannya masing-masing.
        $this->assertStringNotContainsString('Simpan Pengeluaran', $html);
        $this->assertStringNotContainsString('Simpan Pemasukan', $html);
        $this->assertStringNotContainsString(route('stok.pengeluaran.simpan'), $html);
        $this->assertStringNotContainsString(route('stok.pemasukan.simpan'), $html);
    }

    public function test_inventaris_tetap_menyediakan_stok_tambah_produk_dan_riwayat_stok(): void
    {
        $this->produk();

        $html = $this->actingAs($this->admin())
            ->get(route('stok.index'))
            ->assertOk()
            ->getContent();

        // Stok tetap ada sebagai container utama, tombol tambah produk dan
        // riwayat stok tetap tersedia.
        $this->assertStringContainsString('>Stok<', $html);
        $this->assertStringContainsString('Tambah Produk', $html);
        $this->assertStringContainsString(route('stok.riwayat'), $html);

        // Restok dari Inventaris: tambah & sesuaikan stok.
        $this->assertStringContainsString('btn-restok', $html);
    }

    public function test_gudang_bisa_menambah_dan_menyesuaikan_stok(): void
    {
        // Form Pembelian dihapus dari Inventaris; gudang butuh jalur barang
        // masuk lewat tambah/sesuaikan stok.
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $produk = $this->produk(['stok' => 5]);

        $this->actingAs($gudang)->post(route('stok.tambah', $produk), [
            'jumlah' => 10,
            'harga_beli' => 2000,
            'keterangan' => 'Kiriman supplier',
        ])->assertRedirect();

        $this->assertSame(15, $produk->refresh()->stok);
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 10,
            'stok_sesudah' => 15,
        ]);

        $this->actingAs($gudang)->post(route('stok.sesuaikan', $produk), [
            'stok_baru' => 12,
            'keterangan' => 'Rusak 3 pcs',
        ])->assertRedirect();

        $this->assertSame(12, $produk->refresh()->stok);
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_PENYESUAIAN,
            'jumlah' => 3,
            'stok_sesudah' => 12,
        ]);
    }

    public function test_kasir_tidak_bisa_menambah_atau_menyesuaikan_stok(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['stok' => 5]);

        // Middleware menolak dengan redirect ke beranda (pola yang sama
        // dengan penolakan akses lain di aplikasi ini).
        $this->actingAs($kasir)->post(route('stok.tambah', $produk), [
            'jumlah' => 10,
        ])->assertRedirect(route('home'));

        $this->actingAs($kasir)->post(route('stok.sesuaikan', $produk), [
            'stok_baru' => 1,
            'keterangan' => 'Coba-coba',
        ])->assertRedirect(route('home'));

        $this->assertSame(5, $produk->refresh()->stok);
        $this->assertSame(0, StokMutasi::where('stok_id', $produk->id)->count());
    }

    public function test_gudang_melihat_tombol_restok_di_inventaris(): void
    {
        $this->produk();
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $html = $this->actingAs($gudang)
            ->get(route('stok.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('btn-restok', $html);
        $this->assertStringContainsString(route('stok.tambah', Stok::first()), $html);
        $this->assertStringContainsString(route('stok.sesuaikan', Stok::first()), $html);

        // Gudang tidak boleh melihat/menjalankan CRUD produk (admin-only).
        $this->assertStringNotContainsString(route('stok.create'), $html);
        $this->assertStringNotContainsString(route('stok.edit', Stok::first()), $html);
    }

    public function test_gudang_tidak_bisa_membuat_mengubah_atau_menghapus_produk(): void
    {
        $produk = $this->produk();
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $this->actingAs($gudang)
            ->get(route('stok.create'))
            ->assertRedirect(route('home'));

        $this->actingAs($gudang)
            ->get(route('stok.edit', $produk))
            ->assertRedirect(route('home'));

        $this->actingAs($gudang)
            ->put(route('stok.update', $produk), [
                'barcode' => $produk->barcode,
                'nama_produk' => 'Diubah Gudang',
                'satuan' => $produk->satuan_id,
                'kategori_id' => $produk->kategori_id,
                'supplier_id' => $produk->supplier_id,
                'harga_beli' => 2000,
                'harga_jual' => 3500,
            ])->assertRedirect(route('home'));

        $this->actingAs($gudang)
            ->delete(route('stok.destroy', $produk))
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('stok', [
            'id' => $produk->id,
            'nama_produk' => 'Kopi Sachet',
        ]);
    }

    public function test_inventaris_tidak_menautkan_pengeluaran_dan_pemasukan_di_header(): void
    {
        $this->produk();

        $html = $this->actingAs($this->admin())
            ->get(route('stok.index'))
            ->assertOk()
            ->getContent();

        $pos = strpos($html, 'class="tab-judul-laman"');
        $this->assertNotFalse($pos);
        $akhir = strpos($html, '<h2>Stok</h2>', $pos);
        $this->assertNotFalse($akhir);
        $kepala = substr($html, $pos, $akhir - $pos);

        // Tombol Pengeluaran/Pemasukan sudah pindah ke sidebar, bukan header.
        $this->assertStringNotContainsString('href="'.route('keuangan.buku-kas', ['jenis' => 'pengeluaran']).'"', $kepala);
        $this->assertStringNotContainsString('href="'.route('keuangan.buku-kas', ['jenis' => 'pemasukan']).'"', $kepala);
        $this->assertStringNotContainsString('>Pengeluaran</a>', $kepala);
        $this->assertStringNotContainsString('>Pemasukan</a>', $kepala);
        $this->assertStringContainsString('href="'.route('stok.riwayat').'"', $kepala);
        $this->assertStringContainsString('href="'.route('pembelian.index').'"', $kepala);
        $this->assertStringContainsString('href="'.route('stok.create').'"', $kepala);
    }

    public function test_gudang_tidak_mendapat_tautan_pengeluaran_di_header_inventaris(): void
    {
        $this->produk();
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $html = $this->actingAs($gudang)
            ->get(route('stok.index'))
            ->assertOk()
            ->getContent();

        $pos = strpos($html, 'class="tab-judul-laman"');
        $this->assertNotFalse($pos);
        $akhir = strpos($html, '<h2>Stok</h2>', $pos);
        $this->assertNotFalse($akhir);
        $kepala = substr($html, $pos, $akhir - $pos);

        $this->assertStringNotContainsString('href="'.route('keuangan.buku-kas', ['jenis' => 'pengeluaran']).'"', $kepala);
        $this->assertStringNotContainsString('>Pengeluaran</a>', $kepala);
        $this->assertStringNotContainsString('href="'.route('stok.create').'"', $html);

        // Gudang tetap bisa membuka Pengeluaran lewat sidebar.
        $this->actingAs($gudang)->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))->assertOk();
    }

    public function test_form_produk_satu_input_per_baris_dan_urutan_field(): void
    {
        $this->buatKategori('Minuman');
        $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $html = $this->actingAs($this->admin())->get(route('stok.create'))->assertOk()->getContent();

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $baris = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' baris-form ')]");

        $this->assertSame(10, $baris->length);

        $berdua = 0;
        foreach ($baris as $barisForm) {
            $bidang = $xpath->query("./div[contains(concat(' ', normalize-space(@class), ' '), ' bidang ')]", $barisForm);
            $this->assertContains($bidang->length, [1, 2]);

            if ($bidang->length === 2) {
                $berdua++;
                $this->assertSame(1, $xpath->query('.//*[@id="satuan"]', $barisForm)->length);
                $this->assertSame(1, $xpath->query('.//*[@id="isi_kemasan"]', $barisForm)->length);
            }
        }
        $this->assertSame(1, $berdua);

        $urutan = [
            'id="barcode"', 'id="kategori_id"', 'id="nama_produk"', 'id="supplier_id"',
            'id="harga_jual"', 'id="satuan"', 'id="isi_kemasan"', 'id="satuan_kemasan"',
            'id="harga_beli"', 'id="stok"', 'id="stok_minimal"',
        ];
        $posisi = [];
        foreach ($urutan as $penanda) {
            $posisi[$penanda] = strpos($html, $penanda);
            $this->assertNotFalse($posisi[$penanda], $penanda.' tidak ditemukan');
        }
        for ($i = 1; $i < count($urutan); $i++) {
            $this->assertLessThan(
                $posisi[$urutan[$i]],
                $posisi[$urutan[$i - 1]],
                $urutan[$i - 1].' harus sebelum '.$urutan[$i]
            );
        }
    }

    public function test_form_ubah_produk_memakai_susunan_sama_dengan_stok_saat_ini(): void
    {
        $produk = $this->produk();

        $html = $this->actingAs($this->admin())
            ->get(route('stok.edit', $produk))
            ->assertOk()
            ->getContent();

        $urutan = [
            'id="barcode"', 'id="kategori_id"', 'id="nama_produk"', 'id="supplier_id"',
            'id="harga_jual"', 'id="satuan"', 'id="isi_kemasan"', 'id="satuan_kemasan"',
            'id="harga_beli"', 'Stok Saat Ini', 'id="stok_minimal"',
        ];
        $posisi = [];
        foreach ($urutan as $penanda) {
            $posisi[$penanda] = strpos($html, $penanda);
            $this->assertNotFalse($posisi[$penanda], $penanda.' tidak ditemukan');
        }
        for ($i = 1; $i < count($urutan); $i++) {
            $this->assertLessThan(
                $posisi[$urutan[$i]],
                $posisi[$urutan[$i - 1]],
                $urutan[$i - 1].' harus sebelum '.$urutan[$i]
            );
        }

        $this->assertStringNotContainsString('name="stok"', $html);

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $baris = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' baris-form ')]");

        $this->assertSame(10, $baris->length);

        $berdua = 0;
        foreach ($baris as $barisForm) {
            $bidang = $xpath->query("./div[contains(concat(' ', normalize-space(@class), ' '), ' bidang ')]", $barisForm);
            $this->assertContains($bidang->length, [1, 2]);

            if ($bidang->length === 2) {
                $berdua++;
                $this->assertSame(1, $xpath->query('.//*[@id="satuan"]', $barisForm)->length);
                $this->assertSame(1, $xpath->query('.//*[@id="isi_kemasan"]', $barisForm)->length);
            }
        }
        $this->assertSame(1, $berdua);
    }

    public function test_popup_restok_menyediakan_pilihan_satuan_jual(): void
    {
        // Produk berkemasan: popup restok harus menawarkan satuan jual
        // (karung) supaya konversi "2 karung" bisa dipakai dari UI.
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $pcs = $this->buatSatuan('pcs');
        $karung = $this->buatSatuanKemasan('Karung');

        $produk = Stok::create([
            'barcode' => 'KRM-1',
            'nama_produk' => 'Beras',
            'satuan' => 'pcs',
            'satuan_id' => $pcs->id,
            'satuan_kemasan' => 'Karung',
            'satuan_kemisan_id' => $karung->id,
            'isi_kemasan' => 25,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 10000,
            'harga_jual' => 12000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $this->actingAs($this->admin())
            ->get(route('stok.index'))
            ->assertOk()
            ->assertSee('name="satuan"', false)
            ->assertViewHas('pilihanSatuan', function (array $peta) use ($produk) {
                $daftar = $peta[$produk->id] ?? [];

                return collect($daftar)->pluck('nama')->all() === ['pcs', 'Karung'];
            });
    }

    public function test_konversi_satuan_jual_dari_restok_menambah_stok_dasar(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $pcs = $this->buatSatuan('pcs');
        $karung = $this->buatSatuanKemasan('Karung');

        $produk = Stok::create([
            'barcode' => 'KRM-2',
            'nama_produk' => 'Beras',
            'satuan' => 'pcs',
            'satuan_id' => $pcs->id,
            'satuan_kemasan' => 'Karung',
            'satuan_kemisan_id' => $karung->id,
            'isi_kemasan' => 25,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 10000,
            'harga_jual' => 12000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        // "2 Karung" = 50 satuan dasar.
        $this->actingAs($this->admin())->post(route('stok.tambah', $produk), [
            'jumlah' => 2,
            'satuan' => 'Karung',
            'harga_beli' => 10000,
        ])->assertRedirect();

        $this->assertSame(55, $produk->refresh()->stok);
    }

    public function test_form_pengeluaran_dan_pemasukan_pindah_ke_lamannya(): void
    {
        $admin = $this->admin();
        $this->buatKategoriPengeluaran('Listrik');
        $this->buatKategoriPemasukan('Titipan');

        $pengeluaran = $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Simpan Pengeluaran')
            ->getContent();

        $this->assertStringContainsString(route('stok.pengeluaran.simpan'), $pengeluaran);

        $pemasukan = $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertSee('Simpan Pemasukan')
            ->getContent();

        $this->assertStringContainsString(route('stok.pemasukan.simpan'), $pemasukan);
    }

    public function test_riwayat_stok_tidak_lagi_ada_di_sidebar(): void
    {
        $html = $this->actingAs($this->admin())->get(route('home'))->assertOk()->getContent();

        preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
        $sidebar = $cocok[0] ?? '';

        $this->assertStringNotContainsString('>Riwayat Stok<', $sidebar);
        $this->assertStringNotContainsString(route('stok.riwayat'), $sidebar);
    }

    /* ---------------- Restok tercatat sebagai Pembelian ---------------- */

    public function test_penambahan_stok_tanpa_harga_beli_ditolak(): void
    {
        $produk = $this->produk(['stok' => 5]);

        $this->actingAs($this->admin())->post(route('stok.tambah', $produk), [
            'jumlah' => 10,
        ])->assertSessionHasErrors('harga_beli');

        $this->assertSame(5, $produk->refresh()->stok);
        $this->assertSame(0, Pembelian::count());
    }

    public function test_penambahan_stok_kemasan_menyimpan_harga_per_satuan_dasar(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $pcs = $this->buatSatuan('kg');
        $karung = $this->buatSatuanKemasan('karung');

        $produk = Stok::create([
            'barcode' => 'KRM-HRG',
            'nama_produk' => 'Beras',
            'satuan' => 'kg',
            'satuan_id' => $pcs->id,
            'satuan_kemasan' => 'karung',
            'satuan_kemisan_id' => $karung->id,
            'isi_kemasan' => 25,
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 0,
            'harga_jual' => 12000,
            'stok' => 0,
            'stok_minimal' => 1,
        ]);

        $this->actingAs($this->admin())->post(route('stok.tambah', $produk), [
            'jumlah' => 2,
            'satuan' => 'karung',
            'harga_beli' => 10000,
        ])->assertRedirect();

        $pembelian = Pembelian::firstOrFail();

        $this->assertSame(50, $produk->refresh()->stok);
        $this->assertSame(400, $produk->harga_beli);
        $this->assertSame(20000, $pembelian->total);
        $this->assertDatabaseHas('pembelian_items', [
            'pembelian_id' => $pembelian->id,
            'stok_id' => $produk->id,
            'qty' => 50,
            'harga_beli' => 400,
            'subtotal' => 20000,
        ]);
    }

    public function test_sesuaikan_stok_tidak_membuat_pembelian(): void
    {
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($this->admin())->post(route('stok.sesuaikan', $produk), [
            'stok_baru' => 14,
            'keterangan' => 'Hasil opname',
        ])->assertRedirect();

        $this->assertSame(14, $produk->refresh()->stok);
        $this->assertSame(0, Pembelian::count());
    }

    public function test_tambah_produk_stok_nol_tidak_membuat_pembelian(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'NOL-1',
            'nama_produk' => 'Tanpa Stok Awal',
            'satuan' => $this->buatSatuan('pcs')->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 3000,
            'harga_jual' => 5000,
            'stok' => 0,
        ])->assertRedirect(route('stok.index'));

        $produk = Stok::where('barcode', 'NOL-1')->firstOrFail();
        $this->assertSame(0, $produk->stok);
        $this->assertSame(0, Pembelian::count());
    }

    public function test_hapus_produk_ber_pembelian_ditolak(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $this->actingAs($this->admin())->post(route('stok.store'), [
            'barcode' => 'HPS-1',
            'nama_produk' => 'Punya Pembelian',
            'satuan' => $this->buatSatuan('pcs')->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 3000,
            'harga_jual' => 5000,
            'stok' => 5,
        ])->assertRedirect(route('stok.index'));

        $produk = Stok::where('barcode', 'HPS-1')->firstOrFail();

        $this->actingAs($this->admin())
            ->delete(route('stok.destroy', $produk))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('stok', ['id' => $produk->id]);
    }

    public function test_popup_restok_memuat_harga_beli_dan_tanggal(): void
    {
        $this->produk();

        $this->actingAs($this->admin())
            ->get(route('stok.index'))
            ->assertOk()
            ->assertSee('restok-harga-beli')
            ->assertSee('restok-tanggal')
            ->assertSee('name="harga_beli"', false)
            ->assertSee('data-harga-beli=', false);
    }

    public function test_inventaris_memuat_tombol_riwayat_pembelian(): void
    {
        $this->produk();

        foreach ([$this->admin(), User::factory()->create(['role' => User::ROLE_GUDANG])] as $user) {
            $this->actingAs($user)
                ->get(route('stok.index'))
                ->assertOk()
                ->assertSee(route('pembelian.index'))
                ->assertSee('Riwayat Pembelian');
        }
    }
}
