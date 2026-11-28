<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\QrisOrder;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
     *
     * Signature disamakan dengan signature.php KSB:
     * HMAC(sha256, "POST:VA:sha256(body):API_KEY", API_KEY).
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

            $stringToSign = 'POST:1179001234567890:'.strtolower(hash('sha256', $body)).':rahasia-uji';
            $harapan = hash_hmac('sha256', $stringToSign, 'rahasia-uji');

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
     * (b) Buat QRIS sukses menyimpan draft + payload EMV terpisah dari URL.
     */
    public function test_buat_qris_sukses_menyimpan_draft_dan_qris_payload(): void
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
            // Payload EMV (PaymentNo) diprioritaskan untuk render QR.
            'qris_payload' => 'QR-ABC',
            'qris_image_url' => 'https://sandbox.ipaymu.test/qris/QR-ABC',
        ]);

        $draftId = $response->json('draft_id');

        $draft = QrisOrder::findOrFail($draftId);
        $this->assertSame(QrisOrder::STATUS_PENDING, $draft->status);
        $this->assertSame(13000, $draft->jumlah);
        $this->assertSame('qris', $draft->metode_kode);
        $this->assertNotNull($draft->ipaymu_ref);
        // Payload EMV terpisah dari URL halaman bayar.
        $this->assertSame('QR-ABC', $draft->qris_payload);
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
     * (c2) Nota QRIS Default membawa diskon PER BARIS dari snapshot draft,
     * bukan diskon agregat. Nota tidak boleh menghitung diskon dua kali:
     * grand total harus sama dengan tagihan gateway, dan detail_produk
     * mencatat diskon tiap baris secara konsisten.
     */
    public function test_polling_paid_menyimpan_diskon_per_item_dari_snapshot(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/transaction' => Http::response($this->responsStatus('berhasil'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        // Snapshot: 2 x 5000 - 1500 = 8500 dibayar gateway.
        $draft = $this->buatDraft($admin, $produk, 2, 1500);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'paid']);

        $trx = Transaksi::firstOrFail();

        $this->assertSame(8500, $trx->grand_total, 'Grand total harus sama dengan tagihan gateway.');
        $this->assertSame(1500, (int) $trx->diskon, 'Diskon nota = diskon item, tidak dobel.');
        $this->assertSame(
            1500,
            (int) ($trx->items[0]['diskon'] ?? 0),
            'Diskon per baris tersimpan di detail_produk.'
        );
        $this->assertSame(
            8500,
            (int) ($trx->items[0]['total'] ?? 0),
            'Total per baris = subtotal - diskon.'
        );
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
     * F1: gateway tak terjangkau di store() → 503 terkendali, draft GAGAL,
     * bukan fatal 500.
     */
    public function test_store_gateway_tak_terjangkau_menandai_gagal_dan_503(): void
    {
        $this->konfigurasiGateway();

        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $admin = $this->admin();
        $produk = $this->produk();

        $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [['id' => $produk->id, 'qty' => 1]],
            'metode' => 'qris',
        ])->assertStatus(503)->assertJson(['success' => false]);

        $this->assertSame(1, QrisOrder::count());
        $this->assertSame(QrisOrder::STATUS_GAGAL, QrisOrder::firstOrFail()->status);
        $this->assertSame(0, Transaksi::count());
    }

    /**
     * F1: gateway tak terjangkau saat polling status() → 503 terkendali,
     * draft tetap pending agar bisa dicoba lagi.
     */
    public function test_polling_gateway_tak_terjangkau_503_dan_tetap_pending(): void
    {
        $this->konfigurasiGateway();

        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $admin = $this->admin();
        $produk = $this->produk();

        $draft = $this->buatDraft($admin, $produk, 1);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertStatus(503)
            ->assertJson(['status' => 'pending']);

        $this->assertSame(QrisOrder::STATUS_PENDING, $draft->refresh()->status);
        $this->assertSame(0, Transaksi::count());
    }

    /**
     * F2: harga DB berubah sejak draft dibuat → nominal nota tidak boleh beda
     * dari yang dibayar; draft ditandai gagal, tanpa nota.
     */
    public function test_polling_paid_tolak_bila_nominal_berubah(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/transaction' => Http::response($this->responsStatus('berhasil'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        // Draft dibuat saat harga 5000 (qty 2 => 10000).
        $draft = $this->buatDraft($admin, $produk, 2);

        // Harga berubah setelah draft, sebelum lunas.
        $produk->update(['harga_jual' => 6000]);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertStatus(422)
            ->assertJson(['status' => 'gagal']);

        $this->assertSame(0, Transaksi::count(), 'Nota tidak boleh dibuat dengan nominal berbeda.');
        $this->assertSame(QrisOrder::STATUS_GAGAL, $draft->refresh()->status);
        $this->assertSame(10, $produk->refresh()->stok, 'Stok tidak boleh berkurang.');
    }

    /**
     * F3: store() menolak sejak awal bila qty melebihi stok; tidak ada draft.
     */
    public function test_store_menolak_bila_stok_kurang(): void
    {
        $this->konfigurasiGateway();
        Http::fake();

        $admin = $this->admin();
        $produk = $this->produk(['stok' => 2]);

        $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [['id' => $produk->id, 'qty' => 5]],
            'metode' => 'qris',
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(0, QrisOrder::count(), 'Draft tidak boleh dibuat saat stok kurang.');
        Http::assertNothingSent();
    }

    /**
     * F3: stok habis saat lunas → draft gagal dengan alasan stok, tanpa nota
     * parsial.
     */
    public function test_polling_paid_gagal_bila_stok_kurang_saat_lunas(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/transaction' => Http::response($this->responsStatus('berhasil'), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 5000, 'stok' => 10]);

        $draft = $this->buatDraft($admin, $produk, 4);

        // Stok terkuras setelah draft dibuat.
        $produk->update(['stok' => 1]);

        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertStatus(422)
            ->assertJson(['status' => 'gagal'])
            ->assertJsonStructure(['status', 'alasan']);

        $this->assertSame(0, Transaksi::count(), 'Tidak boleh membuat nota parsial.');
        $this->assertSame(QrisOrder::STATUS_GAGAL, $draft->refresh()->status);
        $this->assertSame(1, $produk->refresh()->stok, 'Stok tidak berubah.');

        // Alasan tersimpan: polling ulang tetap menjelaskan kegagalannya.
        $this->actingAs($admin)
            ->getJson(route('transaksi.qris.status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'gagal'])
            ->assertJsonStructure(['status', 'alasan']);
    }

    /**
     * F5: diskon item melebihi subtotal → total tidak negatif (clamp).
     */
    public function test_diskon_melebihi_subtotal_ter_clamp(): void
    {
        $this->konfigurasiGateway();

        Http::fake([
            self::BASE.'/api/v2/payment/direct' => Http::response($this->responsQris(), 200),
        ]);

        $admin = $this->admin();
        $produk = $this->produk(['harga_jual' => 5000]);

        // Diskon 99.999 jauh melebihi subtotal 5.000 => jumlah 0 ditolak,
        // jadi pakai dua item: satu ter-clamp penuh, satu normal.
        $produk2 = $this->produk(['harga_jual' => 3000, 'nama_produk' => 'Teh QRIS']);

        $response = $this->actingAs($admin)->postJson(route('transaksi.qris'), [
            'keranjang' => [
                ['id' => $produk->id, 'qty' => 1, 'diskon' => 99999],
                ['id' => $produk2->id, 'qty' => 1, 'diskon' => 0],
            ],
            'metode' => 'qris',
        ])->assertOk();

        // Item 1: 5000 - clamp(99999 -> 5000) = 0; item 2: 3000 => total 3000.
        $response->assertJson(['success' => true, 'jumlah' => 3000]);

        $draft = QrisOrder::findOrFail($response->json('draft_id'));
        $this->assertSame(3000, $draft->jumlah);
        $this->assertSame(5000, $draft->keranjang['items'][0]['diskon'], 'Diskon di-clamp ke subtotal.');
        $this->assertSame(0, $draft->keranjang['items'][0]['total'], 'Total item tidak negatif.');
    }

    /**
     * F6: label metode transaksi lama tetap nama aslinya meski metode
     * dinonaktifkan (tidak jatuh ke ucfirst(kode)); daftarMetode() tetap
     * hanya berisi metode aktif.
     */
    public function test_label_metode_transaksi_lama_tetap_nama_asli_saat_nonaktif(): void
    {
        MetodeBayar::create([
            'nama' => 'Kartu Debit',
            'kode' => 'kartu-debit',
            'tipe' => MetodeBayar::TIPE_TUNAI,
            'aktif' => false,
        ]);

        $trx = Transaksi::create([
            'nomor_transaksi' => 'TRX-LABEL-1',
            'detail_produk' => [],
            'diskon' => 0,
            'grand_total' => 0,
            'bayar' => 0,
            'kembali' => 0,
            'metode_bayar' => 'kartu-debit',
        ]);

        $this->assertSame('Kartu Debit', $trx->label_metode);
        $this->assertArrayNotHasKey('kartu-debit', Transaksi::daftarMetode());
    }

    /**
     * F7: modal edit menampilkan gambar tersimpan (data-gambar) dan checkbox
     * "Hapus gambar"; endpoint update mengosongkan kolom gambar bila dicentang.
     */
    public function test_edit_metode_bisa_menghapus_gambar_tersimpan(): void
    {
        Storage::fake('public');

        MetodeBayar::firstOrCreate(
            ['kode' => 'qris'],
            ['nama' => 'QRIS (Default)', 'tipe' => MetodeBayar::TIPE_QRIS, 'aktif' => true, 'is_default' => true]
        );

        $admin = $this->admin();

        $metode = MetodeBayar::create([
            'nama' => 'QRIS Bank',
            'kode' => 'qris-bank',
            'tipe' => MetodeBayar::TIPE_QRIS,
            'aktif' => true,
            'gambar' => 'metode-bayar/qris-bank.png',
        ]);
        Storage::disk('public')->put($metode->gambar, 'x');

        // Halaman menampilkan thumbnail tersimpan + checkbox hapus.
        $this->actingAs($admin)
            ->get(route('master.metode-bayar'))
            ->assertOk()
            ->assertSee('data-gambar="'.asset('storage/'.$metode->gambar).'"', false)
            ->assertSee('name="hapus_gambar"', false)
            ->assertSee('Hapus gambar');

        // Update dengan checkbox hapus -> kolom gambar null, file terhapus.
        $this->actingAs($admin)
            ->put(route('master.metode-bayar.ubah', $metode), [
                'nama' => 'QRIS Bank',
                'tipe' => MetodeBayar::TIPE_QRIS,
                'hapus_gambar' => '1',
            ])
            ->assertRedirect(route('master.metode-bayar'));

        $this->assertNull($metode->refresh()->gambar);
        Storage::disk('public')->assertMissing('metode-bayar/qris-bank.png');
    }

    /**
     * Draft manual: keranjang + jumlah hasil hitung server.
     */
    private function buatDraft(User $admin, Stok $produk, int $qty, int $diskon = 0): QrisOrder
    {
        $subtotal = (int) $produk->harga_jual * $qty;
        $diskon = max(0, min($diskon, $subtotal));
        $jumlah = $subtotal - $diskon;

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
                    'subtotal' => $subtotal,
                    'diskon' => $diskon,
                    'total' => $jumlah,
                ]],
            ],
            'ipaymu_ref' => 'WRK-TEST-'.$produk->id,
            'qris_payload' => 'QRIS-PAYLOAD-'.$produk->id,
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
