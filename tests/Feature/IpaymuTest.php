<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\QrisOrder;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pembayaran QRIS Default lewat iPaymu.
 *
 * Semua panggilan jaringan memakai Http::fake — tidak ada satu pun request
 * sungguhan ke iPaymu.
 */
class IpaymuTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://sandbox.ipaymu.test';

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function produk(array $ubah = []): Stok
    {
        return Stok::create(array_merge([
            'barcode' => 'QRIS-'.fake()->unique()->numerify('###'),
            'nama_produk' => 'Kopi QRIS',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'harga_beli' => 2000,
            'harga_jual' => 5000,
            'stok' => 10,
            'stok_minimal' => 1,
        ], $ubah));
    }

    /**
     * Konfigurasi gateway palsu supaya service dianggap siap.
     */
    private function konfigurasiGateway(): void
    {
        config([
            'ipaymu.va' => '1179001234567890',
            'ipaymu.api_key' => 'rahasia-uji',
            'ipaymu.base_url' => self::BASE,
            'ipaymu.timezone' => 'Asia/Jakarta',
        ]);

        // Metode QRIS default wajib ada supaya draft boleh dibuat.
        MetodeBayar::firstOrCreate(
            ['kode' => 'qris'],
            [
                'nama' => 'QRIS (Default)',
                'tipe' => MetodeBayar::TIPE_QRIS,
                'aktif' => true,
                'is_default' => true,
            ]
        );
    }

    /**
     * Respons sukses pembuatan QRIS.
     */
    private function responsQris(string $payload = 'QRIS-PAYLOAD-123'): array
    {
        return [
            'Status' => 200,
            'Message' => 'Berhasil',
            'Data' => [
                'TransactionId' => 'TRX-IPAYMU-1',
                'PaymentNo' => $payload,
                'Url' => 'https://sandbox.ipaymu.test/qris/'.urlencode($payload),
                'Expired' => '2026-11-28 23:59:00',
            ],
        ];
    }

    private function responsStatus(string $status): array
    {
        return [
            'Status' => 200,
            'Message' => 'Berhasil',
            'Data' => ['Status' => $status],
        ];
    }

    /**
     * (a) Header signature/va/timestamp terkirim dengan nilai yang benar.
     */
    public function test_signature_headers_terkirim_benar(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/payment/direct' => Http::response($this->responsQris(), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [
                ['id' => $produk->id, 'qty' => 2, 'diskon' => 500],
            ],
            'metode' => 'qris',
        ])->assertOk();

        Http::assertSent(function (ClientRequest $req) {
            $body = $req->body();
            $header = $req->header('signature')[0] ?? '';

            $harapan = hash_hmac('sha256', hash('sha256', $body), 'rahasia-uji');

            return $req->url() === self::BASE.'/api/v2/payment/direct'
                && ($req->header('va')[0] ?? '') === '1179001234567890'
                && ($req->header('Content-Type')[0] ?? '') === 'application/json'
                && ($req->header('timestamp')[0] ?? '') !== ''
                && hash_equals($harapan, $header)
                // Body memuat nominal hasil hitung server: 2 x 5000 - 500 = 9500.
                && str_contains($body, '"amount":9500');
        });
    }

    /**
     * (b) Buat QRIS sukses menyimpan draft + qris_url.
     */
    public function test_buat_qris_sukses_menyimpan_draft_dan_qris_url(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/payment/direct' => Http::response($this->responsQris('QR-ABC'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 7000]);

        $response = $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [
                ['id' => $produk->id, 'qty' => 2, 'diskon' => 1000],
            ],
            'metode' => 'qris',
        ])->assertOk();

        $response->assertJson([
            'success' => true,
            'jumlah' => 13000,
        ]);

        $draftId = $response->json('draft_id');

        $draft = QrisOrder::findOrFail($draftId);
        $this->assertSame(QrisOrder::STATUS_PENDING, $draft->status);
        $this->assertSame(13000, $draft->jumlah);
        $this->assertSame('qris', $draft->metode_kode);
        $this->assertNotNull($draft->ipaymu_ref);
        $this->assertSame('https://sandbox.ipaymu.test/qris/QR-ABC', $draft->qris_url);

        // Belum ada transaksi sungguhan sebelum pembayaran lunas.
        $this->assertSame(0, Transaksi::count());
        $this->assertSame(10, $produk->refresh()->stok);
    }

    /**
     * (c) Polling paid membuat transaksi (stok berkurang, nota tercatat).
     */
    public function test_polling_paid_membuat_transaksi(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/transaction' => Http::response($this->responsStatus('berhasil'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        $draft = $this->buatDraft($admin, $produk, 3);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'paid'])
            ->assertJsonStructure(['status', 'nomor_transaksi', 'struk_url']);

        $draft->refresh();
        $this->assertSame(QrisOrder::STATUS_PAID, $draft->status);
        $this->assertSame(1, Transaksi::count());

        $trx = Transaksi::firstOrFail();
        $this->assertSame(15000, $trx->grand_total);
        $this->assertSame('qris', $trx->metode_bayar);
        $this->assertSame(7, $produk->refresh()->stok, 'Stok berkurang tepat sekali.');
        $this->assertSame($trx->nomor_transaksi, $draft->keranjang['transaksi']['nomor']);
    }

    /**
     * (d) Polling paid dua kali tetap hanya satu transaksi (idempoten).
     */
    public function test_polling_paid_dua_kali_tetap_satu_transaksi(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/transaction' => Http::response($this->responsStatus('berhasil'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 4000, 'stok' => 10]);

        $draft = $this->buatDraft($admin, $produk, 2);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'paid']);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'paid']);

        $this->assertSame(1, Transaksi::count(), 'Dua polling tidak boleh membuat dua nota.');
        $this->assertSame(8, $produk->refresh()->stok, 'Stok hanya berkurang sekali.');
    }

    /**
     * Draft manual: keranjang + jumlah hasil hitung server.
     */
    private function buatDraft(User $admin, Stok $produk, int $qty): QrisOrder
    {
        $jumlah = (int) $produk->harga_jual * $qty;

        return QrisOrder::create([
            'nomor_draft' => 'QR-'.fake()->unique()->numerify('########'),
            'metode_kode' => 'qris',
            'jumlah' => $jumlah,
            'keranjang' => [
                'items' => [[
                    'id' => $produk->id,
                    'nama' => $produk->nama_produk,
                    'harga' => (int) $produk->harga_jual,
                    'qty' => $qty,
                    'subtotal' => $jumlah,
                    'diskon' => 0,
                    'total' => $jumlah,
                ]],
            ],
            'ipaymu_ref' => 'WRK-TEST-'.$produk->id,
            'qris_url' => 'https://sandbox.ipaymu.test/qris/'.$produk->id,
            'status' => QrisOrder::STATUS_PENDING,
            'user_id' => $admin->id,
        ]);
    }

    /**
     * Kredensial kosong: gagal secara terkendali (bukan 500 dan bukan
     * memanggil jaringan).
     */
    public function test_kredensial_kosong_menolak_dengan_503(): void
    {
        config([
            'ipaymu.va' => '',
            'ipaymu.api_key' => '',
            'ipaymu.base_url' => self::BASE,
        ]);

        MetodeBayar::firstOrCreate(
            ['kode' => 'qris'],
            ['nama' => 'QRIS (Default)', 'tipe' => MetodeBayar::TIPE_QRIS, 'aktif' => true, 'is_default' => true]
        );

        Http::fake();

        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [['id' => $produk->id, 'qty' => 1]],
            'metode' => 'qris',
        ])->assertStatus(503)->assertJson([
            'message' => 'Payment gateway belum dikonfigurasi.',
        ]);

        Http::assertNothingSent();
    }
}
