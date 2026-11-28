<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\MetodeBayar;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\BuatMasterData;
use Tests\TestCase;

/**
 * Test master data: kategori, satuan, satuan kemasan, supplier.
 *
 * Semua hanya boleh diakses admin. Kasir yang tries harus dikembalikan
 * ke beranda, bukan diberi akses setengah-setengah.
 */
class MasterDataTest extends TestCase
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

    /* ---------------- Akses ---------------- */

    public function test_kasir_tidak_bisa_membuka_halaman_master_data(): void
    {
        $kasir = $this->kasir();

        foreach ([
            'master.kategori',
            'master.satuan',
            'master.satuan-kemasan',
            'master.supplier',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
        ] as $rute) {
            $this->actingAs($kasir)
                ->get(route($rute))
                ->assertRedirect(route('home'));
        }
    }

    public function test_admin_bisa_membuka_semua_halaman_master_data(): void
    {
        $admin = $this->admin();

        foreach ([
            'master.kategori',
            'master.satuan',
            'master.supplier',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
        ] as $rute) {
            $this->actingAs($admin)->get(route($rute))->assertOk();
        }

        // Rute lama satuan kemasan tetap hidup sebagai redirect 302.
        $this->actingAs($admin)
            ->get(route('master.satuan-kemasan'))
            ->assertStatus(302)
            ->assertRedirect(route('master.satuan'));
    }

    /* ---------------- Kategori ---------------- */

    public function test_admin_bisa_menambah_kategori_dengan_kode_barang(): void
    {
        $this->actingAs($this->admin())->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'AAA',
        ])->assertRedirect(route('master.kategori'));

        $this->assertDatabaseHas('kategoris', [
            'nama' => 'Sembako',
            'kode_barang' => 'AAA',
        ]);
    }

    public function test_kode_barang_kategori_dibuat_otomatis_kosong(): void
    {
        $this->actingAs($this->admin())->post(route('master.kategori.simpan'), [
            'nama' => 'Minuman',
        ])->assertRedirect(route('master.kategori'));

        // "Minuman" -> 3 huruf pertama "MIN".
        $this->assertDatabaseHas('kategoris', [
            'nama' => 'Minuman',
            'kode_barang' => 'MIN',
        ]);
    }

    public function test_kode_barang_kategori_harus_3_karakter(): void
    {
        $this->actingAs($this->admin())->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'AB',
        ])->assertSessionHasErrors('kode_barang');
    }

    public function test_kode_barang_kategori_ganda_ditolak(): void
    {
        $this->buatKategori('Minuman', 'AAA');

        $this->actingAs($this->admin())->post(route('master.kategori.simpan'), [
            'nama' => 'Lainnya',
            'kode_barang' => 'AAA',
        ])->assertSessionHasErrors('kode_barang');
    }

    public function test_nama_kategori_ganda_ditolak(): void
    {
        $this->buatKategori('Minuman', 'AAA');

        $this->actingAs($this->admin())->post(route('master.kategori.simpan'), [
            'nama' => 'Minuman',
        ])->assertSessionHasErrors('nama');
    }

    /* ---------------- Satuan & Satuan Kemasan ---------------- */

    public function test_admin_bisa_menambah_satuan_dan_satuan_kemasan(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.satuan.simpan'), ['nama' => 'karton'])
            ->assertRedirect(route('master.satuan'));

        $this->actingAs($admin)->post(route('master.satuan.simpan'), [
            'nama' => 'palet',
            'tipe' => 'kemasan',
        ])->assertRedirect(route('master.satuan'));

        $this->assertDatabaseHas('satuans', ['nama' => 'karton']);
        $this->assertDatabaseHas('satuan_kemisans', ['nama' => 'palet']);
    }

    public function test_satuan_ganda_ditolak(): void
    {
        $this->buatSatuan('pcs');

        $this->actingAs($this->admin())->post(route('master.satuan.simpan'), ['nama' => 'pcs'])
            ->assertSessionHasErrors('nama');
    }

    /* ---------------- Kategori keuangan ---------------- */

    public function test_admin_bisa_mengelola_kategori_pengeluaran_dan_flag_prive(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.kategori-pengeluaran.simpan'), [
            'nama' => 'prive',
            'adalah_prive' => '1',
        ])->assertRedirect(route('master.kategori-pengeluaran'));

        $this->assertDatabaseHas('kategori_pengeluarans', [
            'nama' => 'Prive',
            'adalah_prive' => true,
        ]);
    }

    public function test_admin_bisa_mengelola_kategori_pemasukan(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.kategori-pemasukan.simpan'), [
            'nama' => 'penjualan',
        ])->assertRedirect(route('master.kategori-pemasukan'));

        $this->assertDatabaseHas('kategori_pemasukans', ['nama' => 'Penjualan']);
    }

    public function test_menghapus_kategori_pengeluaran_tidak_menghapus_pengeluaran(): void
    {
        $admin = $this->admin();
        $kategori = $this->buatKategoriPengeluaran('Transportasi');

        $pengeluaran = \App\Models\Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => 'Transportasi',
            'tanggal' => now()->toDateString(),
            'jumlah' => 10000,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('master.kategori-pengeluaran.hapus', $kategori))
            ->assertRedirect(route('master.kategori-pengeluaran'));

        $this->assertDatabaseHas('pengeluarans', [
            'id' => $pengeluaran->id,
            'kategori' => 'Transportasi',
        ]);
        $this->assertNull($pengeluaran->refresh()->kategori_id);
    }

    /* ---------------- Supplier ---------------- */

    public function test_admin_bisa_menambah_supplier_dengan_kode_otomatis(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Sembako Jaya',
            'telepon' => '0812-3456-7890',
            'alamat' => 'Pasar Induk Blok C',
        ])->assertRedirect(route('master.supplier'));

        $this->assertDatabaseHas('suppliers', [
            'nama' => 'Toko Sembako Jaya',
            'kode' => 'SUP-001',
            'telepon' => '0812-3456-7890',
        ]);
    }

    public function test_kode_supplier_otomatis_bertambah(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.supplier.store'), ['nama' => 'Toko A']);
        $this->actingAs($admin)->post(route('master.supplier.store'), ['nama' => 'Toko B']);

        $this->assertDatabaseHas('suppliers', ['nama' => 'Toko A', 'kode' => 'SUP-001']);
        $this->assertDatabaseHas('suppliers', ['nama' => 'Toko B', 'kode' => 'SUP-002']);
    }

    public function test_nama_supplier_ganda_ditolak(): void
    {
        $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())->post(route('master.supplier.store'), ['nama' => 'Toko Besar'])
            ->assertSessionHasErrors('nama');
    }

    public function test_menghapus_supplier_tidak_menghapus_produk(): void
    {
        $supplier = $this->buatSupplier('Toko Besar');

        $kategori = $this->buatKategori('Minuman');
        $this->buatSatuan('pcs');

        $produk = \App\Models\Stok::create([
            'barcode' => 'SUP-1',
            'nama_produk' => 'Kopi',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('master.supplier.hapus', $supplier))
            ->assertRedirect(route('master.supplier'));

        // Produk harus tetap ada, supplier-nya jadi kosong.
        $this->assertDatabaseHas('stok', ['id' => $produk->id]);
        $this->assertNull($produk->refresh()->supplier_id);
    }

    public function test_menghapus_kategori_tidak_menghapus_produk(): void
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $produk = \App\Models\Stok::create([
            'barcode' => 'KAT-1',
            'nama_produk' => 'Kopi',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('master.kategori.hapus', $kategori))
            ->assertRedirect(route('master.kategori'));

        $this->assertDatabaseHas('stok', ['id' => $produk->id]);
        $this->assertNull($produk->refresh()->kategori_id);
    }

    /* ---------------- Metode bayar ---------------- */

    public function test_laman_metode_bayar_menampilkan_kartu_dan_tombol_tambah(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();

        $this->actingAs($admin)
            ->get(route('master.metode-bayar'))
            ->assertOk()
            ->assertSee('Daftar Metode Bayar')
            ->assertSee('Tambah Metode Pembayaran')
            ->assertSee('QRIS (Default)')
            ->assertSee('Tunai');
    }

    public function test_admin_bisa_menambah_metode_bayar_dengan_kode_otomatis(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();

        // Kode tidak dikirim dari UI (field dihapus); dibuat dari nama.
        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'Kartu Debit BCA',
            'tipe' => 'qris',
            'deskripsi' => 'Scan QRIS BCA',
        ])->assertRedirect(route('master.metode-bayar'));

        $this->assertDatabaseHas('metode_bayars', [
            'nama' => 'Kartu Debit Bca',
            'kode' => 'kartu-debit-bca',
            'tipe' => 'qris',
            'aktif' => true,
            'is_default' => false,
        ]);
    }

    public function test_tambah_metode_bayar_mengunggah_gambar_ke_disk_public(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $this->buatMetodeDasar();

        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'Metode Bergambar',
            'tipe' => 'qris',
            'gambar' => UploadedFile::fake()->image('qris.png', 200, 200),
        ])->assertRedirect(route('master.metode-bayar'));

        $metode = MetodeBayar::where('nama', 'Metode Bergambar')->firstOrFail();

        $this->assertNotNull($metode->gambar);
        $this->assertStringStartsWith('metode-bayar/', $metode->gambar);
        Storage::disk('public')->assertExists($metode->gambar);
    }

    public function test_gambar_metode_bayar_harus_gambar_maks_2mb(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $this->buatMetodeDasar();

        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'QRIS Besar',
            'tipe' => 'qris',
            'gambar' => UploadedFile::fake()->image('besar.png')->size(3000),
        ])->assertSessionHasErrors('gambar');

        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'Bukan Gambar',
            'tipe' => 'qris',
            'gambar' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('gambar');
    }

    public function test_nama_metode_bayar_harus_unik(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();

        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'Tunai',
            'tipe' => 'tunai',
        ])->assertSessionHasErrors('nama');
    }

    public function test_toggle_metode_bayar_mengubah_status_aktif(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();
        $metode = MetodeBayar::create([
            'nama' => 'Transfer',
            'kode' => 'transfer',
            'tipe' => 'tunai',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('master.metode-bayar.toggle', $metode))
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertFalse($metode->refresh()->aktif);

        // Nonaktif -> hilang dari daftar metode Kasir.
        $this->assertArrayNotHasKey('transfer', \App\Models\Transaksi::daftarMetode());
    }

    public function test_qris_default_terkunci_tidak_bisa_diubah_dihapus_atau_di_toggle(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();
        $qris = MetodeBayar::where('is_default', true)->firstOrFail();

        $this->actingAs($admin)
            ->put(route('master.metode-bayar.ubah', $qris), ['nama' => 'QRIS Baru'])
            ->assertRedirect(route('master.metode-bayar'));

        $this->actingAs($admin)
            ->post(route('master.metode-bayar.toggle', $qris))
            ->assertRedirect(route('master.metode-bayar'));

        $this->actingAs($admin)
            ->delete(route('master.metode-bayar.hapus', $qris))
            ->assertRedirect(route('master.metode-bayar'));

        $qris->refresh();
        $this->assertSame('QRIS (Default)', $qris->nama);
        $this->assertTrue($qris->aktif);
    }

    public function test_tunai_tidak_bisa_dihapus_tapi_bisa_diedit(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();
        $tunai = MetodeBayar::where('kode', 'tunai')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('master.metode-bayar.hapus', $tunai))
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertDatabaseHas('metode_bayars', ['id' => $tunai->id]);

        $this->actingAs($admin)
            ->put(route('master.metode-bayar.ubah', $tunai), [
                'nama' => 'Tunai Kasir',
                'tipe' => 'tunai',
            ])
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertSame('Tunai Kasir', $tunai->refresh()->nama);
    }

    public function test_metode_custom_bisa_dihapus(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();
        $custom = MetodeBayar::create([
            'nama' => 'QRIS Toko',
            'kode' => 'qris-toko',
            'tipe' => 'qris',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('master.metode-bayar.hapus', $custom))
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertDatabaseMissing('metode_bayars', ['id' => $custom->id]);
    }

    /**
     * Baris dasar yang biasanya disediakan migrasi.
     */
    private function buatMetodeDasar(): void
    {
        MetodeBayar::firstOrCreate(
            ['kode' => 'tunai'],
            ['nama' => 'Tunai', 'tipe' => 'tunai', 'aktif' => true, 'is_default' => false]
        );

        MetodeBayar::firstOrCreate(
            ['kode' => 'qris'],
            ['nama' => 'QRIS (Default)', 'tipe' => 'qris', 'aktif' => true, 'is_default' => true]
        );
    }
}
