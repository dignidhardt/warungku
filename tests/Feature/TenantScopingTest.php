<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\MetodeBayar;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\PembelianItem;
use App\Models\Warung;
use App\Services\PembelianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S3b — scoping data per warung.
 *
 * Yang dijaga:
 * - Dua warung tidak bisa saling melihat data (daftar, find, URL langsung).
 * - Create baru otomatis memakai warung aktif.
 * - User tanpa warung melihat daftar kosong + banner "Tidak terikat warung".
 * - Data legacy (warung_id NULL) tetap terbaca saat belum ada warung aktif,
 *   sehingga test lama tidak ikut rusak.
 */
class TenantScopingTest extends TestCase
{
    use RefreshDatabase;

    private function buatWarung(string $nama, string $telepon): Warung
    {
        return Warung::create([
            'nama' => $nama,
            'telepon' => $telepon,
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
    }

    private function buatUser(Warung $warung, string $username): User
    {
        return User::factory()->admin()->create([
            'username' => $username,
            'warung_id' => $warung->id,
        ]);
    }

    /**
     * Satu set master data + satu produk milik warung tertentu.
     */
    private function buatProduk(Warung $warung, string $kode): Stok
    {
        $kategori = Kategori::create([
            'warung_id' => $warung->id,
            'nama' => 'Kategori '.$kode,
            'kode_barang' => $kode,
        ]);

        $supplier = Supplier::create([
            'warung_id' => $warung->id,
            'nama' => 'Pemasok '.$kode,
            'kode' => 'SUP-'.$kode,
        ]);

        $satuan = Satuan::create([
            'warung_id' => $warung->id,
            'nama' => 'Satuan '.$kode,
        ]);

        return Stok::create([
            'warung_id' => $warung->id,
            'barcode' => 'BRG-'.$kode,
            'nama_produk' => 'Produk '.$kode,
            'satuan' => 'Satuan '.$kode,
            'satuan_id' => $satuan->id,
            'kategori' => 'Kategori '.$kode,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 10,
            'stok_minimal' => 2,
        ]);
    }

    private function buatTransaksi(Warung $warung, User $kasir, string $nomor): Transaksi
    {
        return Transaksi::create([
            'warung_id' => $warung->id,
            'user_id' => $kasir->id,
            'nomor_transaksi' => $nomor,
            'detail_produk' => [],
            'diskon' => 0,
            'grand_total' => 5000,
            'bayar' => 5000,
            'kembali' => 0,
            'metode_bayar' => Transaksi::METODE_TUNAI,
        ]);
    }

    public function test_user_warung_a_tidak_melihat_produk_warung_b(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $produkA = $this->buatProduk($warungA, 'AAA');
        $this->buatProduk($warungB, 'BBB');

        $userA = $this->buatUser($warungA, 'admin-a');

        $response = $this->actingAs($userA)->get(route('stok.index'))->assertOk();

        $response->assertSee($produkA->nama_produk);
        $response->assertDontSee('Produk BBB');
        $response->assertViewHas('produk', fn ($produk) => $produk->total() === 1);
    }

    public function test_akses_url_langsung_id_warung_lain_menghasilkan_404(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $this->buatProduk($warungA, 'AAA');
        $produkB = $this->buatProduk($warungB, 'BBB');

        $userA = $this->buatUser($warungA, 'admin-a');

        $this->actingAs($userA)
            ->get(route('stok.show', $produkB))
            ->assertNotFound();
    }

    public function test_find_model_lintas_warung_mengembalikan_null(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $produkB = $this->buatProduk($warungB, 'BBB');
        $userA = $this->buatUser($warungA, 'admin-a');

        $this->actingAs($userA);

        $this->assertNull(Stok::find($produkB->id));
        $this->assertNotNull(Stok::withoutGlobalScope('warung')->find($produkB->id));
    }

    public function test_transaksi_warung_lain_tidak_muncul_di_riwayat(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $userA = $this->buatUser($warungA, 'admin-a');
        $userB = $this->buatUser($warungB, 'admin-b');

        $this->buatTransaksi($warungA, $userA, 'TRX-A-1');
        $this->buatTransaksi($warungB, $userB, 'TRX-B-1');

        $response = $this->actingAs($userA)
            ->get(route('transaksi.riwayat'))
            ->assertOk();

        $response->assertSee('TRX-A-1');
        $response->assertDontSee('TRX-B-1');
    }

    public function test_create_produk_otomatis_ber_warung_user_aktif(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $this->buatWarung('Warung B', '6282222222222');

        $userA = $this->buatUser($warungA, 'admin-a');

        $kategori = Kategori::create([
            'warung_id' => $warungA->id,
            'nama' => 'Kategori Baru',
            'kode_barang' => 'NEW',
        ]);
        $supplier = Supplier::create([
            'warung_id' => $warungA->id,
            'nama' => 'Pemasok Baru',
            'kode' => 'SUP-NEW',
        ]);
        $satuan = Satuan::create([
            'warung_id' => $warungA->id,
            'nama' => 'Satuan Baru',
        ]);

        $this->actingAs($userA)->post(route('stok.store'), [
            'barcode' => 'BRG-BARU',
            'nama_produk' => 'Produk Baru',
            'satuan' => $satuan->id,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 0,
            'stok_minimal' => 1,
        ])->assertRedirect(route('stok.index'));

        $produk = Stok::withoutGlobalScope('warung')
            ->where('barcode', 'BRG-BARU')
            ->firstOrFail();

        $this->assertSame($warungA->id, (int) $produk->warung_id);
    }

    public function test_user_tanpa_warung_mendapat_banner_dan_daftar_kosong(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $this->buatProduk($warungA, 'AAA');

        // Akun lama yang belum terikat warung (warung_id NULL).
        $tanpaWarung = User::factory()->admin()->create([
            'username' => 'tanpa-warung',
            'warung_id' => null,
        ]);

        $response = $this->actingAs($tanpaWarung)->get(route('stok.index'))->assertOk();

        $response->assertSee('Tidak terikat warung');
        $response->assertDontSee('Produk AAA');
        $response->assertViewHas('produk', fn ($produk) => $produk->total() === 0);
    }

    public function test_relasi_produk_ikut_ter_scope(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $produkA = $this->buatProduk($warungA, 'AAA');
        $this->buatProduk($warungB, 'BBB');

        $userA = $this->buatUser($warungA, 'admin-a');
        $this->actingAs($userA);

        $kategoriA = Kategori::findOrFail($produkA->kategori_id);

        $this->assertSame(
            [$produkA->id],
            $kategoriA->produk()->pluck('id')->all(),
            'Relasi kategori->produk harus hanya berisi produk warung aktif.'
        );
    }

    /**
     * Keunikan master data berlaku PER WARUNG, bukan global.
     *
     * Dua warung boleh sama-sama punya metode bayar bernama "Tunai" (dan kode
     * yang sama) tanpa menabrak indeks unik. Pencarian by kode saat berada di
     * warung A hanya mengembalikan metode milik A, tidak pernah milik B.
     */
    public function test_dua_warung_boleh_punya_metode_bayar_kode_sama(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $metodeA = MetodeBayar::create([
            'warung_id' => $warungA->id,
            'nama' => 'Tunai',
            'kode' => 'tunai',
            'tipe' => MetodeBayar::TIPE_TUNAI,
            'aktif' => true,
        ]);

        $metodeB = MetodeBayar::create([
            'warung_id' => $warungB->id,
            'nama' => 'Tunai',
            'kode' => 'tunai',
            'tipe' => MetodeBayar::TIPE_TUNAI,
            'aktif' => true,
        ]);

        $this->assertNotSame($metodeA->id, $metodeB->id);

        $userA = $this->buatUser($warungA, 'admin-a');
        $this->actingAs($userA);

        $dilihat = MetodeBayar::where('kode', 'tunai')->get();

        $this->assertSame([$metodeA->id], $dilihat->pluck('id')->all(), 'Pencarian by kode harus hanya melihat metode warung aktif.');
    }

    /**
     * Pilih warung TIDAK boleh disaring sesi panel warung lain: user warung B
     * tetap bisa masuk lewat tab Warungku saat sesi warung A kebetulan aktif,
     * dan akun panel yang di-login adalah milik pasangan (pengguna, warung B).
     */
    public function test_login_user_warung_lain_sukses_saat_panel_warung_aktif(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $penggunaB = \App\Models\Pengguna::create([
            'nama' => 'Kasir B',
            'telepon' => '6287770000001',
            'email' => null,
            'password' => 'rahasia123',
        ]);
        $penggunaB->warungs()->attach($warungB->getKey(), ['peran' => \App\Models\AnggotaWarung::PERAN_KASIR]);

        $this->actingAs($warungA, 'warung');
        // actingAs() memanggil shouldUse('warung') yang mengubah guard default
        // sesi uji — perilaku produksi tetap guard web (dari config), jadi
        // pulihkan supaya middleware/rute melihat kondisi browser nyata.
        $this->app['auth']->shouldUse('web');

        $this->actingAs($penggunaB, 'pengguna')
            ->post(route('warungku.pilih', $warungB), ['password' => 'rahasia123'])
            ->assertRedirect(route('home'));

        $panel = User::withoutGlobalScope('warung')
            ->where('pengguna_id', $penggunaB->getKey())
            ->where('warung_id', $warungB->getKey())
            ->first();

        $this->assertNotNull($panel);
        $this->assertAuthenticatedAs($panel, 'web');
        // Sesi warung kini warung B (warung A ter-evict).
        $this->assertAuthenticatedAs($warungB, 'warung');
    }

    /**
     * User tanpa warung (warung_id NULL) tidak punya panel warung tempat
     * login lewat pilih warung; jalur /login lama sudah ditutup. Yang dijaga:
     * halaman pilih warung tanpa pivot ditolak dan tidak menyentuh guard web.
     */
    public function test_login_user_tanpa_warung_ditolak_lewat_pilih_warung(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');

        $pengguna = \App\Models\Pengguna::create([
            'nama' => 'Tanpa Warung',
            'telepon' => '6287770000002',
            'email' => null,
            'password' => 'rahasia123',
        ]);

        $this->actingAs($warungA, 'warung');
        $this->app['auth']->shouldUse('web');

        $this->actingAs($pengguna, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.pilih', $warungA), ['password' => 'rahasia123'])
            ->assertRedirect(route('warungku.index'));

        $this->assertGuest('web');
    }

    /**
     * Item pembelian WAJIB sewarung dengan header-nya — service menempelkan
     * `warung_id` header secara eksplisit ke tiap baris (menang atas hook
     * `MilikWarung` yang membaca currentWarung()).
     */
    public function test_item_pembelian_sewarung_dengan_header(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $userA = User::factory()->create(['warung_id' => $warungA->id]);

        $this->actingAs($userA);
        $this->app['auth']->shouldUse('web');

        $stok = Stok::create([
            'barcode' => 'SC-1',
            'nama_produk' => 'Gula Pasir',
            'satuan' => 'kg',
            'kategori' => 'Sembako',
            'harga_beli' => 2000,
            'harga_jual' => 5000,
            'stok' => 10,
            'stok_minimal' => 1,
        ]);

        $pembelian = app(PembelianService::class)->simpan(
            [['id' => $stok->id, 'qty' => 2, 'harga_beli' => 2000]],
            now()->toDateString(),
            'uji scoping',
            $userA,
        );

        $this->assertSame($warungA->id, $pembelian->warung_id);
        $this->assertSame(
            [$warungA->id],
            PembelianItem::withoutGlobalScope('warung')->where('pembelian_id', $pembelian->id)->pluck('warung_id')->all()
        );
    }

    /**
     * Rule::unique data tenant berlaku PER WARUNG: warung A dan B boleh punya
     * kategori bernama sama (dan kode barang sama) tanpa ditolak validasi.
     */
    public function test_dua_warung_boleh_punya_nama_kategori_sama(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $adminA = $this->buatUser($warungA, 'admin-a');
        $adminB = $this->buatUser($warungB, 'admin-b');

        $this->actingAs($adminA)->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'SMB',
        ])->assertRedirect(route('master.kategori'));

        // Nama & kode SAMA, tetapi warung berbeda: tidak boleh ditolak.
        $this->actingAs($adminB)->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'SMB',
        ])->assertRedirect(route('master.kategori'));

        $this->assertSame(
            1,
            Kategori::withoutGlobalScope('warung')->where('warung_id', $warungA->id)->where('nama', 'Sembako')->count()
        );
        $this->assertSame(
            1,
            Kategori::withoutGlobalScope('warung')->where('warung_id', $warungB->id)->where('nama', 'Sembako')->count()
        );
    }

    /**
     * Aturan validasi master data yang unik juga menolak duplikat DI DALAM
     * warung yang sama (bukan longgar karena `where('warung_id', ...)`).
     */
    public function test_nama_kategori_ganda_dalam_satu_warung_ditolak(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $adminA = $this->buatUser($warungA, 'admin-a');

        $this->actingAs($adminA)->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'SMB',
        ])->assertRedirect(route('master.kategori'));

        $this->actingAs($adminA)->post(route('master.kategori.simpan'), [
            'nama' => 'Sembako',
            'kode_barang' => 'SMB',
        ])->assertSessionHasErrors('nama');
    }

    /**
     * `exists:` yang di-scope: id master data milik warung LAIN harus ditolak
     * saat dipakai menyimpan produk di warung aktif.
     */
    public function test_simpan_produk_menolak_kategori_dan_supplier_warung_lain(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        // Master data lengkap milik warung B (bukan warung aktif).
        $produkB = $this->buatProduk($warungB, 'BBB');

        // Master data milik warung A, supaya warung A punya satuan valid.
        $satuanA = Satuan::create([
            'warung_id' => $warungA->id,
            'nama' => 'Kilogram',
        ]);

        $adminA = $this->buatUser($warungA, 'admin-a');

        $this->actingAs($adminA)->post(route('stok.store'), [
            'barcode' => 'X-WARUNG',
            'nama_produk' => 'Produk Curian',
            'satuan' => $satuanA->id,
            'kategori_id' => $produkB->kategori_id,
            'supplier_id' => $produkB->supplier_id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
            'stok_minimal' => 1,
        ])->assertSessionHasErrors(['kategori_id', 'supplier_id']);

        $this->assertDatabaseMissing('stok', ['barcode' => 'X-WARUNG']);
    }

    /**
     * Barcode produk juga unik per warung: warung A dan B boleh memakai
     * barcode yang sama.
     */
    public function test_dua_warung_boleh_punya_barcode_produk_sama(): void
    {
        $warungA = $this->buatWarung('Warung A', '6281111111111');
        $warungB = $this->buatWarung('Warung B', '6282222222222');

        $kategoriA = Kategori::create(['warung_id' => $warungA->id, 'nama' => 'Minuman', 'kode_barang' => 'MIN']);
        $supplierA = Supplier::create(['warung_id' => $warungA->id, 'nama' => 'Toko A', 'kode' => 'SUP-A']);
        $satuanA = Satuan::create(['warung_id' => $warungA->id, 'nama' => 'Pcs']);

        $adminA = $this->buatUser($warungA, 'admin-a');
        $produkB = $this->buatProduk($warungB, 'BBB');

        $this->actingAs($adminA)->post(route('stok.store'), [
            'barcode' => 'BRG-BBB', // sama dengan produk warung B
            'nama_produk' => 'Produk Sama Barcode',
            'satuan' => $satuanA->id,
            'kategori_id' => $kategoriA->id,
            'supplier_id' => $supplierA->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 1,
            'stok_minimal' => 1,
        ])->assertRedirect(route('stok.index'));

        $this->assertSame('BRG-BBB', $produkB->barcode);
        $this->assertSame(
            1,
            Stok::withoutGlobalScope('warung')->where('warung_id', $warungA->id)->where('barcode', 'BRG-BBB')->count()
        );
    }
}
