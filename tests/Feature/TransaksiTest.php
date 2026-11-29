<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Stok;
use App\Models\StokMutasi;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransaksiTest extends TestCase
{
    use RefreshDatabase;

    private function produk(array $ubah = []): Stok
    {
        return Stok::create(array_merge([
            'barcode' => 'BRG-'.fake()->unique()->numerify('###'),
            'nama_produk' => 'Kopi Sachet',
            'kategori' => 'Minuman',
            'harga_beli' => 2000,
            'harga_jual' => 3000,
            'stok' => 10,
            'stok_minimal' => 2,
        ], $ubah));
    }

    private function keranjang(array $items): string
    {
        return json_encode($items);
    }

    public function test_kasir_bisa_menyimpan_transaksi_dan_stok_berkurang(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['stok' => 10, 'harga_jual' => 3000]);

        $response = $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 3]]),
            'bayar' => 10000,
        ]);

        $response->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonStructure(['nomor_transaksi', 'kembali', 'struk_url']);

        $this->assertSame(7, $produk->refresh()->stok);

        $trx = Transaksi::firstOrFail();
        $this->assertSame(9000, $trx->grand_total);
        $this->assertSame(1000, $trx->kembali);
        $this->assertSame($kasir->id, $trx->user_id, 'Kasir wajib tercatat di nota.');

        // Pemotongan stok harus punya jejak mutasi.
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_KELUAR,
            'jumlah' => 3,
            'stok_sesudah' => 7,
        ]);
    }

    public function test_harga_diambil_dari_database_bukan_dari_browser(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000]);

        // Browser mengirim harga palsu 1 rupiah.
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => json_encode([['id' => $produk->id, 'qty' => 2, 'harga' => 1]]),
            'bayar' => 20000,
        ])->assertOk();

        $this->assertSame(10000, Transaksi::firstOrFail()->grand_total);
    }

    /**
     * Diskon per item: grand total = subtotal - jumlah diskon item, dan
     * diskon tiap baris tersimpan di rincian nota.
     */
    public function test_diskon_per_item_mengurangi_grand_total(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);
        $produk2 = $this->produk(['nama_produk' => 'Teh Botol', 'harga_jual' => 3000, 'stok' => 10]);

        // Item 1: 2 x 5000 - 1000 = 9000; item 2: 1 x 3000 - 500 = 2500.
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([
                ['id' => $produk->id, 'qty' => 2, 'diskon' => 1000],
                ['id' => $produk2->id, 'qty' => 1, 'diskon' => 500],
            ]),
            'bayar' => 15000,
        ])->assertOk()
            ->assertJson(['success' => true, 'grand_total' => 11500]);

        $trx = Transaksi::firstOrFail();
        $this->assertSame(11500, $trx->grand_total, 'Grand total = 13000 - 1500 diskon.');
        $this->assertSame(1500, $trx->diskon, 'Total diskon = jumlah diskon item.');

        $items = $trx->items;
        $this->assertSame(1000, (int) $items[0]['diskon']);
        $this->assertSame(9000, (int) $items[0]['total']);
        $this->assertSame(500, (int) $items[1]['diskon']);
        $this->assertSame(2500, (int) $items[1]['total']);
    }

    /**
     * Diskon per item dibatasi maksimal sebesar subtotal item itu, supaya
     * harga satu baris tidak negatif meskipun browser mengirim angka besar.
     */
    public function test_diskon_item_dibatasi_subtotal_item(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([
                ['id' => $produk->id, 'qty' => 1, 'diskon' => 999999],
            ]),
            'bayar' => 0,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();
        $this->assertSame(5000, $trx->diskon, 'Diskon di-clamp ke subtotal item.');
        $this->assertSame(0, $trx->grand_total, 'Total tidak boleh negatif.');

        $item = $trx->items[0];
        $this->assertSame(5000, (int) $item['diskon']);
        $this->assertSame(0, (int) $item['total']);
    }

    /**
     * Respons JSON tidak boleh redirect (kasir memakai fetch, bukan submit
     * form biasa): keranjang baru direset setelah server membalas ok.
     */
    public function test_respons_json_tanpa_redirect(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 10]);

        $response = $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 5000,
        ]);

        $response->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonStructure(['success', 'message', 'nomor_transaksi', 'grand_total', 'kembali', 'struk_url']);

        // Status 200 + JSON, bukan 302 ke laman struk.
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    /**
     * Tunai dengan uang kurang dari grand total (setelah diskon per item)
     * tetap ditolak di server.
     */
    public function test_bayar_kurang_setelah_diskon_item_ditolak(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        // 2 x 5000 - 1000 = 9000; membayar 8000 kurang 1000.
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([
                ['id' => $produk->id, 'qty' => 2, 'diskon' => 1000],
            ]),
            'bayar' => 8000,
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(0, Transaksi::count());
        $this->assertSame(10, $produk->refresh()->stok, 'Stok tidak boleh berubah saat ditolak.');
    }

    /**
     * Validasi metode bayar memakai SUMBER YANG SAMA dengan kotak Kasir.
     * Bila tabel ada tetapi SEMUA metode nonaktif, kotak jatuh ke daftar
     * statis — server harus menerima kode statis itu (bukan 422).
     */
    public function test_metode_statis_diterima_saat_semua_metode_nonaktif(): void
    {
        // Seed sudah membuat Tunai/QRIS/Transfer/Kartu debit (nama unique) —
        // cukup dinonaktifkan semua, jangan INSERT duplikat.
        MetodeBayar::query()->update(['aktif' => false]);

        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 5000,
            'metode_bayar' => 'tunai',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, Transaksi::count());
    }

    /**
     * Metode yang benar-benar dinonaktifkan (sementara ada metode aktif lain)
     * hilang dari kotak Kasir, jadi server pun menolaknya.
     */
    public function test_metode_nonaktif_ditolak_saat_ada_metode_aktif_lain(): void
    {
        // Fixture tanpa warung (warung_id NULL) adalah baris yang terlihat saat
        // tidak ada warung aktif — sama seperti sisa test lain. Baris migrasi
        // sudah di-backfill ke "Warung Dev" sehingga tidak ikut ter-scope di sini.
        MetodeBayar::firstOrCreate(
            ['kode' => 'tunai'],
            ['nama' => 'Tunai', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => true]
        );
        MetodeBayar::firstOrCreate(
            ['kode' => 'transfer'],
            ['nama' => 'Transfer', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => false]
        );
        MetodeBayar::where('kode', 'tunai')->update(['aktif' => true]);
        MetodeBayar::where('kode', 'transfer')->update(['aktif' => false]);

        $kasir = User::factory()->create();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 5000,
            'metode_bayar' => 'transfer',
        ])->assertStatus(422);

        $this->assertSame(0, Transaksi::count());
    }

    public function test_stok_tidak_cukup_ditolak_dan_tidak_mengubah_apa_pun(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 2]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 5]]),
            'bayar' => 50000,
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(2, $produk->refresh()->stok);
        $this->assertSame(0, Transaksi::count());
    }

    public function test_bayar_kurang_ditolak(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 10, 'harga_jual' => 5000]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 2]]),
            'bayar' => 1000,
        ])->assertStatus(422);

        $this->assertSame(10, $produk->refresh()->stok);
        $this->assertSame(0, Transaksi::count());
    }

    public function test_dua_transaksi_berurutan_tidak_bentrok_nomor(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 100]);

        foreach ([1, 2, 3] as $urutan) {
            $this->actingAs($kasir)->postJson(route('transaksi.store'), [
                'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
                'bayar' => 5000,
            ])->assertOk();
        }

        // Sebelumnya 'TRX-'.time() membuat transaksi ke-2 pada detik yang sama
        // gagal karena unique index. Sekarang nomornya harus unik semua.
        $nomor = Transaksi::pluck('nomor_transaksi');
        $this->assertCount(3, $nomor);
        $this->assertCount(3, $nomor->unique());
    }

    public function test_baris_dengan_produk_sama_digabung_saat_cek_stok(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 4]);

        // Dua baris x 3 pcs = 6 pcs, padahal stok hanya 4. Kalau dicek per
        // baris, keduanya lolos dan stok jadi minus.
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([
                ['id' => $produk->id, 'qty' => 3],
                ['id' => $produk->id, 'qty' => 3],
            ]),
            'bayar' => 50000,
        ])->assertStatus(422);

        $this->assertSame(4, $produk->refresh()->stok);
        $this->assertSame(0, Transaksi::count());
    }

    public function test_struk_bisa_dicetak_dan_menampilkan_rincian(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['nama_produk' => 'Teh Botol', 'harga_jual' => 5000]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 2]]),
            'bayar' => 20000,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();

        $this->actingAs($kasir)
            ->get(route('transaksi.struk', $trx))
            ->assertOk()
            ->assertSee($trx->nomor_transaksi)
            ->assertSee('Teh Botol')
            ->assertSee('10.000');
    }

    public function test_admin_bisa_membatalkan_transaksi_dan_stok_kembali(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($admin)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 4]]),
            'bayar' => 20000,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();
        $this->assertSame(6, $produk->refresh()->stok);

        $this->actingAs($admin)
            ->post(route('transaksi.batal', $trx))
            ->assertRedirect();

        $this->assertSame(10, $produk->refresh()->stok);

        $trx->refresh();
        $this->assertNotNull($trx->dibatalkan_pada);
        $this->assertSame($admin->id, $trx->dibatalkan_oleh);

        // Nota tidak boleh hilang.
        $this->assertDatabaseHas('transaksis', ['id' => $trx->id]);

        // Pembatalan harus tercatat sebagai stok masuk.
        $this->assertDatabaseHas('stok_mutasis', [
            'stok_id' => $produk->id,
            'jenis' => StokMutasi::JENIS_MASUK,
            'jumlah' => 4,
            'stok_sesudah' => 10,
        ]);
    }

    /**
     * BLOCKER fix QA final: gudang tidak boleh menjual. Guard ditegakkan di
     * rute (EnsureUserIsAdminOrKasir), bukan hanya di UI.
     */
    public function test_gudang_tidak_bisa_membuka_kasir(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $this->actingAs($gudang)
            ->get(route('transaksi.index'))
            ->assertRedirect(route('home'));
    }

    public function test_gudang_tidak_bisa_menyimpan_transaksi(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($gudang)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 2]]),
            'bayar' => 10000,
        ])->assertStatus(403)->assertJson(['success' => false]);

        $this->assertSame(0, Transaksi::count());
        $this->assertSame(10, $produk->refresh()->stok, 'Stok tidak boleh berubah.');
    }

    public function test_gudang_tidak_bisa_membuat_draft_qris(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($gudang)->postJson(route('transaksi.qris'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
        ])->assertStatus(403);
    }

    public function test_kasir_tetap_boleh_membuka_kasir_dan_menjual(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk();

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 5000,
        ])->assertOk()->assertJson(['success' => true]);
    }

    /**
     * Kembalian hanya untuk metode berkode 'tunai'. Transfer bertipe 'tunai'
     * di master data, tetapi uangnya dianggap pas: server memaksa
     * bayar = grand total dan kembali = 0 (layar ikut menyesuaikan).
     */
    public function test_metode_transfer_memaksa_bayar_pas_dan_tanpa_kembalian(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        // Fixture mandiri: transfer harus ADA & aktif di DB test (sisa state
        // antar-run bisa membuat baris ini absen). Tanpa ini validasi 422.
        MetodeBayar::updateOrCreate(
            ['kode' => Transaksi::METODE_TRANSFER],
            ['nama' => 'Transfer', 'tipe' => MetodeBayar::TIPE_TUNAI, 'aktif' => true]
        );

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 20000,
            'metode_bayar' => Transaksi::METODE_TRANSFER,
        ])->assertOk()->assertJson([
            'success' => true,
            'grand_total' => 5000,
            'kembali' => 0,
        ]);

        $trx = Transaksi::firstOrFail();
        $this->assertSame(5000, $trx->bayar, 'Non-tunai dipaksa bayar = grand total.');
        $this->assertSame(0, $trx->kembali);
    }

    public function test_struk_menampilkan_diskon_per_item(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['nama_produk' => 'Kopi Diskon', 'harga_jual' => 5000, 'stok' => 10]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 2, 'diskon' => 1000]]),
            'bayar' => 20000,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();

        // Baris diskon item tampil, dan grand total tetap = subtotal - diskon.
        $this->actingAs($kasir)
            ->get(route('transaksi.struk', $trx))
            ->assertOk()
            ->assertSee('Kopi Diskon')
            ->assertSee('Diskon')
            ->assertSee('1.000,00')
            ->assertSee('9.000,00');
    }

    public function test_kasir_tidak_bisa_membatalkan_transaksi(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $produk = $this->produk(['stok' => 10]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 2]]),
            'bayar' => 10000,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();

        $this->actingAs($kasir)
            ->post(route('transaksi.batal', $trx))
            ->assertRedirect(route('home'));

        $this->assertNull($trx->refresh()->dibatalkan_pada);
    }

    public function test_transaksi_batal_tidak_dihitung_di_laporan(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = $this->produk(['harga_jual' => 10000, 'stok' => 10]);

        $this->actingAs($admin)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 10000,
        ])->assertOk();

        $trx = Transaksi::firstOrFail();
        $this->actingAs($admin)->post(route('transaksi.batal', $trx));

        $this->actingAs($admin)
            ->get(route('laporan.index'))
            ->assertOk()
            ->assertSee('Rp 0,00', false);
    }

    public function test_riwayat_transaksi_bisa_difilter_nomor_nota(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(['stok' => 50]);

        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => $this->keranjang([['id' => $produk->id, 'qty' => 1]]),
            'bayar' => 5000,
        ])->assertOk();

        $nomor = Transaksi::firstOrFail()->nomor_transaksi;

        $this->actingAs($kasir)
            ->get(route('transaksi.riwayat', ['cari' => $nomor]))
            ->assertOk()
            ->assertSee($nomor);

        $this->actingAs($kasir)
            ->get(route('transaksi.riwayat', ['cari' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertSee('Tidak ada transaksi');
    }
}
