<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\ChatbotPesan;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Fitur Chatbot Warungku: asisten AI tanya-jawab data warung aktif via
 * 9Router (tool-calling, read-only).
 *
 * Semua panggilan HTTP di-`Http::fake()` (tanpa jaringan). Session warung
 * aktif dipasang lewat guard `warung` seperti pola test tenant yang ada.
 */
class ChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'chatbot.base_url' => 'http://9router.test/v1',
            'chatbot.api_key' => 'kunci-uji',
            'chatbot.model' => 'orchestrator',
            'chatbot.timeout' => 45,
            'chatbot.max_putaran' => 6,
            'chatbot.riwayat' => 20,
            'chatbot.pesan_max' => 2000,
            'chatbot.tool_max' => 8000,
        ]);
    }

    // ---------- Helpers ----------

    private function teleponUnik(): string
    {
        do {
            $telepon = '62'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (
            DB::table('penggunas')->where('telepon', $telepon)->exists()
            || DB::table('warungs')->where('telepon', $telepon)->exists()
        );

        return $telepon;
    }

    private function namaWarungUnik(string $awalan = 'Warung Chatbot'): string
    {
        return $awalan.' '.bin2hex(random_bytes(4));
    }

    private function buatPengguna(array $atribut = []): Pengguna
    {
        return Pengguna::create(array_merge([
            'nama' => 'Pengguna Uji',
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
        ], $atribut));
    }

    private function buatWarung(array $atribut = []): Warung
    {
        return Warung::create(array_merge([
            'nama' => $this->namaWarungUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'email_terverifikasi' => false,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));
    }

    private function buatAkunPanel(Pengguna $pengguna, Warung $warung, string $peran = 'admin'): User
    {
        $dasar = 'uji-'.bin2hex(random_bytes(4));

        return User::withoutGlobalScope('warung')->create([
            'name' => $pengguna->nama,
            'username' => $dasar,
            'email' => $dasar.'@warung.local',
            'password' => 'rahasia123',
            'role' => $peran,
            'warung_id' => $warung->getKey(),
            'pengguna_id' => $pengguna->getKey(),
        ]);
    }

    private function lekatkan(Pengguna $pengguna, Warung $warung, string $peran = AnggotaWarung::PERAN_ADMIN): void
    {
        $pengguna->warungs()->attach($warung->getKey(), [
            'peran' => $peran,
            'status' => AnggotaWarung::STATUS_AKTIF,
        ]);
    }

    /**
     * Satu skenario lengkap: pengguna + warung + akun panel, dengan warung
     * aktif dipasang di sesi guard `warung`.
     *
     * @return array{pengguna: Pengguna, warung: Warung, akun: User}
     */
    private function buatPenggunaWarung(array $atributPengguna = [], string $peran = 'admin'): array
    {
        $pengguna = $this->buatPengguna($atributPengguna);
        $warung = $this->buatWarung();
        $this->lekatkan($pengguna, $warung, AnggotaWarung::PERAN_ADMIN);
        $akun = $this->buatAkunPanel($pengguna, $warung, $peran);

        $this->actingAs($warung, 'warung');
        $this->app['auth']->shouldUse('web');
        $this->actingAs($akun, 'web');

        return ['pengguna' => $pengguna, 'warung' => $warung, 'akun' => $akun];
    }

    private function buatProduk(int $warungId, string $nama, int $stok = 5): void
    {
        DB::table('stok')->insert([
            'warung_id' => $warungId,
            'nama_produk' => $nama,
            'barcode' => 'BC-'.bin2hex(random_bytes(4)),
            'satuan' => 'pcs',
            'kategori' => 'Umum',
            'harga_beli' => 10000,
            'harga_jual' => 12000,
            'stok' => $stok,
            'stok_minimal' => 1,
            // Kolom satuan kemasan di stok opsional; sisanya dibiarkan NULL.
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    private function buatTransaksi(int $warungId, int $userId, int $total): void
    {
        DB::table('transaksis')->insert([
            'warung_id' => $warungId,
            'user_id' => $userId,
            'nomor_transaksi' => 'TRX-'.bin2hex(random_bytes(4)),
            'detail_produk' => json_encode([[
                'id' => 1,
                'nama' => 'Produk Uji',
                'harga' => $total,
                'qty' => 1,
                'subtotal' => $total,
            ]]),
            'diskon' => 0,
            'grand_total' => $total,
            'bayar' => $total,
            'kembali' => 0,
            'metode_bayar' => 'tunai',
            'dikembalikan' => 0,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    private function pesanChatbot(int $warungId, int $penggunaId, string $peran, string $isi): ChatbotPesan
    {
        return ChatbotPesan::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'pengguna_id' => $penggunaId,
            'peran' => $peran,
            'isi' => $isi,
            'dibuat_pada' => Carbon::now()->subSecond(),
        ]);
    }

    private function fakeJawabanFinal(string $teks): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => $teks],
                ]],
            ], 200),
        ]);
    }

    // ---------- 1. Halaman 200 + label ----------

    public function test_halaman_chatbot_200_dan_label(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('Chatbot')
            ->assertSee('Asisten AI')
            ->assertSee('Jawaban bisa keliru');
    }

    // ---------- 2. Kirim sukses ----------

    public function test_kirim_sukses_menyimpan_user_dan_assistant(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('Penjualan hari ini Rp12.000.');

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Berapa penjualan hari ini?'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $pesans = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $pesans);
        $this->assertSame('user', $pesans[0]->peran);
        $this->assertSame('assistant', $pesans[1]->peran);
        $this->assertSame('Penjualan hari ini Rp12.000.', $pesans[1]->isi);

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('Penjualan hari ini Rp12.000.');
    }

    // ---------- 3. Tool ringkasan_warung dua tahap ----------

    public function test_tool_ringkasan_warung_dua_tahap(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->buatProduk((int) $s['warung']->getKey(), 'Produk Ringkasan', 3);
        $this->buatTransaksi((int) $s['warung']->getKey(), (int) $s['akun']->getKey(), 12000);

        $panggilan = 0;
        $bodyKedua = null;
        Http::fake(function (ClientRequest $request) use (&$panggilan, &$bodyKedua) {
            $panggilan++;

            if ($panggilan === 1) {
                return Http::response([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_ringkas',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'ringkasan_warung',
                                    'arguments' => '{}',
                                ],
                            ]],
                        ],
                    ]],
                ], 200);
            }

            $bodyKedua = $request->body();

            return Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Ringkasan sudah dibuat.'],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Ceritakan ringkasan warung'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertSame(2, $panggilan);
        $this->assertNotNull($bodyKedua);

        $dataKedua = json_decode((string) $bodyKedua, true);
        $pesanTool = collect($dataKedua['messages'] ?? [])
            ->firstWhere('role', 'tool');

        $this->assertNotNull($pesanTool, 'Pesan role tool harus ada di tahap kedua.');
        $this->assertSame('call_ringkas', $pesanTool['tool_call_id'] ?? null);
        $this->assertStringContainsString((string) $s['warung']->nama, (string) ($pesanTool['content'] ?? ''));
        $this->assertStringContainsString('12000', (string) ($pesanTool['content'] ?? ''));
        $this->assertDatabaseHas('chatbot_pesans', [
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'peran' => 'assistant',
            'isi' => 'Ringkasan sudah dibuat.',
        ]);
    }

    // ---------- 4. Payload aman (tanpa data warung lain & tanpa hash) ----------

    public function test_payload_aman_tidak_memuat_warung_lain_atau_hash(): void
    {
        $s = $this->buatPenggunaWarung();

        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Rahasia Lain')]);
        $this->buatProduk((int) $warungLain->getKey(), 'PRODUK-RAHASIA-LAIN-XYZ', 9);
        $this->buatTransaksi((int) $warungLain->getKey(), (int) $s['akun']->getKey(), 987654);

        $bodyPeriksa = null;
        Http::fake(function (ClientRequest $request) use (&$bodyPeriksa) {
            $bodyPeriksa = $request->body();

            return Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Aman.'],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Halo, tampilkan stok saya'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertNotNull($bodyPeriksa);
        $this->assertStringNotContainsString('PRODUK-RAHASIA-LAIN-XYZ', $bodyPeriksa);
        $this->assertStringNotContainsString('987654', $bodyPeriksa);
        $this->assertStringNotContainsString('password', $bodyPeriksa);
        $this->assertStringNotContainsString('$2y$', $bodyPeriksa);
        $this->assertStringNotContainsString('rahasia123', $bodyPeriksa);
    }

    // ---------- 5. baca_tabel tolak non-whitelist ----------

    public function test_baca_tabel_menolak_non_whitelist(): void
    {
        $s = $this->buatPenggunaWarung();

        $kontenTool = null;
        Http::fake(function (ClientRequest $request) use (&$kontenTool) {
            $data = json_decode($request->body(), true);
            $pesanTool = collect($data['messages'] ?? [])
                ->firstWhere('role', 'tool');

            if ($pesanTool !== null) {
                $kontenTool = (string) ($pesanTool['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Tabel itu tidak diizinkan.'],
                    ]],
                ], 200);
            }

            return Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_tol',
                            'type' => 'function',
                            'function' => [
                                'name' => 'baca_tabel',
                                'arguments' => '{"tabel":"migrations","limit":5}',
                            ],
                        ]],
                    ],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Baca tabel migrations'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertNotNull($kontenTool);
        $this->assertStringContainsString('galat', $kontenTool);
        $this->assertStringContainsString('Tabel tidak diizinkan', $kontenTool);
    }

    // ---------- 6. baca_tabel users tersensor ----------

    public function test_baca_tabel_users_tersensor(): void
    {
        $s = $this->buatPenggunaWarung();

        $kontenTool = null;
        Http::fake(function (ClientRequest $request) use (&$kontenTool) {
            $data = json_decode($request->body(), true);
            $pesanTool = collect($data['messages'] ?? [])
                ->firstWhere('role', 'tool');

            if ($pesanTool !== null) {
                $kontenTool = (string) ($pesanTool['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Daftar anggota sudah aman.'],
                    ]],
                ], 200);
            }

            return Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => [
                                'name' => 'baca_tabel',
                                'arguments' => '{"tabel":"users","limit":5}',
                            ],
                        ]],
                    ],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Siapa saja anggota warung saya?'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertNotNull($kontenTool);
        $this->assertStringContainsString('users', $kontenTool);
        $this->assertStringNotContainsString('password', $kontenTool);
        $this->assertStringNotContainsString('google_id', $kontenTool);
        $this->assertStringNotContainsString('remember_token', $kontenTool);
        $this->assertStringNotContainsString('$2y$', $kontenTool);
    }

    // ---------- 7. Isolasi tenant baca_tabel ----------

    public function test_baca_tabel_tenant_terisolasi(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->buatProduk((int) $s['warung']->getKey(), 'PRODUK-MILIK-SENDIRI-AAA', 4);

        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain Isolasi')]);
        $this->buatProduk((int) $warungLain->getKey(), 'PRODUK-WARUNG-LAIN-BBB', 7);
        $this->buatTransaksi((int) $warungLain->getKey(), (int) $s['akun']->getKey(), 555000111);

        $kontenTool = null;
        Http::fake(function (ClientRequest $request) use (&$kontenTool) {
            $data = json_decode($request->body(), true);
            $pesanTool = collect($data['messages'] ?? [])
                ->firstWhere('role', 'tool');

            if ($pesanTool !== null) {
                $kontenTool = (string) ($pesanTool['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Stok sudah diperiksa.'],
                    ]],
                ], 200);
            }

            return Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_iso',
                            'type' => 'function',
                            'function' => [
                                'name' => 'baca_tabel',
                                'arguments' => '{"tabel":"stok","limit":10}',
                            ],
                        ]],
                    ],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Tampilkan daftar stok saya'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertNotNull($kontenTool);
        $this->assertStringContainsString('PRODUK-MILIK-SENDIRI-AAA', $kontenTool);
        $this->assertStringNotContainsString('PRODUK-WARUNG-LAIN-BBB', $kontenTool);
        $this->assertStringNotContainsString('555000111', $kontenTool);
    }

    // ---------- 8. Gateway gagal ----------

    public function test_gateway_gagal_pesan_ramah_user_tersimpan_tanpa_assistant(): void
    {
        $s = $this->buatPenggunaWarung();

        Http::fake(['*' => Http::response('error', 500)]);

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Berapa penjualan hari ini?'])
            ->assertRedirect(route('chatbot.index'))
            ->assertSessionHas('error', 'Asisten AI sedang tidak bisa dihubungi. Coba lagi sebentar lagi.');

        $this->assertDatabaseHas('chatbot_pesans', [
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'peran' => 'user',
            'isi' => 'Berapa penjualan hari ini?',
        ]);

        $jumlahAssistant = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->where('peran', 'assistant')
            ->count();

        $this->assertSame(0, $jumlahAssistant, 'Tidak boleh ada pesan assistant palsu saat gateway gagal.');
    }

    // ---------- 9. Batas 6 putaran ----------

    public function test_loop_berhenti_setelah_enam_putaran(): void
    {
        $s = $this->buatPenggunaWarung();

        $panggilan = 0;
        Http::fake(function (ClientRequest $request) use (&$panggilan) {
            $panggilan++;

            return Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_loop_'.$panggilan,
                            'type' => 'function',
                            'function' => [
                                'name' => 'ringkasan_warung',
                                'arguments' => '{}',
                            ],
                        ]],
                    ],
                ]],
            ], 200);
        });

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => 'Terus panggil alat tanpa henti'])
            ->assertRedirect(route('chatbot.index') . '#bawah');

        $this->assertSame(6, $panggilan, 'Loop harus berhenti tepat setelah 6 putaran.');

        $this->assertDatabaseHas('chatbot_pesans', [
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'peran' => 'assistant',
            'isi' => 'Saya belum sampai pada jawaban. Coba pertanyaan yang lebih spesifik.',
        ]);
    }

    // ---------- 10. Hapus milik sendiri ----------

    public function test_hapus_hanya_milik_sendiri_di_warung_aktif(): void
    {
        $s = $this->buatPenggunaWarung();

        $rekan = $this->buatPengguna(['nama' => 'Rekan Sekala']);
        $this->lekatkan($rekan, $s['warung'], AnggotaWarung::PERAN_KASIR);

        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain Hapus')]);
        $this->lekatkan($s['pengguna'], $warungLain, AnggotaWarung::PERAN_ADMIN);

        $milikSaya = $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Pesan milik saya');
        $milikRekan = $this->pesanChatbot((int) $s['warung']->getKey(), (int) $rekan->getKey(), 'user', 'Pesan milik rekan');
        $diWarungLain = $this->pesanChatbot((int) $warungLain->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Pesan saya di warung lain');

        $this->actingAs($s['akun'], 'web')
            ->delete(route('chatbot.hapus'))
            ->assertRedirect(route('chatbot.index'))
            ->assertSessionHas('success');

        $this->assertNull(
            ChatbotPesan::withoutGlobalScope('warung')->find($milikSaya->getKey()),
            'Pesan milik sendiri di warung aktif harus terhapus.'
        );
        $this->assertNotNull(
            ChatbotPesan::withoutGlobalScope('warung')->find($milikRekan->getKey()),
            'Pesan pengguna lain di warung sama tidak boleh terhapus.'
        );
        $this->assertNotNull(
            ChatbotPesan::withoutGlobalScope('warung')->find($diWarungLain->getKey()),
            'Pesan sendiri di warung lain tidak boleh terhapus.'
        );
    }

    // ---------- 11. Validasi ----------

    public function test_validasi_pesan_kosong_dan_terlalu_panjang(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('Tidak dipakai.');

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => '   '])
            ->assertRedirect(route('chatbot.index'))
            ->assertSessionHasErrors('pesan');

        $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim'), ['pesan' => str_repeat('a', 2001)])
            ->assertRedirect(route('chatbot.index'))
            ->assertSessionHasErrors('pesan');

        $jumlah = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->count();

        $this->assertSame(0, $jumlah, 'Pesan tidak valid tidak boleh tersimpan.');
    }

    // ---------- 12. Tanpa rahasia di UI/kode ----------

    public function test_tidak_ada_rahasia_di_view_dan_controller(): void
    {
        $view = file_get_contents(resource_path('views/chatbot/index.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/ChatbotController.php'));
        $service = file_get_contents(app_path('Services/ChatbotService.php'));
        $data = file_get_contents(app_path('Services/ChatbotData.php'));

        foreach ([$view, $controller, $service, $data] as $isi) {
            $this->assertFalse(str_contains($isi, 'Maine-S01'));
        }

        $this->assertFalse(str_contains($view, 'CHATBOT_API_KEY'));
        $this->assertFalse(str_contains($view, '127.0.0.1'));
        $this->assertFalse(str_contains($controller, '127.0.0.1'));
        $this->assertFalse(str_contains($service, '127.0.0.1'));
        $this->assertStringContainsString("config('chatbot.api_key')", $service);
    }

    // ---------- 13. Gelembung tampil di panel, menu sidebar dihapus ----------

    public function test_gelembung_tampil_di_halaman_panel_dan_menu_sidebar_dihapus(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('chatbot-gelembung', false)
            ->assertSee('chatbot-panel', false)
            ->assertDontSee('href="'.route('chatbot.index').'"', false);
    }

    // ---------- 14. Gelembung tidak tampil di halaman chatbot ----------

    public function test_gelembung_tidak_tampil_di_halaman_chatbot(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertDontSee('chatbot-gelembung', false);
    }

    // ---------- 15. Kirim JSON ----------

    public function test_kirim_json_menyimpan_dan_mengembalikan_dua_pesan(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('Penjualan hari ini Rp12.000.');

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Berapa penjualan hari ini?'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'pesans')
            ->assertJsonPath('pesans.0.peran', 'user')
            ->assertJsonPath('pesans.1.peran', 'assistant')
            ->assertJsonPath('pesans.1.isi', 'Penjualan hari ini Rp12.000.');

        $jumlah = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->count();

        $this->assertSame(2, $jumlah);
    }

    // ---------- 16. Kirim JSON pesan kosong ----------

    public function test_kirim_json_pesan_kosong_422(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => '   '])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    // ---------- 17. Riwayat JSON dan hapus JSON ----------

    public function test_riwayat_json_dan_hapus_json(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Halo riwayat');

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.riwayat'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pesans.0.isi', 'Halo riwayat');

        $this->actingAs($s['akun'], 'web')
            ->deleteJson(route('chatbot.hapus'))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $jumlah = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->count();

        $this->assertSame(0, $jumlah);
    }
}
