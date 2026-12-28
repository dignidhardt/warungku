<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BuatMasterData;
use Tests\TestCase;

/**
 * Test untuk patchfix:latest:
 * - Format rupiah seragam ("Rp 100.000,00").
 * - Master data memakai huruf awal besar.
 * - Hak akses "Gudang".
 * - Halaman detail produk hanya read-only.
 */
class PatchFixTest extends TestCase
{
    use BuatMasterData;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function gudang(): User
    {
        return User::factory()->create(['role' => User::ROLE_GUDANG]);
    }

    private function kasir(): User
    {
        return User::factory()->create(['role' => User::ROLE_KASIR]);
    }

    /* ---------------- Format rupiah ---------------- */

    public function test_format_rupiah_pakai_desimal_selalu(): void
    {
        $this->assertSame('Rp 100.000,00', uang(100000));
        $this->assertSame('Rp 0,00', uang(0));
        $this->assertSame('Rp 1.234,56', uang(1234.56));
        $this->assertSame('Rp 1.250,00', uang(1250));
    }

    public function test_format_rupiah_negatif_pakai_tanda_minus(): void
    {
        $this->assertSame('− Rp 5.000,00', uang(-5000));
    }

    public function test_format_rupiah_konsisten_di_semua_halaman(): void
    {
        $admin = $this->admin();

        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        Stok::create([
            'barcode' => 'BRG-1',
            'nama_produk' => 'Kopi',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 12500,
            'harga_jual' => 15000,
            'stok' => 10,
            'stok_minimal' => 2,
        ]);

        foreach (['transaksi.index', 'transaksi.riwayat', 'stok.index'] as $rute) {
            $html = $this->actingAs($admin)->get(route($rute))->assertOk()->getContent();

            // Tidak boleh ada format lama tanpa desimal.
            $this->assertDoesNotMatchRegularExpression(
                '/Rp\s?[0-9.]+(?![\d.,])/',
                str_replace('Rp 0,00', '', $html),
                "Halaman $rute masih memakai format rupiah lama."
            );
        }
    }

    public function test_harga_produk_tampil_dengan_desimal(): void
    {
        $admin = $this->admin();

        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        Stok::create([
            'barcode' => 'BRG-1',
            'nama_produk' => 'Kopi',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 12500,
            'harga_jual' => 15000,
            'stok' => 10,
            'stok_minimal' => 2,
        ]);

        $this->actingAs($admin)
            ->get(route('stok.index'))
            ->assertOk()
            ->assertSee('Rp 12.500,00', false)
            ->assertSee('Rp 15.000,00', false);
    }

    /* ---------------- Huruf awal besar ---------------- */

    public function test_nama_master_data_dibuat_dengan_huruf_awal_besar(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.kategori.simpan'), [
            'nama' => 'makanan ringan',
        ])->assertRedirect(route('master.kategori'));

        $this->actingAs($admin)->post(route('master.satuan-beli.simpan'), [
            'nama' => 'botol',
        ])->assertRedirect(route('master.satuan-beli'));

        $this->actingAs($admin)->post(route('master.satuan-jual.simpan'), [
            'nama' => 'dus',
        ])->assertRedirect(route('master.satuan-jual'));

        $this->actingAs($admin)->post(route('master.supplier.store'), [
            'nama' => 'toko adi',
        ])->assertRedirect(route('master.supplier'));

        $this->assertSame('Makanan Ringan', Kategori::first()->nama);
        $this->assertSame('Botol', Satuan::where('nama', 'Botol')->first()->nama);
        $this->assertSame('Dus', SatuanKemasan::where('nama', 'Dus')->first()->nama);
        $this->assertSame('Toko Adi', Supplier::first()->nama);
    }

    public function test_nama_master_data_yang_diubah_juga_dibesar_kapital(): void
    {
        $admin = $this->admin();

        $satuan = $this->buatSatuan('pcs');

        $this->actingAs($admin)->put(route('master.satuan-beli.ubah', $satuan->id), [
            'nama' => 'lusin',
        ])->assertRedirect(route('master.satuan-beli'));

        $this->assertSame('Lusin', $satuan->refresh()->nama);
    }

    /* ---------------- Hak akses Gudang ---------------- */

    public function test_gudang_bisa_membuka_stok_pengeluaran_dan_supplier(): void
    {
        $gudang = $this->gudang();

        foreach ([
            'stok.index',
            'master.supplier',
            'master.supplier.create',
            'home',
        ] as $rute) {
            $this->actingAs($gudang)->get(route($rute))->assertOk("Gudang harus bisa membuka $rute");
        }

        $this->actingAs($gudang)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk();
    }

    public function test_tombol_mulai_transaksi_sudah_tidak_ada_di_beranda(): void
    {
        foreach ([$this->gudang(), $this->kasir(), $this->admin()] as $pengguna) {
            $html = $this->actingAs($pengguna)->get(route('home'))->assertOk()->getContent();
            $this->assertStringNotContainsString('Mulai Transaksi', $html);
            preg_match('/<main[^>]*>(.*?)<\/main>/s', $html, $main);
            $this->assertNotEmpty($main, 'Konten utama tidak ditemukan.');
            $this->assertStringNotContainsString('href="'.route('transaksi.index').'"', $main[1]);
        }
    }

    public function test_halaman_login_tidak_memuat_kredensial_akun_contoh(): void
    {
        // Laman masuk pengguna (/masuk) menggantikan laman login staf lama.
        $html = $this->get('/masuk')->assertOk()->getContent();

        $this->assertStringNotContainsString('admin12345', $html);
        $this->assertStringNotContainsString('kasir12345', $html);
        $this->assertStringNotContainsString('Akun contoh', $html);
    }

    public function test_gudang_tidak_bisa_membuka_halaman_admin(): void
    {
        $gudang = $this->gudang();

        // Sejak fix QA final, CRUD produk (create/store/edit/update/destroy)
        // khusus admin, dan Laporan juga admin-only. Gudang tetap boleh
        // Inventaris (baca) serta tambah/sesuaikan stok.
        foreach ([
            'keuangan.index',
            'keuangan.laba-rugi',
            'master.kategori',
            'master.satuan-jual',
            'master.satuan-beli',
            'master.kategori-pengeluaran',
            'master.kategori-pemasukan',
            'stok.create',
        ] as $rute) {
            $this->actingAs($gudang)
                ->get(route($rute))
                ->assertRedirect(route('home'), "Gudang tidak boleh membuka $rute");
        }

        // Gudang boleh membuka Buku Kas, tetapi tombol tambah pemasukan khusus admin.
        $this->actingAs($gudang)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertDontSee('id="tombol-tambah-pemasukan"', false);

        $this->actingAs($gudang)->get('/users')->assertNotFound();
        $this->actingAs($gudang)->get('/master/data-warung')->assertNotFound();
    }

    public function test_gudang_tidak_bisa_mengelola_produk(): void
    {
        // Gudang boleh menambah stok, tapi tidak boleh membuat produk baru
        // lewat request langsung.
        $gudang = $this->gudang();
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('pcs');

        $this->actingAs($gudang)->post(route('stok.store'), [
            'barcode' => 'GUD-1',
            'nama_produk' => 'Tidak Boleh',
            'satuan' => $satuan->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('stok', ['barcode' => 'GUD-1']);
    }

    public function test_gudang_tidak_bisa_membatalkan_transaksi(): void
    {
        $gudang = $this->gudang();

        // Transaksi harus benar-benar ada, kalau tidak jawabannya 404 dan
        // bukan "gudang tidak boleh akses".
        $transaksi = Transaksi::create([
            'user_id' => $gudang->id,
            'nomor_transaksi' => 'TRX-TEST-BATAL',
            'detail_produk' => [],
            'grand_total' => 10000,
            'bayar' => 10000,
            'kembali' => 0,
        ]);

        $this->actingAs($gudang)
            ->post(route('transaksi.batal', $transaksi))
            ->assertRedirect(route('home'));
    }

    public function test_kasir_tidak_bisa_membuka_stok_create(): void
    {
        $kasir = $this->kasir();

        $this->actingAs($kasir)
            ->get(route('stok.create'))
            ->assertRedirect(route('home'));
    }

    public function test_admin_bisa_mengubah_peran_anggota_menjadi_gudang(): void
    {
        // Sejak UI lanjutan: kelola anggota ada di Konfigurasi Warung (guard
        // pengguna), bukan /users. Minimal satu admin: di sini ada admin pelaku
        // sehingga target kasir aman diubah ke gudang.
        $warung = \App\Models\Warung::create([
            'nama' => 'Warung Uji',
            'telepon' => '6281110000001',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

        $admin = \App\Models\Pengguna::create([
            'nama' => 'Admin Uji',
            'telepon' => '6287770000011',
            'email' => null,
            'password' => 'rahasia12345',
        ]);
        \Illuminate\Support\Facades\DB::table('anggota_warung')->insert([
            'pengguna_id' => $admin->getKey(),
            'warung_id' => $warung->getKey(),
            'peran' => \App\Models\AnggotaWarung::PERAN_ADMIN,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pengguna = \App\Models\Pengguna::create([
            'nama' => 'Budi Gudang',
            'telepon' => '6287770000009',
            'email' => null,
            'password' => 'rahasia12345',
        ]);
        $keanggotaan = (int) \Illuminate\Support\Facades\DB::table('anggota_warung')->insertGetId([
            'pengguna_id' => $pengguna->getKey(),
            'warung_id' => $warung->getKey(),
            'peran' => \App\Models\AnggotaWarung::PERAN_KASIR,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.peran', $warung), [
                'keanggotaan' => $keanggotaan,
                'peran' => \App\Models\AnggotaWarung::PERAN_GUDANG,
            ])
            ->assertRedirect(route('warungku.konfigurasi', $warung));

        $this->assertDatabaseHas('anggota_warung', [
            'id' => $keanggotaan,
            'peran' => \App\Models\AnggotaWarung::PERAN_GUDANG,
        ]);
    }

    public function test_form_kelola_anggota_menawarkan_opsi_gudang(): void
    {
        $warung = \App\Models\Warung::create([
            'nama' => 'Warung Uji',
            'telepon' => '6281110000001',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);

        $admin = \App\Models\Pengguna::create([
            'nama' => 'Admin Uji',
            'telepon' => '6287770000012',
            'email' => null,
            'password' => 'rahasia12345',
        ]);
        \Illuminate\Support\Facades\DB::table('anggota_warung')->insert([
            'pengguna_id' => $admin->getKey(),
            'warung_id' => $warung->getKey(),
            'peran' => \App\Models\AnggotaWarung::PERAN_ADMIN,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pengguna = \App\Models\Pengguna::create([
            'nama' => 'Budi Gudang',
            'telepon' => '6287770000010',
            'email' => null,
            'password' => 'rahasia12345',
        ]);
        \Illuminate\Support\Facades\DB::table('anggota_warung')->insert([
            'pengguna_id' => $pengguna->getKey(),
            'warung_id' => $warung->getKey(),
            'peran' => \App\Models\AnggotaWarung::PERAN_GUDANG,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = $this->actingAs($admin, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('value="admin"', $html);
        $this->assertStringContainsString('value="kasir"', $html);
        $this->assertStringContainsString('value="gudang"', $html);
        $this->assertStringContainsString('Gudang', $html);
    }

    public function test_sidebar_gudang_sesuai_hak_akses(): void
    {
        // Gudang: Beranda, Inventaris, Buku Kas, Pemasok. Tidak ada Kasir /
        // Laporan / Tutup Buku. Tautan "Riwayat Stok" dan "Riwayat Pembelian"
        // tidak ada di sidebar (akses lewat tombol di Inventaris), dan master
        // data hanya lewat "Data Warung" (admin). Pemasok TETAP ada karena
        // `master.supplier` memang boleh untuk gudang. Buku Kas memuat tab
        // Pengeluaran (laman Pengeluaran mandiri sudah dihapus); label menu
        // gudang kini "Buku Kas", bukan "Pengeluaran".
        $gudang = $this->gudang();

        $html = $this->actingAs($gudang)->get(route('home'))->assertOk()->getContent();

        // Ambil isi menu sidebar saja.
        $m = preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
        $this->assertNotFalse($m);
        $sidebar = $cocok[0];

        // Label menu berada di baris sendiri setelah tag <a>, jadi
        // diambil dulu supaya tidak ada whitespace di sekitarnya.
        // `&amp;` di-decode supaya label bisa dibandingkan.
        preg_match_all('/<a[^>]*>\s*([^<]+?)\s*<\/a>/s', $sidebar, $m2);
        $menuTersedia = array_map(
            fn ($m) => html_entity_decode(trim($m), ENT_QUOTES, 'UTF-8'),
            $m2[1]
        );

        foreach (['Beranda', 'Inventaris', 'Buku Kas', 'Pemasok'] as $menu) {
            $this->assertContains($menu, $menuTersedia, "Menu {$menu} harus ada untuk Gudang.");
        }

        // Riwayat Stok & Riwayat Pembelian keluar dari sidebar gudang:
        // aksesnya lewat tombol di Inventaris. Pemasok tetap hadir
        // (master.supplier = IsAdminOrGudang).
        $this->assertNotContains('Riwayat Stok', $menuTersedia, 'Riwayat Stok keluar dari sidebar.');
        $this->assertNotContains('Riwayat Pembelian', $menuTersedia, 'Riwayat Pembelian keluar dari sidebar.');

        foreach ([
            'Kasir', 'Riwayat Transaksi', 'Laporan', 'Tutup Buku', 'Keuangan',
            'Anggota', 'Pembelian', 'Supplier', 'Pemasukan',
            'Kategori Pengeluaran', 'Kategori Pemasukan', 'Kategori Produk', 'Satuan',
            'Metode Bayar', 'Produk & Stok', 'Data Warung',
        ] as $menu) {
            $this->assertNotContains($menu, $menuTersedia, "Menu {$menu} tidak boleh ada untuk Gudang.");
        }
    }

    /* ---------------- Detail produk read-only ---------------- */

    public function test_halaman_detail_produk_tidak_punya_form_ubah_stok(): void
    {
        $admin = $this->admin();

        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $produk = Stok::create([
            'barcode' => 'RO-1',
            'nama_produk' => 'Kopi Read Only',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $html = $this->actingAs($admin)->get(route('stok.show', $produk))->assertOk()->getContent();

        // Container yang bisa mengubah stok harus hilang.
        $this->assertStringNotContainsString('Tambah Stok (Barang Datang)', $html);
        $this->assertStringNotContainsString('Penyesuaian Stok', $html);
        $this->assertStringNotContainsString(route('stok.tambah', $produk), $html);
        $this->assertStringNotContainsString(route('stok.sesuaikan', $produk), $html);

        // Tapi halaman edit produk & riwayat stok tetap ada.
        $this->assertStringContainsString('Riwayat Stok', $html);
    }

    /* ---------------- Perbaikan TypeError kategori ---------------- */

    public function test_halaman_edit_produk_tidak_error(): void
    {
        // Relasi kategori TIDAK boleh bernama sama dengan kolom teks
        // `kategori`: kalau sama, Eloquent mengembalikan string dan
        // kodeBarangOtomatis() melempar TypeError.
        $admin = $this->admin();

        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $this->buatSatuan('pcs');

        $produk = Stok::create([
            'barcode' => 'EDIT-1',
            'nama_produk' => 'Kopi Edit',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('stok.edit', $produk))
            ->assertOk()
            ->assertSee('Kopi Edit');
    }
}
