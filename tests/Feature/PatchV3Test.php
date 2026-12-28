<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Pemasukan;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\StokMutasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BuatMasterData;
use Tests\TestCase;

/**
 * Patch UI simpel v3: pintu input pindah ke Inventaris, laman keuangan jadi
 * log, riwayat dipisah, metode bayar dari master data, dan prive dipaksa
 * oleh nama kategori.
 */
class PatchV3Test extends TestCase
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

    private function produk(array $ubah = []): Stok
    {
        $kategori = $this->buatKategori('Minuman');
        $supplier = $this->buatSupplier('Toko Besar');
        $satuan = $this->buatSatuan('pcs');

        return Stok::create(array_merge([
            'barcode' => 'V3-001',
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

    /**
     * @return list<string>
     */
    private function menuAktif(string $html): array
    {
        preg_match('/<nav class="sidebar".*?<\/nav>/s', $html, $cocok);
        $this->assertNotEmpty($cocok, 'Sidebar tidak ditemukan.');

        preg_match_all('/<a[^>]*class="aktif"[^>]*>\s*([^<]+?)\s*<\/a>/s', $cocok[0], $m);

        return array_map(
            fn ($label) => html_entity_decode(trim($label), ENT_QUOTES, 'UTF-8'),
            $m[1]
        );
    }

    public function test_sidebar_menyalakan_tepat_satu_menu_per_laman(): void
    {
        $admin = $this->admin();

        // Sejak UI lanjutan: Data Warung menjadi parent <details> dengan 7
        // sub-laman, dan Keuangan dipecah menjadi tiga laman kanonik.
        // Pemasukan & Pengeluaran kini tab dalam Buku Kas (bukan laman
        // mandiri); ketiganya menyalakan menu yang sama: Buku Kas.
        $harapan = [
            'master.kategori' => 'Kategori Produk',
            'master.kategori-pengeluaran' => 'Kategori Pengeluaran',
            'master.kategori-pemasukan' => 'Kategori Pemasukan',
            'master.metode-bayar' => 'Metode Bayar',
            'master.supplier' => 'Pemasok',
            'stok.index' => 'Inventaris',
            'stok.riwayat' => 'Inventaris',
            'pembelian.index' => 'Inventaris',
            'keuangan.index' => 'Ringkasan',
            'keuangan.laba-rugi' => 'Laba Rugi',
            'keuangan.buku-kas' => 'Buku Kas',
        ];

        foreach ($harapan as $rute => $label) {
            $html = $this->actingAs($admin)->get(route($rute))->assertOk()->getContent();
            $aktif = $this->menuAktif($html);

            $this->assertCount(1, $aktif, "Menu aktif di $rute harus tepat satu: ".implode(', ', $aktif));
            $this->assertSame($label, $aktif[0], "Menu yang menyala di $rute salah.");
        }

        foreach (['pemasukan', 'pengeluaran', 'semua'] as $jenis) {
            $html = $this->actingAs($admin)
                ->get(route('keuangan.buku-kas', ['jenis' => $jenis]))
                ->assertOk()
                ->getContent();
            $aktif = $this->menuAktif($html);

            $this->assertCount(1, $aktif, "Menu aktif di buku-kas?jenis=$jenis harus tepat satu: ".implode(', ', $aktif));
            $this->assertSame('Buku Kas', $aktif[0], "Menu yang menyala di buku-kas?jenis=$jenis salah.");
        }
    }

    public function test_laman_pemasukan_memuat_form_simpan_dan_tetap_log(): void
    {
        $admin = $this->admin();

        // Sejak S4 form "Simpan Pemasukan" pindah dari Inventaris ke laman
        // ini, jadi laman Pemasukan sekarang log + pintu input.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pemasukan']))
            ->assertOk()
            ->assertSee('Simpan Pemasukan')
            ->assertSee(route('stok.pemasukan.simpan'));

        // Pintu lama (POST ke /keuangan/pemasukan) mati total: route laman
        // Pemasukan dihapus, jadi 404 (bukan 405).
        $this->actingAs($admin)
            ->post('/keuangan/pemasukan', [
                'kategori_id' => 1,
                'tanggal' => now()->toDateString(),
                'jumlah' => 1000,
            ])
            ->assertNotFound();
    }

    public function test_laman_pengeluaran_memuat_form_simpan_dan_tetap_log(): void
    {
        $admin = $this->admin();

        // Sejak S4 form "Simpan Pengeluaran" pindah dari Inventaris ke sini.
        $this->actingAs($admin)
            ->get(route('keuangan.buku-kas', ['jenis' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Simpan Pengeluaran')
            ->assertDontSee('Catat Pembelian Barang')
            ->assertDontSee('Pembelian Barang')
            ->assertSee('No. Transaksi')
            ->assertDontSee('action="'.route('pembelian.store').'"', false)
            ->assertSee(route('stok.pengeluaran.simpan'));

        $this->actingAs($admin)
            ->post('/keuangan/pengeluaran', [
                'kategori_id' => 1,
                'tanggal' => now()->toDateString(),
                'jumlah' => 1000,
            ])
            ->assertNotFound();
    }

    public function test_riwayat_stok_dan_riwayat_pembelian_punya_laman_sendiri(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();

        StokMutasi::create([
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 5,
            'stok_sesudah' => 15,
            'keterangan' => 'Barang datang uji',
        ]);

        $this->actingAs($admin)
            ->get(route('stok.riwayat'))
            ->assertOk()
            ->assertSee('Riwayat Stok')
            ->assertSee('Barang datang uji');

        $this->actingAs($admin)
            ->get(route('pembelian.index'))
            ->assertOk()
            ->assertSee('Riwayat Pembelian');

        // Gudang juga berhak melihat keduanya.
        $gudang = $this->gudang();
        $this->actingAs($gudang)->get(route('stok.riwayat'))->assertOk();
        $this->actingAs($gudang)->get(route('pembelian.index'))->assertOk();
    }

    public function test_inventaris_tidak_lagi_memuat_form_pembelian_dan_keuangan(): void
    {
        $admin = $this->admin();

        // Sejak S4: Pembelian Barang dihapus dari Inventaris, dan form
        // Pengeluaran/Pemasukan pindah ke laman masing-masing. Inventaris
        // tinggal stok + tambah produk + tombol Riwayat Stok.
        $this->actingAs($admin)
            ->get(route('stok.index'))
            ->assertOk()
            ->assertDontSee('Pembelian Barang')
            ->assertDontSee('Simpan Pengeluaran')
            ->assertDontSee('Simpan Pemasukan')
            ->assertDontSee(route('stok.pengeluaran.simpan'))
            ->assertDontSee(route('stok.pemasukan.simpan'))
            ->assertSee(route('stok.riwayat'))
            ->assertSee(route('pembelian.index'));

        // Gudang juga tidak melihat form keuangan di Inventaris.
        $this->actingAs($this->gudang())
            ->get(route('stok.index'))
            ->assertOk()
            ->assertDontSee('Pembelian Barang')
            ->assertDontSee(route('stok.pengeluaran.simpan'))
            ->assertDontSee(route('stok.pemasukan.simpan'));
    }

    public function test_form_di_inventaris_menyimpan_lewat_pintu_baru(): void
    {
        $admin = $this->admin();
        $produk = $this->produk();
        $kategoriKeluar = $this->buatKategoriPengeluaran('Listrik');
        $kategoriMasuk = $this->buatKategoriPemasukan('Titipan');

        $this->actingAs($admin)->post(route('stok.pengeluaran.simpan'), [
            'kategori_id' => $kategoriKeluar->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 25000,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('stok.pemasukan.simpan'), [
            'kategori_id' => $kategoriMasuk->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 50000,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('pembelian.store'), [
            'tanggal' => now()->toDateString(),
            'items' => [
                ['id' => $produk->id, 'qty' => 2, 'harga_beli' => 2100],
            ],
        ])->assertRedirect(route('stok.index'));

        $this->assertSame(1, Pengeluaran::count());
        $this->assertSame(1, Pemasukan::count());
        $this->assertSame(1, Pembelian::count());
        $this->assertSame(12, $produk->refresh()->stok);
    }

    public function test_crud_metode_bayar_dan_dropdown_kasir_dari_database(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('master.metode-bayar.simpan'), [
            'nama' => 'kartu kredit',
            'kode' => 'kredit',
        ])->assertRedirect(route('master.metode-bayar'));

        $metode = MetodeBayar::where('kode', 'kredit')->firstOrFail();
        $this->assertSame('Kartu Kredit', $metode->nama);

        $this->actingAs($admin)
            ->get(route('master.metode-bayar'))
            ->assertOk()
            ->assertSee('Kartu Kredit')
            ->assertSee('kredit');

        // Kode tidak berubah walau nama diubah.
        $this->actingAs($admin)->put(route('master.metode-bayar.ubah', $metode), [
            'nama' => 'Kartu Kredit Bank',
            'kode' => 'diubah',
        ])->assertRedirect(route('master.metode-bayar'));

        $metode->refresh();
        $this->assertSame('Kartu Kredit Bank', $metode->nama);
        $this->assertSame('kredit', $metode->kode);

        // Kotak metode bayar di kasir membaca tabel, bukan array statis.
        // Sejak S2 metode tampil sebagai tombol kotak (data-kode), bukan <option>.
        $this->actingAs($admin)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertSee('data-kode="kredit"', false)
            ->assertSee('Kartu Kredit Bank');

        $this->actingAs($admin)
            ->delete(route('master.metode-bayar.hapus', $metode))
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertDatabaseMissing('metode_bayars', ['kode' => 'kredit']);
    }

    public function test_prive_dipaksa_dari_nama_kategori(): void
    {
        $admin = $this->admin();

        // Checkbox lama tidak boleh bisa membuat kategori biasa jadi prive.
        $this->actingAs($admin)->post(route('master.kategori-pengeluaran.simpan'), [
            'nama' => 'Bukan Prive',
            'adalah_prive' => '1',
        ])->assertRedirect(route('master.kategori-pengeluaran'));

        $this->assertDatabaseHas('kategori_pengeluarans', [
            'nama' => 'Bukan Prive',
            'adalah_prive' => false,
        ]);

        $this->actingAs($admin)->post(route('master.kategori-pengeluaran.simpan'), [
            'nama' => 'prive',
        ])->assertRedirect(route('master.kategori-pengeluaran'));

        $this->assertDatabaseHas('kategori_pengeluarans', [
            'nama' => 'Prive',
            'adalah_prive' => true,
        ]);

        // Mengubah nama Prive menjadi nama lain otomatis mencabut flag-nya.
        $prive = \App\Models\KategoriPengeluaran::where('nama', 'Prive')->firstOrFail();
        $this->actingAs($admin)->put(route('master.kategori-pengeluaran.ubah', $prive), [
            'nama' => 'Bukan Prive Lagi',
        ])->assertRedirect(route('master.kategori-pengeluaran'));

        $this->assertFalse($prive->refresh()->adalah_prive);
    }
}
