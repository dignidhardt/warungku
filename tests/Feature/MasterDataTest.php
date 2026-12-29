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
            'master.satuan-jual',
            'master.satuan-beli',
            'master.supplier',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
        ] as $rute) {
            $this->actingAs($kasir)
                ->get(route($rute))
                ->assertRedirect(route('home'));
        }

        $this->actingAs($kasir)->get('/master/data-warung')->assertNotFound();
    }

    public function test_admin_bisa_membuka_semua_halaman_master_data(): void
    {
        $admin = $this->admin();

        foreach ([
            'master.kategori',
            'master.satuan-jual',
            'master.satuan-beli',
            'master.supplier',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
        ] as $rute) {
            $this->actingAs($admin)->get(route($rute))->assertOk();
        }

        $this->actingAs($admin)->get('/master/data-warung')->assertNotFound();
        $this->actingAs($admin)->get('/users')->assertNotFound();

        // Rute lama tetap hidup sebagai redirect 302 ke Satuan Jual.
        $this->actingAs($admin)
            ->get(route('master.satuan'))
            ->assertStatus(302)
            ->assertRedirect(route('master.satuan-jual'));

        $this->actingAs($admin)
            ->get(route('master.satuan-kemasan'))
            ->assertStatus(302)
            ->assertRedirect(route('master.satuan-jual'));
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

    /* ---------------- Satuan Jual & Satuan Beli ---------------- */

    public function test_laman_satuan_jual_dan_beli_terpisah_dengan_judul_sendiri(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('master.satuan-jual'))
            ->assertOk()
            ->assertSee('<h2 class="tab-judul-laman">Satuan Jual</h2>', false)
            // Judul tidak dobel: tidak ada <h3> "Daftar …" di dalam container.
            ->assertDontSee('<h3>Daftar Satuan Jual</h3>', false);

        $this->actingAs($admin)
            ->get(route('master.satuan-beli'))
            ->assertOk()
            ->assertSee('<h2 class="tab-judul-laman">Satuan Beli</h2>', false)
            ->assertDontSee('<h3>Daftar Satuan Beli</h3>', false);
    }

    public function test_admin_bisa_menambah_satuan_jual_dan_satuan_beli(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.satuan-beli.simpan'), ['nama' => 'karton'])
            ->assertRedirect(route('master.satuan-beli'));

        $this->actingAs($admin)->post(route('master.satuan-jual.simpan'), ['nama' => 'palet'])
            ->assertRedirect(route('master.satuan-jual'));

        $this->assertDatabaseHas('satuans', ['nama' => 'Karton']);
        $this->assertDatabaseHas('satuan_kemisans', ['nama' => 'Palet']);
    }

    public function test_satuan_ganda_ditolak(): void
    {
        $this->buatSatuan('Karton');

        // Duplikat persis.
        $this->actingAs($this->admin())->post(route('master.satuan-beli.simpan'), ['nama' => 'Karton'])
            ->assertSessionHasErrors('nama');

        // Varian huruf juga duplikat: "karton" dinormalisasi jadi "Karton"
        // sebelum dicek, jadi ditolak dengan 422 yang ramah (bukan 500 dari
        // unique index).
        $this->actingAs($this->admin())->post(route('master.satuan-beli.simpan'), ['nama' => 'karton'])
            ->assertSessionHasErrors('nama');

        $this->assertSame(1, Satuan::count());
    }

    public function test_simpan_satuan_via_ajax_mengembalikan_json(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson(route('master.satuan-beli.simpan'), ['nama' => 'lusin'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('item.nama', 'Lusin');
    }

    public function test_tabel_satuan_memakai_no_edit_minus_dan_tambah_baris(): void
    {
        $this->buatSatuan('pcs');

        $html = $this->actingAs($this->admin())
            ->get(route('master.satuan-beli'))
            ->assertOk()
            ->getContent();

        // Kolom No. (ID), input inline untuk Edit, tombol minus Hapus,
        // tombol (＋) di bawah daftar, dan search bar.
        $this->assertStringContainsString('No.', $html);
        $this->assertStringContainsString('input-inline', $html);
        $this->assertStringContainsString('tombol-minus', $html);
        $this->assertStringContainsString('tambah-baris', $html);
        $this->assertStringContainsString('name="cari"', $html);

        // Kontrol lama harus hilang: tidak ada tombol "Tambah" teks maupun
        // header kolom "Aksi".
        $this->assertStringNotContainsString('>Aksi<', $html);
        $this->assertStringNotContainsString('+ Tambah', $html);
    }

    public function test_aksi_legacy_simpan_satuan_tipe_kemasan_masuk_ke_satuan_jual(): void
    {
        // Aksi lama `master.satuan.simpan` masih dipakai klien lama: `tipe`
        // menentukan tabelnya, dan jawabannya langsung ke laman barunya.
        $this->actingAs($this->admin())
            ->post(route('master.satuan.simpan'), [
                'nama' => 'dus',
                'tipe' => 'kemasan',
            ])
            ->assertRedirect(route('master.satuan-jual'));

        $this->assertDatabaseHas('satuan_kemisans', ['nama' => 'Dus']);
        $this->assertDatabaseMissing('satuans', ['nama' => 'Dus']);
    }

    public function test_ubah_satuan_via_ajax_mengganti_nama(): void
    {
        $satuan = $this->buatSatuan('pcs');

        $this->actingAs($this->admin())
            ->putJson(route('master.satuan-beli.ubah', $satuan->id), ['nama' => 'buah'])
            ->assertOk()
            ->assertJsonPath('item.nama', 'Buah');

        $this->assertSame('Buah', $satuan->refresh()->nama);
    }

    public function test_hapus_satuan_via_ajax_tanpa_konfirmasi(): void
    {
        $satuan = $this->buatSatuan('pcs');

        $this->actingAs($this->admin())
            ->deleteJson(route('master.satuan-beli.hapus', $satuan->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('satuans', ['id' => $satuan->id]);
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

    public function test_kategori_keuangan_memakai_kontrol_tabel_inline(): void
    {
        $this->buatKategoriPengeluaran('Transportasi');

        $html = $this->actingAs($this->admin())
            ->get(route('master.kategori-pengeluaran'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('No.', $html);
        $this->assertStringContainsString('input-inline', $html);
        $this->assertStringContainsString('tombol-minus', $html);
        $this->assertStringContainsString('tambah-baris', $html);
        $this->assertStringContainsString('name="cari"', $html);

        $this->assertStringNotContainsString('>Aksi<', $html);
        $this->assertStringNotContainsString('+ Tambah', $html);
    }

    public function test_kategori_keuangan_bisa_ditambah_diubah_dihapus_via_ajax(): void
    {
        $admin = $this->admin();

        $id = $this->actingAs($admin)
            ->postJson(route('master.kategori-pemasukan.simpan'), ['nama' => 'modal'])
            ->assertOk()
            ->assertJsonPath('item.nama', 'Modal')
            ->json('item.id');

        $this->actingAs($admin)
            ->putJson(route('master.kategori-pemasukan.ubah', $id), ['nama' => 'modal awal'])
            ->assertOk()
            ->assertJsonPath('item.nama', 'Modal Awal');

        $this->actingAs($admin)
            ->deleteJson(route('master.kategori-pemasukan.hapus', $id))
            ->assertOk();

        $this->assertDatabaseMissing('kategori_pemasukans', ['id' => $id]);
    }

    public function test_kategori_pengeluaran_prive_ditandai_di_tabel(): void
    {
        $this->buatKategoriPengeluaran('Prive', true);

        $html = $this->actingAs($this->admin())
            ->get(route('master.kategori-pengeluaran'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Prive', $html);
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

    public function test_supplier_email_gmail_disimpan(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Gmail',
            'email' => 'tokogmail@gmail.com',
        ])->assertRedirect(route('master.supplier'));

        $this->assertDatabaseHas('suppliers', [
            'nama' => 'Toko Gmail',
            'email' => 'tokogmail@gmail.com',
        ]);
    }

    public function test_supplier_email_selain_gmail_ditolak(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Yahoo',
            'email' => 'toko@yahoo.com',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('suppliers', ['nama' => 'Toko Yahoo']);
    }

    public function test_supplier_email_format_salah_ditolak(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Rusak',
            'email' => 'bukan-email',
        ])->assertSessionHasErrors('email');
    }

    public function test_supplier_tanpa_email_tetap_boleh(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Tanpa Email',
        ])->assertRedirect(route('master.supplier'));

        $this->assertDatabaseHas('suppliers', [
            'nama' => 'Toko Tanpa Email',
            'email' => null,
        ]);
    }

    public function test_laman_pemasok_menampilkan_kolom_email_dan_tombol_pena(): void
    {
        $this->buatSupplier('Toko Besar');

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        // Email tampil di antara Nama dan Telepon.
        $posNama = strpos($html, '>Nama<');
        $posEmail = strpos($html, '>Email<');
        $posTelepon = strpos($html, '>Telepon<');

        $this->assertNotFalse($posEmail);
        $this->assertTrue($posNama < $posEmail && $posEmail < $posTelepon);

        // Tombol pena per field menggantikan tombol "Ubah" baris.
        $this->assertStringContainsString('tombol-pena', $html);
        $this->assertStringNotContainsString('>Ubah</a>', $html);
    }

    public function test_tabel_pemasok_empat_kolom_dan_detail_di_popup(): void
    {
        $supplier = $this->buatSupplier('Toko Panjang');
        $supplier->update([
            'email' => 'tokopanjang@gmail.com',
            'telepon' => '081234567890',
            'alamat' => 'SMPIT Assyifa Boarding School Jalancagak 2 Kumpay, Subang Regency, West Java, Indonesia',
        ]);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        // Tabel luar hanya empat kolom inti.
        preg_match('/<table class="tabel tabel-pemasok">(.*?)<\/table>/s', $html, $cocok);
        $this->assertNotEmpty($cocok, 'Tabel pemasok tidak ditemukan.');
        $tabel = $cocok[1];

        $this->assertStringContainsString('>Kode</th>', $tabel);
        $this->assertStringContainsString('>Nama</th>', $tabel);
        $this->assertStringContainsString('>Produk</th>', $tabel);
        $this->assertStringContainsString('>Aksi</th>', $tabel);
        $this->assertStringNotContainsString('>Email</th>', $tabel);
        $this->assertStringNotContainsString('>Telepon</th>', $tabel);
        $this->assertStringNotContainsString('>Alamat</th>', $tabel);

        // Tombol edit (pena) tidak tampil di tabel luar.
        $this->assertStringNotContainsString('tombol-pena', $tabel);

        // Tombol titik tiga di sisi kanan tombol hapus membuka popup detail.
        $this->assertStringContainsString('data-detail-supplier="'.$supplier->id.'"', $html);
        $this->assertStringContainsString('id="detail-pemasok-'.$supplier->id.'"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);

        // Popup menampilkan semua atribut secara penuh, termasuk alamat panjang.
        $this->assertStringContainsString('tokopanjang@gmail.com', $html);
        $this->assertStringContainsString('0812-3456-7890', $html);
        $this->assertStringContainsString('SMPIT Assyifa Boarding School Jalancagak 2 Kumpay, Subang Regency, West Java, Indonesia', $html);
        $this->assertStringContainsString('>Email</dt>', $html);
        $this->assertStringContainsString('>Telepon</dt>', $html);
        $this->assertStringContainsString('>Alamat</dt>', $html);
    }

    public function test_pesan_sukses_tampil_di_bawah_baris_judul(): void
    {
        $html = $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(route('master.supplier.store'), ['nama' => 'Toko Flash'])
            ->assertOk()
            ->getContent();

        // Pesan sukses master kini SENYAP: tidak ada flash yang ditampilkan
        // di halaman tujuan (redirect polos).
        $this->assertStringContainsString('class="tab-judul-laman"', $html);
        $this->assertStringNotContainsString('pesan sukses', $html);
        $this->assertStringContainsString('class="kontainer-patokan"', $html);
    }

    public function test_pesan_sukses_laman_kategori_di_bawah_baris_judul(): void
    {
        $this->buatKategori('Kategori Flash');

        $html = $this->actingAs($this->admin())
            ->get(route('master.kategori'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('class="tab-judul-laman"', $html);
        $this->assertStringNotContainsString('class="pesan sukses"', $html);

        $resp = $this->actingAs($this->admin())
            ->followingRedirects()
            ->post(route('master.kategori.simpan'), ['nama' => 'Kategori Flash Dua']);

        $resp->assertOk();
        $html = $resp->getContent();
        // Kini senyap: halaman tujuan tidak menampilkan pesan sukses.
        $this->assertStringContainsString('class="tab-judul-laman"', $html);
        $this->assertStringNotContainsString('pesan sukses', $html);
    }

    public function test_edit_per_field_supplier_mengubah_satu_kolom_saja(): void
    {
        $supplier = $this->buatSupplier('Toko Besar');
        $supplier->update(['telepon' => '0812-1111-2222', 'alamat' => 'Pasar Lama']);

        $this->actingAs($this->admin())
            ->putJson(route('master.supplier.field', $supplier), [
                'field' => 'email',
                'value' => 'tokobesar@gmail.com',
            ])
            ->assertOk()
            ->assertJsonPath('value', 'tokobesar@gmail.com');

        $supplier->refresh();
        $this->assertSame('tokobesar@gmail.com', $supplier->email);
        // Kolom lain tidak tersentuh.
        $this->assertSame('0812-1111-2222', $supplier->telepon);
        $this->assertSame('Pasar Lama', $supplier->alamat);
    }

    public function test_edit_per_field_supplier_email_selain_gmail_ditolak(): void
    {
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())
            ->putJson(route('master.supplier.field', $supplier), [
                'field' => 'email',
                'value' => 'toko@yahoo.com',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('value');

        $this->assertNull($supplier->refresh()->email);
    }

    public function test_edit_per_field_nama_supplier_harus_unik(): void
    {
        $this->buatSupplier('Toko A');
        $supplierB = $this->buatSupplier('Toko B');

        $this->actingAs($this->admin())
            ->putJson(route('master.supplier.field', $supplierB), [
                'field' => 'nama',
                'value' => 'Toko A',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('value');

        $this->assertSame('Toko B', $supplierB->refresh()->nama);
    }

    public function test_edit_per_field_menolak_kolom_tidak_dikenal(): void
    {
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())
            ->putJson(route('master.supplier.field', $supplier), [
                'field' => 'kode',
                'value' => 'SUP-999',
            ])
            ->assertStatus(422);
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
            // Satu judul saja (tab); <h3> "Daftar Metode Bayar" dihapus.
            ->assertSee('<h2 class="tab-judul-laman">Metode Bayar</h2>', false)
            ->assertDontSee('<h3>Daftar Metode Bayar</h3>', false)
            // Tombol tambah kini ikon "+" gaya tombol-tambah-baris (sama
            // seperti sub-laman Data Warung lain); label lengkap di aria-label.
            ->assertSee('id="btn-tambah-metode"', false)
            ->assertSee('class="tombol-tambah-baris"', false)
            ->assertSee('aria-label="Tambah Metode Pembayaran"', false)
            ->assertDontSee('>+ Tambah Metode Pembayaran</button>', false)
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

    /* ---------------- S4: Data Warung ---------------- */

    public function test_menu_data_warung_menautkan_tujuh_laman_master(): void
    {
        $this->actingAs($this->admin())->get('/master/data-warung')->assertNotFound();

        $html = $this->actingAs($this->admin())
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
        $sidebar = $cocok[0] ?? '';
        $this->assertStringContainsString('Data Warung', $sidebar);
        $this->assertMatchesRegularExpression('/<details class="menu-induk"\s*>/', $sidebar);

        preg_match('/<details class="menu-induk"\s*>(.*?)<\/details>/s', $sidebar, $detail);
        $isi = $detail[1] ?? '';
        $harapan = [
            ['label' => 'Kategori Produk', 'rute' => 'master.kategori'],
            ['label' => 'Kategori Pengeluaran', 'rute' => 'master.kategori-pengeluaran'],
            ['label' => 'Kategori Pemasukan', 'rute' => 'master.kategori-pemasukan'],
            ['label' => 'Satuan Jual', 'rute' => 'master.satuan-jual'],
            ['label' => 'Satuan Beli', 'rute' => 'master.satuan-beli'],
            ['label' => 'Metode Bayar', 'rute' => 'master.metode-bayar'],
            ['label' => 'Pemasok', 'rute' => 'master.supplier'],
        ];

        $this->assertSame(7, substr_count($isi, '<a '));
        foreach ($harapan as $item) {
            $this->assertStringContainsString('>'.$item['label'].'</a>', $isi);
            $this->assertStringContainsString('href="'.route($item['rute']).'"', $isi);
        }
    }

    public function test_sidebar_admin_memakai_satu_tombol_data_warung(): void
    {
        $html = $this->actingAs($this->admin())->get(route('home'))->assertOk()->getContent();

        preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
        $sidebar = $cocok[0] ?? '';

        $this->assertStringContainsString('Data Warung', $sidebar);
        $this->assertStringContainsString('<summary', $sidebar);
        $this->assertStringNotContainsString('href="/master/data-warung"', $sidebar);

        // Sub-laman berada di dalam <details> dan tidak tampil sebagai menu datar.
        preg_match('/<details class="menu-induk"\s*>(.*?)<\/details>/s', $sidebar, $detail);
        $this->assertNotEmpty($detail);
        $this->assertStringContainsString('Kategori Produk', $detail[1]);

        // Menu anggota lama sudah pindah ke Konfigurasi Warung.
        $this->assertStringNotContainsString('>Anggota<', $sidebar);
        $this->assertStringNotContainsString('/users', $sidebar);

        // Demikian pula tautan Riwayat Stok keluar dari sidebar.
        $this->assertStringNotContainsString('>Riwayat Stok<', $sidebar);
        $this->assertStringNotContainsString('>Backup<', $sidebar);
        $this->assertStringNotContainsString('/backup', $sidebar);
    }

    public function test_sidebar_data_warung_tidak_menyala_di_halaman_pemasok(): void
    {
        $admin = $this->admin();

        // Label menu yang menyala di sidebar sebuah halaman.
        $menuAktif = function (string $html): array {
            preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
            preg_match_all('/<a[^>]*class="aktif"[^>]*>\s*([^<]+?)\s*<\/a>/s', $cocok[0] ?? '', $m);

            return array_map(
                fn ($label) => html_entity_decode(trim($label), ENT_QUOTES, 'UTF-8'),
                $m[1]
            );
        };

        foreach ([
            'master.supplier' => 'Pemasok',
            'master.kategori' => 'Kategori Produk',
            'master.kategori-pengeluaran' => 'Kategori Pengeluaran',
            'master.kategori-pemasukan' => 'Kategori Pemasukan',
        ] as $rute => $label) {
            $html = $this->actingAs($admin)->get(route($rute))->assertOk()->getContent();
            $aktif = $menuAktif($html);

            // Judul laman (tab) harus teks jadi dari controller, bukan kode
            // Blade mentah yang bocor ke tampilan (bug 'judulLaman' string
            // literal di kategori-keuangan, 29 Des 2026).
            $this->assertStringNotContainsString('{{ $judul }}', $html);
            if (str_starts_with($rute, 'master.kategori')) {
                $labelLaman = $rute === 'master.kategori' ? 'Kategori' : $label;
                $this->assertStringContainsString(
                    '<h2 class="tab-judul-laman">'.$labelLaman.'</h2>',
                    $html
                );
                // Judul tidak dobel di dalam container.
                $this->assertStringNotContainsString('<h3>Daftar ', $html);
            }

            $this->assertSame([$label], $aktif, "Laman $rute harus menyalakan sub-menunya sendiri.");
            $this->assertMatchesRegularExpression('/<details class="menu-induk"\s+open\s*>/', $html, 'Parent Data Warung harus terbuka.');
            $this->assertStringContainsString('aktif-induk', $html);
        }

        $htmlHome = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<details class="menu-induk"\s+open\s*>/', $htmlHome);
        $this->assertStringNotContainsString('aktif-induk', $htmlHome);
    }

    public function test_form_pemasok_memakai_kontainer_patokan_dan_telepon_terformat(): void
    {
        $admin = $this->admin();
        $supplier = $this->buatSupplier('Toko Besar');
        $supplier->update(['telepon' => '081234567890']);

        // Form tambah memakai kontainer patokan.
        $this->actingAs($admin)
            ->get(route('master.supplier.create'))
            ->assertOk()
            ->assertSee('kontainer-patokan', false);

        // Form ubah menampilkan telepon ternormalisasi.
        $this->actingAs($admin)
            ->get(route('master.supplier.edit', $supplier))
            ->assertOk()
            ->assertSee('0812-3456-7890')
            ->assertSee('kontainer-patokan', false);
    }

    public function test_semua_laman_master_memakai_kontainer_patokan(): void
    {
        $admin = $this->admin();

        foreach ([
            'master.kategori',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
            'master.satuan-jual',
            'master.satuan-beli',
            'master.metode-bayar',
            'master.supplier',
        ] as $rute) {
            $html = $this->actingAs($admin)->get(route($rute))->assertOk()->getContent();
            $this->assertStringContainsString('kontainer-patokan', $html, "Laman $rute harus memakai kontainer-patokan.");
        }
    }

    /* ---------------- S4: normalisasi telepon ---------------- */

    public function test_helper_format_telepon_menormalkan_sesuai_pola(): void
    {
        // 13 digit berawalan 62 -> +62-XXX-XXXX-XXXX
        $this->assertSame('+62-812-3456-7890', formatTelepon('6281234567890'));
        $this->assertSame('+62-812-3456-7890', formatTelepon('+62 812-3456-7890'));

        // 12 digit berawalan 0 -> 0XXX-XXXX-XXXX
        $this->assertSame('0812-3456-7890', formatTelepon('081234567890'));
        $this->assertSame('0812-3456-7890', formatTelepon('0812 3456 7890'));

        // Panjang lain: dikembalikan sebagai digit apa adanya.
        $this->assertSame('0812345', formatTelepon('0812-345'));
        $this->assertSame('628123456789012', formatTelepon('+62 8123 4567 89012'));

        // Kosong/null -> string kosong.
        $this->assertSame('', formatTelepon(null));
        $this->assertSame('', formatTelepon('   '));
    }

    public function test_supplier_menyimpan_telepon_ternormalisasi(): void
    {
        $this->actingAs($this->admin())->post(route('master.supplier.store'), [
            'nama' => 'Toko Telepon',
            'telepon' => '0812 3456 7890',
        ])->assertRedirect(route('master.supplier'));

        $this->assertDatabaseHas('suppliers', [
            'nama' => 'Toko Telepon',
            'telepon' => '0812-3456-7890',
        ]);
    }

    public function test_edit_field_telepon_supplier_ternormalisasi(): void
    {
        $supplier = $this->buatSupplier('Toko Besar');

        $this->actingAs($this->admin())
            ->putJson(route('master.supplier.field', $supplier), [
                'field' => 'telepon',
                'value' => '+62 812-3456-7890',
            ])
            ->assertOk()
            ->assertJsonPath('value', '+62-812-3456-7890');

        $this->assertSame('+62-812-3456-7890', $supplier->refresh()->telepon);
    }

    public function test_tabel_pemasok_menampilkan_telepon_ternormalisasi(): void
    {
        $supplier = $this->buatSupplier('Toko Telepon');
        $supplier->update(['telepon' => '081234567890']);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('0812-3456-7890', $html);
    }

    /**
     * Nama pemasok yang mengandung tanda kutip tidak boleh memecah atribut
     * `data-konfirmasi` (XSS atribut). Pesan konfirmasi ditaruh di atribut
     * data, bukan disisipkan mentah ke `onsubmit="confirm('...')"`.
     */
    public function test_nama_pemasok_dengan_kutip_tidak_memecah_atribut_konfirmasi(): void
    {
        $nama = 'Toko "Jaya" <script>alert(1)</script>';

        \App\Models\Supplier::create([
            'nama' => $nama,
            'kode' => \App\Models\Supplier::kodeBerikutnya(),
        ]);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        // Pesan konfirmasi memakai pola data-attribute.
        $this->assertStringContainsString('data-konfirmasi=', $html);
        $this->assertStringContainsString('onsubmit="return confirm(this.dataset.konfirmasi)"', $html);

        // Kutip di dalam nama WAJIB ter-escape sehingga atribut tidak pecah
        // dan tidak ada tag <script> mentah yang lolos.
        $this->assertStringContainsString('&quot;Jaya&quot;', $html);
        $this->assertStringNotContainsString('Toko "Jaya"', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString("confirm('", $html);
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

    public function test_kategori_produk_memakai_tabel_inline_dengan_kode_barang(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('master.kategori'))
            ->assertOk()
            ->assertSee('tabel-inline', false)
            ->assertSee('tambah-baris', false)
            ->assertDontSee('Tambah Kategori');

        $jawab = $this->actingAs($admin)
            ->postJson(route('master.kategori.simpan'), ['nama' => 'Snack', 'kode_barang' => 'SNK'])
            ->assertOk()
            ->assertJsonPath('item.kode_barang', 'SNK');

        $id = $jawab->json('item.id');

        $this->actingAs($admin)
            ->putJson(route('master.kategori.ubah', $id), ['nama' => 'Snack Ringan', 'kode_barang' => 'SNR'])
            ->assertOk()
            ->assertJsonPath('item.kode_barang', 'SNR');

        $this->assertDatabaseHas('kategoris', [
            'id' => $id,
            'nama' => 'Snack Ringan',
            'kode_barang' => 'SNR',
        ]);
    }

    public function test_metode_bayar_memakai_tabel_vertikal(): void
    {
        $admin = $this->admin();
        $this->buatMetodeDasar();

        $this->actingAs($admin)
            ->get(route('master.metode-bayar'))
            ->assertOk()
            ->assertSee('tabel-metode', false)
            ->assertDontSee('grid-metode', false);
    }
}
