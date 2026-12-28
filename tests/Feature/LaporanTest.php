<?php

namespace Tests\Feature;

use App\Models\Stok;
use App\Models\Transaksi;
use App\Services\LaporanService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private function jual(User $kasir, Stok $produk, int $qty, int $bayar = 100000): Transaksi
    {
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => json_encode([['id' => $produk->id, 'qty' => $qty]]),
            'bayar' => $bayar,
        ])->assertOk();

        return Transaksi::latest('id')->firstOrFail();
    }

    public function test_laporan_menghitung_omzet_dan_laba_kotor(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = Stok::create([
            'barcode' => 'L-1',
            'nama_produk' => 'Kopi',
            'kategori' => 'Minuman',
            'harga_beli' => 2000,
            'harga_jual' => 3000,
            'stok' => 20,
            'stok_minimal' => 2,
        ]);

        $this->jual($admin, $produk, 4);
        $this->jual($admin, $produk, 6);

        $rentang = [
            'dari' => now()->startOfMonth()->toDateString(),
            'sampai' => now()->toDateString(),
        ];

        $response = $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', $rentang))
            ->assertOk();

        // 10 pcs x 3.000 = 30.000 omzet; laba (3000-2000) x 10 = 10.000.
        // Omzet & laba kini tampil di laman Laba Rugi, bukan Laporan.
        $response->assertSee('Rp 30.000,00', false)
            ->assertSee('Rp 10.000,00', false)
            ->assertSee('Penjualan')
            ->assertSee('Harga pokok penjualan')
            ->assertSee('Laba kotor');
    }

    public function test_export_excel_menghasilkan_file_xlsx(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = Stok::create([
            'barcode' => 'L-2',
            'nama_produk' => 'Teh',
            'kategori' => 'Minuman',
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => 10,
            'stok_minimal' => 1,
        ]);

        $this->jual($admin, $produk, 1);

        $response = $this->actingAs($admin)->get(route('laporan.excel'));

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type')
        );
    }

    public function test_export_pdf_menghasilkan_file_pdf(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = Stok::create([
            'barcode' => 'L-3',
            'nama_produk' => 'Sabun',
            'kategori' => 'Rumah',
            'harga_beli' => 2000,
            'harga_jual' => 4500,
            'stok' => 5,
            'stok_minimal' => 1,
        ]);

        $this->jual($admin, $produk, 2);

        $response = $this->actingAs($admin)->get(route('laporan.pdf'));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $response->headers->get('content-type')
        );
    }

    public function test_produk_terlaris_diurutkan_dari_yang_paling_banyak(): void
    {
        $admin = User::factory()->admin()->create();

        $kopi = Stok::create([
            'barcode' => 'P-1', 'nama_produk' => 'Kopi', 'kategori' => 'Minuman',
            'harga_beli' => 1000, 'harga_jual' => 2000, 'stok' => 50, 'stok_minimal' => 1,
        ]);

        $teh = Stok::create([
            'barcode' => 'P-2', 'nama_produk' => 'Teh', 'kategori' => 'Minuman',
            'harga_beli' => 1000, 'harga_jual' => 2000, 'stok' => 50, 'stok_minimal' => 1,
        ]);

        $this->jual($admin, $teh, 8);
        $this->jual($admin, $kopi, 2);

        // Produk terlaris kini hanya di laporan ekspor PDF. Teks PDF
        // terkompresi tidak bisa dicari mentah, jadi urutannya dibuktikan
        // lewat service yang sama persis dengan yang memberi makan PDF.
        $transaksi = Transaksi::query()->get();
        $terlaris = app(LaporanService::class)->produkTerlaris($transaksi);

        $this->assertSame('Teh', $terlaris->first()['nama']);
        $this->assertSame(8, (int) $terlaris->first()['qty']);
        $this->assertSame('Kopi', $terlaris->last()['nama']);

        $resp = $this->actingAs($admin)->get(route('laporan.pdf'));

        $resp->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $resp->headers->get('content-type')
        );
    }

    public function test_filter_bulan_dan_tahun_di_luar_rentang_dinormalkan(): void
    {
        $admin = User::factory()->admin()->create();

        // ?bulan=99&tahun=1 tidak boleh membuat halaman error; keduanya
        // diabaikan dan rentang jatuh ke awal–akhir bulan berjalan.
        $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', ['bulan' => 99, 'tahun' => 1]))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->endOfMonth()->toDateString());
    }

    public function test_laporan_memfilter_dari_sampai(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = Stok::create([
            'barcode' => 'L-4',
            'nama_produk' => 'Susu',
            'kategori' => 'Minuman',
            'harga_beli' => 2000,
            'harga_jual' => 4000,
            'stok' => 30,
            'stok_minimal' => 2,
        ]);

        // Transaksi hari ini (tetap) dan transaksi bulan lalu (created_at di-set).
        $hariIni = $this->jual($admin, $produk, 1);
        $bulanLalu = $this->jual($admin, $produk, 2);
        $bulanLaluTanggal = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        Transaksi::whereKey($bulanLalu->id)->update([
            'created_at' => now()->subMonthNoOverflow()->startOfMonth(),
        ]);

        // dari=sampai=hari ini: omzet hanya transaksi hari ini.
        $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', [
                'dari' => now()->toDateString(),
                'sampai' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('data', function (array $data) {
                return $data['penjualan'] === 4000
                    && $data['jumlah_transaksi'] === 1;
            });

        // Preset bulan-ini: dari tgl 1 bulan berjalan s.d. hari ini.
        $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', ['rentang' => 'bulan-ini']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('sampaiInput', now()->toDateString());

        // Fallback bulan/tahun: rentang bulan lalu mencakup transaksinya.
        $bulanLaluCarbon = now()->subMonthNoOverflow();

        $this->actingAs($admin)
            ->get(route('keuangan.laba-rugi', [
                'bulan' => $bulanLaluCarbon->month,
                'tahun' => $bulanLaluCarbon->year,
            ]))
            ->assertOk()
            ->assertViewHas('dariInput', $bulanLaluTanggal)
            ->assertViewHas('data', function (array $data) {
                return $data['penjualan'] === 8000
                    && $data['jumlah_transaksi'] === 1;
            });
    }

    public function test_export_excel_dan_pdf_mengikuti_rentang(): void
    {
        $admin = User::factory()->admin()->create();
        $produk = Stok::create([
            'barcode' => 'L-5',
            'nama_produk' => 'Roti',
            'kategori' => 'Makanan',
            'harga_beli' => 1500,
            'harga_jual' => 3000,
            'stok' => 10,
            'stok_minimal' => 1,
        ]);

        $this->jual($admin, $produk, 1);

        $rentang = ['dari' => '2026-12-01', 'sampai' => '2026-12-10'];

        $excel = $this->actingAs($admin)->get(route('laporan.excel', $rentang));

        $excel->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $excel->headers->get('content-type')
        );
        $this->assertStringContainsString(
            'laporan-2026-12-01_2026-12-10.xlsx',
            (string) $excel->headers->get('Content-Disposition')
        );

        $pdf = $this->actingAs($admin)->get(route('laporan.pdf', $rentang));

        $pdf->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $pdf->headers->get('content-type')
        );
        $this->assertStringContainsString(
            'laporan-2026-12-01_2026-12-10.pdf',
            (string) $pdf->headers->get('Content-Disposition')
        );
    }

    /**
     * Laporan berisi data penjualan seluruh usaha: khusus admin. Gudang dan
     * kasir yang membukanya (atau mengekspor) harus ditolak.
     */
    public function test_laporan_dan_export_hanya_untuk_admin(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        foreach ([$gudang, $kasir] as $pengguna) {
            foreach (['laporan.excel', 'laporan.pdf'] as $rute) {
                $this->actingAs($pengguna)
                    ->get(route($rute))
                    ->assertRedirect(route('home'), "Peran {$pengguna->role} tidak boleh membuka $rute");
            }
        }

        // /laporan tidak ada lagi (404 untuk semua peran).
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/laporan')->assertNotFound();
    }
}
