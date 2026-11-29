<?php

namespace Tests\Feature;

use App\Models\Stok;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BuatMasterData;
use Tests\TestCase;

/**
 * Tombol WhatsApp & Email di laman Pemasok (S1).
 *
 * Tombol WA hanya dirender bila nomor bisa dinormalkan ke E.164, tombol
 * email hanya bila pemasok punya email, dan template restok memuat produk
 * milik pemasok yang stoknya sudah menyentuh ambang aman.
 */
class SupplierContactTest extends TestCase
{
    use BuatMasterData;
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * Ambil nilai href tombol WhatsApp pertama di HTML laman pemasok.
     */
    private function tautanWa(string $html): ?string
    {
        if (preg_match('/href="(https:\/\/wa\.me\/[^"]+)"/', $html, $cocok)) {
            return html_entity_decode($cocok[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }

    private function buatProduk(Supplier $supplier, string $nama, int $stok, int $minimal): Stok
    {
        $kategori = $this->buatKategori('Sembako');
        $this->buatSatuan('pcs');

        return Stok::create([
            'barcode' => 'S1-'.strtoupper($nama),
            'nama_produk' => $nama,
            'satuan' => 'pcs',
            'kategori' => $kategori->nama,
            'kategori_id' => $kategori->id,
            'supplier_id' => $supplier->id,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'stok' => $stok,
            'stok_minimal' => $minimal,
        ]);
    }

    public function test_nomor_valid_menghasilkan_tautan_wa_e164_dan_template_restok(): void
    {
        $supplier = $this->buatSupplier('Toko Berkah');
        $supplier->update(['telepon' => '081234567890']);

        // Kopi menipis (2 <= 5), Gula aman (10 > 5) -> hanya Kopi yang diminta.
        $this->buatProduk($supplier, 'Kopi', 2, 5);
        $this->buatProduk($supplier, 'Gula', 10, 5);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        $tautan = $this->tautanWa($html);
        $this->assertNotNull($tautan, 'Tombol WhatsApp harus muncul untuk nomor valid.');

        // 081234567890 -> 0812-3456-7890 -> 6281234567890.
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $tautan);

        $pesan = urldecode(substr($tautan, strpos($tautan, 'text=') + 5));

        $this->assertStringContainsString('Assalamualaikum Toko Berkah', $pesan);
        $this->assertStringContainsString('saya dari '.config('app.name'), $pesan);
        $this->assertStringContainsString('Kopi (2 tersisa)', $pesan);
        // Qty saran = max(1, 5-2) * 2 = 6.
        $this->assertStringContainsString('mohon siapkan ±6', $pesan);
        $this->assertStringContainsString('Terima kasih.', $pesan);

        // Produk yang masih aman tidak ikut diminta.
        $this->assertStringNotContainsString('Gula', $pesan);
    }

    public function test_nomor_berawalan_62_juga_menghasilkan_e164_yang_sama(): void
    {
        $supplier = $this->buatSupplier('Toko Plus');
        $supplier->update(['telepon' => '6281234567890']);

        $tautan = $this->tautanWa(
            $this->actingAs($this->admin())->get(route('master.supplier'))->getContent()
        );

        $this->assertNotNull($tautan);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $tautan);
    }

    public function test_nomor_aneh_tidak_menampilkan_tombol_wa(): void
    {
        $supplier = $this->buatSupplier('Toko Aneh');
        // 7 digit -> formatTelepon mengembalikan digit apa adanya, bukan pola baku.
        $supplier->update(['telepon' => '0812345']);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        $this->assertNull($this->tautanWa($html));
        $this->assertStringNotContainsString('wa.me', $html);
    }

    public function test_pemasok_tanpa_email_tidak_menampilkan_tombol_email(): void
    {
        $supplier = $this->buatSupplier('Toko Tanpa Email');
        $supplier->update(['telepon' => '081234567890']);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('tombol-ikon email', $html);
        $this->assertStringNotContainsString('data-email=', $html);
    }

    public function test_pemasok_dengan_email_menampilkan_tombol_email_berisi_data_compose(): void
    {
        $supplier = $this->buatSupplier('Toko Gmail');
        $supplier->update([
            'telepon' => '081234567890',
            'email' => 'tokogmail@gmail.com',
        ]);

        $this->buatProduk($supplier, 'Kecap', 1, 5);

        $html = $this->actingAs($this->admin())
            ->get(route('master.supplier'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('tombol-ikon email', $html);
        $this->assertStringContainsString('data-email="tokogmail@gmail.com"', $html);
        $this->assertStringContainsString('data-subjek="Restock Toko Gmail"', $html);
        // Isi compose memuat baris produk low-stock.
        $this->assertStringContainsString('Kecap (1 tersisa)', $html);
    }

    public function test_tanpa_produk_menipis_template_memakai_baris_cadangan(): void
    {
        $supplier = $this->buatSupplier('Toko Lengkap');
        $supplier->update(['telepon' => '081234567890']);

        // Semua produk di atas ambang -> tidak ada yang perlu direstock.
        $this->buatProduk($supplier, 'Beras', 20, 5);

        $tautan = $this->tautanWa(
            $this->actingAs($this->admin())->get(route('master.supplier'))->getContent()
        );

        $this->assertNotNull($tautan);
        $pesan = urldecode(substr($tautan, strpos($tautan, 'text=') + 5));

        $this->assertStringContainsString('(belum ada produk yang perlu direstock)', $pesan);
        $this->assertStringNotContainsString('Beras', $pesan);
    }
}
