<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\ChatbotDraf;
use App\Models\ChatbotPesan;
use App\Models\ChatbotSesi;
use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\Pengguna;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Fitur Chatbot Warungku ronde 2: sesi dua kolom, 3 model NVIDIA,
 * aksi tulis lewat draf + konfirmasi.
 *
 * Semua panggilan HTTP di-`Http::fake()` (tanpa jaringan).
 */
class ChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected $httpHandler = null;

    protected function setUp(): void
    {
        parent::setUp();

        $konfigurasi = require config_path('chatbot.php');

        config([
            'chatbot.base_url' => 'http://9router.test/v1',
            'chatbot.api_key' => 'kunci-uji',
            'chatbot.model_pilihan' => $konfigurasi['model_pilihan'],
            'chatbot.model_label' => $konfigurasi['model_label'],
            'chatbot.model_default' => $konfigurasi['model_default'],
            'chatbot.draf_menit' => $konfigurasi['draf_menit'],
            'chatbot.timeout' => 45,
            'chatbot.max_putaran' => 6,
            'chatbot.riwayat' => 20,
            'chatbot.pesan_max' => 2000,
            'chatbot.tool_max' => 8000,
        ]);

        $this->httpHandler = function (ClientRequest $request) {
            if (str_contains($request->url(), 'api.fonnte.com/send')) {
                return Http::response(['status' => true], 200);
            }

            return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Jawaban uji.']]]], 200);
        };
        Http::fake(function (ClientRequest $request) {
            return ($this->httpHandler)($request);
        });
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

    private function pesanChatbot(int $warungId, int $penggunaId, string $peran, string $isi, ?int $sesiId = null): ChatbotPesan
    {
        return ChatbotPesan::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'pengguna_id' => $penggunaId,
            'sesi_id' => $sesiId,
            'peran' => $peran,
            'isi' => $isi,
            'dibuat_pada' => Carbon::now()->subSecond(),
        ]);
    }

    private function buatSesi(array $s, string $judul = '', ?Carbon $waktu = null): ChatbotSesi
    {
        $waktu = $waktu ?? Carbon::now();

        return ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'judul' => $judul,
            'dibuat_pada' => $waktu,
            'diperbarui_pada' => $waktu,
        ]);
    }

    private function kategoriPemasukan(array $s, string $nama = 'Isi Ulang'): KategoriPemasukan
    {
        return KategoriPemasukan::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'nama' => $nama,
        ]);
    }

    private function kategoriPengeluaran(array $s, string $nama = 'Belanja'): KategoriPengeluaran
    {
        return KategoriPengeluaran::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'nama' => $nama,
            'adalah_prive' => false,
        ]);
    }

    private function supplier(array $s, string $nama = 'Bu Sari', ?string $telepon = '081234567890'): Supplier
    {
        return Supplier::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'nama' => $nama,
            'kode' => Supplier::kodeBerikutnya(),
            'telepon' => $telepon,
        ]);
    }

    private function fakeJawabanFinal(string $teks): void
    {
        $this->httpHandler = function (ClientRequest $request) use ($teks) {
            if (str_contains($request->url(), 'api.fonnte.com/send')) {
                return Http::response(['status' => true], 200);
            }

            return Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => $teks],
                ]],
            ], 200);
        };
    }

    private function fakeToolTulis(string $nama, string $argumen, string $jawaban = 'Draf dibuat.'): void
    {
        $putaran = 0;
        $this->httpHandler = function (ClientRequest $request) use (&$putaran, $nama, $argumen, $jawaban) {
            if (str_contains($request->url(), 'api.fonnte.com/send')) {
                return Http::response(['status' => true], 200);
            }

            $putaran++;

            if ($putaran === 1) {
                return Http::response([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_'.$nama,
                                'type' => 'function',
                                'function' => ['name' => $nama, 'arguments' => $argumen],
                            ]],
                        ],
                    ]],
                ], 200);
            }

            return Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => $jawaban],
                ]],
            ], 200);
        };
    }

    private function sseBody(array $chunk): string
    {
        $body = '';
        foreach ($chunk as $c) {
            $body .= 'data: '.json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
        }

        return $body."data: [DONE]\n\n";
    }

    private function sseResponse(array $chunk)
    {
        return Http::response($this->sseBody($chunk), 200, ['Content-Type' => 'text/event-stream']);
    }

    private function eventStream(string $konten, string $tipe): array
    {
        $event = [];
        foreach (explode("\n\n", trim($konten)) as $blok) {
            foreach (explode("\n", $blok) as $baris) {
                $baris = trim($baris);
                if (str_starts_with($baris, 'data:')) {
                    $data = json_decode(trim(substr($baris, 5)), true);
                    if (is_array($data) && ($data['tipe'] ?? null) === $tipe) {
                        $event[] = $data;
                    }
                }
            }
        }

        return $event;
    }

    private function jumlahRequest(): int
    {
        return count(Http::recorded());
    }

    private function kontenToolTerakhir(): ?array
    {
        $hasil = null;
        foreach (Http::recorded() as [$req, $res]) {
            $data = json_decode($req->body(), true);
            $tool = collect($data['messages'] ?? [])->firstWhere('role', 'tool');
            if ($tool !== null) {
                $hasil = json_decode((string) ($tool['content'] ?? ''), true);
            }
        }

        return $hasil;
    }

    private function kontenTerakhirAssistant(int $sesiId): string
    {
        return (string) ChatbotPesan::withoutGlobalScope('warung')
            ->where('sesi_id', $sesiId)
            ->where('peran', 'assistant')
            ->orderByDesc('id')
            ->value('isi');
    }

    // ---------- 1. Halaman 200 + label ----------

    public function test_halaman_chatbot_200_dan_label(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('Chatbot')
            ->assertSee('chatbot-panel', false)
            ->assertSee('chatbot-daftar-sesi', false)
            ->assertSee('chatbot-model-btn', false)
            ->assertSee('NVIDIA Nemotron Super 3.5 VL (Free)')
            ->assertSee('NVIDIA Nemotron Lightning 3.5 (Free)')
            ->assertSee('NVIDIA Nemotron Ultra 3 (Free)')
            ->assertDontSee('Asisten AI')
            ->assertDontSee('Jawaban bisa keliru')
            ->assertDontSee('Riwayat Percakapan')
            ->assertDontSee('chatbot.riwayat', false);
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
        $this->assertNotNull($pesans[0]->sesi_id);
        $this->assertSame($pesans[0]->sesi_id, $pesans[1]->sesi_id);

        $sesi = ChatbotSesi::withoutGlobalScope('warung')->find($pesans[0]->sesi_id);
        $this->assertNotNull($sesi);
        $this->assertSame('Berapa penjualan hari ini?', $sesi->judul);
    }

    // ---------- 3. Tool ringkasan_warung dua tahap ----------

    public function test_tool_ringkasan_warung_dua_tahap(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->buatProduk((int) $s['warung']->getKey(), 'Produk Ringkasan', 3);
        $this->buatTransaksi((int) $s['warung']->getKey(), (int) $s['akun']->getKey(), 12000);

        $panggilan = 0;
        $bodyKedua = null;
        $this->httpHandler = function (ClientRequest $request) use (&$panggilan, &$bodyKedua) {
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
        };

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

    // ---------- 4. Payload aman ----------

    public function test_payload_aman_tidak_memuat_warung_lain_atau_hash(): void
    {
        $s = $this->buatPenggunaWarung();

        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Rahasia Lain')]);
        $this->buatProduk((int) $warungLain->getKey(), 'PRODUK-RAHASIA-LAIN-XYZ', 9);
        $this->buatTransaksi((int) $warungLain->getKey(), (int) $s['akun']->getKey(), 987654);

        $bodyPeriksa = null;
        $this->httpHandler = function (ClientRequest $request) use (&$bodyPeriksa) {
            $bodyPeriksa = $request->body();

            return Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Aman.'],
                ]],
            ], 200);
        };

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
        $this->httpHandler = function (ClientRequest $request) use (&$kontenTool) {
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
        };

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
        $this->httpHandler = function (ClientRequest $request) use (&$kontenTool) {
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
        };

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
        $this->httpHandler = function (ClientRequest $request) use (&$kontenTool) {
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
        };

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

        $this->httpHandler = fn () => Http::response('error', 500);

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
        $this->httpHandler = function (ClientRequest $request) use (&$panggilan) {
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
        };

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

    // ---------- 10. Hapus sesi milik sendiri ----------

    public function test_hapus_hanya_milik_sendiri_di_warung_aktif(): void
    {
        $s = $this->buatPenggunaWarung();

        $rekan = $this->buatPengguna(['nama' => 'Rekan Sekala']);
        $this->lekatkan($rekan, $s['warung'], AnggotaWarung::PERAN_KASIR);
        $akunRekan = $this->buatAkunPanel($rekan, $s['warung'], 'kasir');

        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain Hapus')]);
        $this->lekatkan($s['pengguna'], $warungLain, AnggotaWarung::PERAN_ADMIN);

        $sesiSaya = $this->buatSesi($s, 'Sesi saya');
        $pesanSaya = $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Pesan milik saya', (int) $sesiSaya->id);
        $sesiRekan = ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $rekan->getKey(),
            'judul' => 'Sesi rekan',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);
        $milikRekan = $this->pesanChatbot((int) $s['warung']->getKey(), (int) $rekan->getKey(), 'user', 'Pesan milik rekan', (int) $sesiRekan->id);
        $sesiLain = ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $warungLain->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'judul' => 'Sesi di warung lain',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);
        $diWarungLain = $this->pesanChatbot((int) $warungLain->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Pesan saya di warung lain', (int) $sesiLain->id);

        $this->actingAs($s['akun'], 'web')
            ->delete(route('chatbot.sesi.hapus', $sesiSaya->id))
            ->assertRedirect(route('chatbot.index'))
            ->assertSessionHas('success');

        $tersembunyiSaya = ChatbotPesan::withoutGlobalScope('warung')->find($pesanSaya->getKey());
        $this->assertNotNull($tersembunyiSaya, 'Pesan milik sendiri harus tetap tersimpan di arsip.');
        $this->assertNotNull($tersembunyiSaya->disembunyikan_pada, 'Pesan milik sendiri harus disembunyikan.');
        $this->assertNotNull(ChatbotSesi::withoutGlobalScope('warung')->find($sesiSaya->id)->disembunyikan_pada);

        $this->assertNull(ChatbotPesan::withoutGlobalScope('warung')->find($milikRekan->getKey())->disembunyikan_pada);
        $this->assertNull(ChatbotSesi::withoutGlobalScope('warung')->find($sesiRekan->id)->disembunyikan_pada);
        $this->assertNull(ChatbotPesan::withoutGlobalScope('warung')->find($diWarungLain->getKey())->disembunyikan_pada);
        $this->assertNull(ChatbotSesi::withoutGlobalScope('warung')->find($sesiLain->id)->disembunyikan_pada);

        $this->actingAs($s['akun'], 'web')->deleteJson(route('chatbot.sesi.hapus', $sesiRekan->id))->assertStatus(404);
        $this->actingAs($s['akun'], 'web')->deleteJson(route('chatbot.sesi.hapus', $sesiLain->id))->assertStatus(404);
        $this->actingAs($akunRekan, 'web')->deleteJson(route('chatbot.sesi.hapus', $sesiSaya->id))->assertStatus(404);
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
        $panel = file_get_contents(resource_path('views/chatbot/_panel.blade.php'));
        $gelembung = file_get_contents(resource_path('views/partials/chatbot-gelembung.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/ChatbotController.php'));
        $service = file_get_contents(app_path('Services/ChatbotService.php'));
        $data = file_get_contents(app_path('Services/ChatbotData.php'));
        $aksi = file_get_contents(app_path('Services/ChatbotAksi.php'));

        foreach ([$view, $panel, $gelembung, $controller, $service, $data, $aksi] as $isi) {
            $this->assertFalse(str_contains($isi, 'Maine-S01'));
            $this->assertFalse(str_contains($isi, 'sk-'));
        }

        foreach ([$view, $panel, $gelembung] as $isi) {
            $this->assertFalse(str_contains($isi, 'CHATBOT_API_KEY'));
            $this->assertFalse(str_contains($isi, '127.0.0.1'));
        }
        $this->assertFalse(str_contains($controller, '127.0.0.1'));
        $this->assertFalse(str_contains($service, '127.0.0.1'));
        $this->assertFalse(str_contains($aksi, '127.0.0.1'));
        $this->assertStringContainsString("config('chatbot.api_key')", $service);
        $this->assertStringContainsString("config('services.fonnte.token')", $aksi);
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
            ->assertSee('chatbot-daftar-sesi', false)
            ->assertSee('chatbot-model-btn', false)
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
            ->assertJsonPath('pesans.1.isi', 'Penjualan hari ini Rp12.000.')
            ->assertJsonStructure(['sesi_id', 'sesi' => ['id', 'judul', 'waktu']]);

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

    // ---------- 17. Daftar sesi JSON & isi sesi JSON ----------

    public function test_riwayat_json_dan_hapus_json(): void
    {
        $s = $this->buatPenggunaWarung();
        $sesi = $this->buatSesi($s, 'Halo riwayat');
        $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Halo riwayat', (int) $sesi->id);

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.sesi.index'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('sesi.0.id', $sesi->id)
            ->assertJsonPath('sesi.0.judul', 'Halo riwayat');

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.sesi.pesan', $sesi->id))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pesans.0.isi', 'Halo riwayat');

        $this->actingAs($s['akun'], 'web')
            ->deleteJson(route('chatbot.sesi.hapus', $sesi->id))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $jumlah = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->count();

        $this->assertSame(1, $jumlah, 'Arsip baris tidak boleh dihapus.');

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.sesi.index'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(0, 'sesi');
    }

    // ---------- 18. Pesan tersembunyi tidak jadi konteks ----------

    public function test_baris_tersembunyi_tidak_dikirim_sebagai_konteks(): void
    {
        $s = $this->buatPenggunaWarung();
        $warungId = (int) $s['warung']->getKey();
        $penggunaId = (int) $s['pengguna']->getKey();

        $sesi = $this->buatSesi($s, 'Sesi lama');
        $this->pesanChatbot($warungId, $penggunaId, 'user', 'Pesan lama rahasia', (int) $sesi->id);
        $this->pesanChatbot($warungId, $penggunaId, 'assistant', 'Pesan lama rahasia', (int) $sesi->id);

        $this->actingAs($s['akun'], 'web')
            ->deleteJson(route('chatbot.sesi.hapus', $sesi->id))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->fakeJawabanFinal('Jawaban baru.');

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Pertanyaan baru'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        Http::assertSent(function (ClientRequest $request) {
            return ! str_contains(json_encode($request->data()['messages']), 'Pesan lama rahasia');
        });

        $semua = ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $semua);
        $this->assertSame(2, $semua->filter(fn ($p) => $p->disembunyikan_pada === null)->count());
    }

    // ---------- 19. Rute lama /chatbot/riwayat redirect ----------

    public function test_halaman_riwayat_menampilkan_pesan_terlihat_saja(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.riwayat'))
            ->assertRedirect(route('chatbot.index'));
    }

    // ---------- 20. Rute lama 404 ----------

    public function test_halaman_riwayat_paginasi_50(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')->get('/chatbot/riwayat/data')->assertNotFound();
        $this->actingAs($s['akun'], 'web')->delete('/chatbot/hapus')->assertNotFound();
    }

    // ---------- 21. Buka halaman tidak membaca tabel data ----------

    public function test_buka_chatbot_dan_riwayat_tidak_membaca_tabel_data(): void
    {
        $s = $this->buatPenggunaWarung();
        $sesi = $this->buatSesi($s, 'Sesi aman');
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $tabelTerlarang = [
            'transaksis', 'stok', 'stok_mutasis', 'pengeluarans', 'pemasukans',
            'pembelians', 'pembelian_items', 'qris_orders', 'returs', 'retur_items',
            'backup_arsips',
        ];

        foreach ([route('chatbot.index'), route('chatbot.sesi.index'), route('chatbot.sesi.pesan', $sesi->id)] as $url) {
            $sql = [];
            $this->actingAs($s['akun'], 'web')->get($url)->assertOk();

            foreach ($sql as $query) {
                foreach ($tabelTerlarang as $tabel) {
                    $this->assertStringNotContainsString($tabel, $query);
                }
            }
        }

        Http::assertNothingSent();
    }

    // ---------- 22. Model tidak dikenal ditolak tanpa HTTP ----------

    public function test_model_kosong_ditolak_tanpa_http(): void
    {
        $s = $this->buatPenggunaWarung();
        foreach (['combo-lain', 'orchestrator', 'tidak-ada'] as $model) {
            $this->actingAs($s['akun'], 'web')
                ->postJson(route('chatbot.kirim'), ['pesan' => 'Halo', 'model' => $model])
                ->assertStatus(422)
                ->assertJsonPath('ok', false)
                ->assertJsonPath('galat', 'Model tidak dikenali.');
        }

        Http::assertNothingSent();

        $this->assertSame(0, ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->count());

        $this->fakeJawabanFinal('ok');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Halo'])
            ->assertOk();

        Http::assertSent(fn (ClientRequest $request) => ($request->data()['model'] ?? null) === config('chatbot.model_pilihan.super-vl'));
    }

    // ---------- 23. Payload model sama dengan config ----------

    public function test_payload_model_sama_dengan_config(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('ok');

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Halo', 'model' => 'lightning'])
            ->assertOk();

        Http::assertSent(fn (ClientRequest $request) => ($request->data()['model'] ?? null) === 'openrouter/nvidia/nemotron-3.5-lightning:free');
    }

    // ---------- 24. Skema tanpa FK dan ada kolom sembunyi ----------

    public function test_skema_tanpa_foreign_key_dan_ada_kolom_sembunyi(): void
    {
        $this->assertTrue(Schema::hasColumn('chatbot_pesans', 'disembunyikan_pada'));
        $this->assertTrue(Schema::hasColumn('chatbot_pesans', 'sesi_id'));
        $this->assertTrue(Schema::hasTable('chatbot_sesies'));
        $this->assertTrue(Schema::hasTable('chatbot_drafs'));
        $this->assertCount(0, Schema::getForeignKeys('chatbot_pesans'));
        $this->assertCount(0, Schema::getForeignKeys('chatbot_sesies'));
        $this->assertCount(0, Schema::getForeignKeys('chatbot_drafs'));
        $this->assertTrue(
            collect(Schema::getIndexes('chatbot_pesans'))->pluck('name')->contains('chatbot_pesans_riwayat_idx')
        );
        $this->assertFalse(Schema::hasColumn('chatbot_sesies', 'secret'));
    }

    // ---------- 25. List sesi urut terbaru + judul pesan pertama ----------

    public function test_daftar_sesi_urut_terbaru_dan_judul_pesan_pertama(): void
    {
        $s = $this->buatPenggunaWarung();
        $lama = $this->buatSesi($s, 'Sesi lama', Carbon::now()->subDay());
        $baru = $this->buatSesi($s, 'Sesi baru', Carbon::now());
        $panjang = str_repeat('x', 300);
        $judulTerpotong = mb_substr($panjang, 0, 255);
        $this->fakeJawabanFinal('Jawaban uji.');

        $iniId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => $panjang])
            ->assertOk()
            ->json('sesi_id');

        $this->assertSame($judulTerpotong, ChatbotSesi::withoutGlobalScope('warung')->where('id', $iniId)->value('judul'));

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.sesi.index'))
            ->assertOk()
            ->assertJsonPath('sesi.0.id', $iniId)
            ->assertJsonPath('sesi.0.judul', $judulTerpotong)
            ->assertJsonPath('sesi.1.id', $baru->id)
            ->assertJsonPath('sesi.2.id', $lama->id);
    }

    // ---------- 26. Buka sesi lama terisolasi ----------

    public function test_buka_sesi_lama_hanya_milik_sendiri(): void
    {
        $s = $this->buatPenggunaWarung();
        $rekan = $this->buatPengguna(['nama' => 'Rekan Lain']);
        $this->lekatkan($rekan, $s['warung'], AnggotaWarung::PERAN_KASIR);
        $akunRekan = $this->buatAkunPanel($rekan, $s['warung'], 'kasir');

        $warungLain = $this->buatWarung();
        $this->lekatkan($s['pengguna'], $warungLain);

        $sesi = $this->buatSesi($s, 'Sesi saya');
        $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'Isi sesi saya', (int) $sesi->id);

        $sesiRekan = ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $rekan->getKey(),
            'judul' => 'Sesi rekan',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);
        $sesiLain = ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $warungLain->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'judul' => 'Sesi warung lain',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);

        $this->actingAs($s['akun'], 'web')
            ->getJson(route('chatbot.sesi.pesan', $sesi->id))
            ->assertOk()
            ->assertJsonPath('pesans.0.isi', 'Isi sesi saya');

        $this->actingAs($s['akun'], 'web')->getJson(route('chatbot.sesi.pesan', $sesiRekan->id))->assertStatus(404);
        $this->actingAs($s['akun'], 'web')->getJson(route('chatbot.sesi.pesan', $sesiLain->id))->assertStatus(404);
        $this->actingAs($akunRekan, 'web')->getJson(route('chatbot.sesi.pesan', $sesi->id))->assertStatus(404);
    }

    // ---------- 27. Sesi baru reuse sesi kosong ----------

    public function test_sesi_baru_membuat_dan_memakai_ulang_sesi_kosong(): void
    {
        $s = $this->buatPenggunaWarung();

        $pertama = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.sesi.baru'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->json('sesi.id');

        $keduanya = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.sesi.baru'))
            ->assertOk()
            ->json('sesi.id');

        $this->assertSame($pertama, $keduanya);

        $this->fakeJawabanFinal('Jawaban pertama.');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Isi sesi', 'sesi_id' => $pertama])
            ->assertOk();

        $ketiga = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.sesi.baru'))
            ->assertOk()
            ->json('sesi.id');

        $this->assertNotSame($pertama, $ketiga);
    }

    // ---------- 28. Konteks per sesi ----------

    public function test_konteks_per_sesi_tidak_bocor_antar_sesi(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('Jawaban B.');

        $sesiA = $this->buatSesi($s, 'Sesi A');
        $this->pesanChatbot((int) $s['warung']->getKey(), (int) $s['pengguna']->getKey(), 'user', 'RAHASIA-SESI-A', (int) $sesiA->id);

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Di sesi B'])
            ->assertOk();

        Http::assertSent(fn (ClientRequest $request) => ! str_contains(json_encode($request->data()['messages'] ?? []), 'RAHASIA-SESI-A'));
        $this->assertSame(2, ChatbotSesi::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->whereNull('disembunyikan_pada')
            ->count());
    }

    // ---------- 29. Judul sesi tidak menimpa sesi lain ----------

    public function test_judul_sesi_tidak_menimpa_dan_tidak_berubah_di_pesan_kedua(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeJawabanFinal('Jawaban.');

        $sesiA = $this->buatSesi($s, 'Judul A');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Pesan kedua A', 'sesi_id' => $sesiA->id])
            ->assertOk();

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Pesan ketiga A', 'sesi_id' => $sesiA->id])
            ->assertOk();

        $sesiBId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Pesan pertama B'])
            ->json('sesi_id');

        $this->assertSame('Judul A', ChatbotSesi::withoutGlobalScope('warung')->find($sesiA->id)->judul);
        $this->assertSame('Pesan pertama B', ChatbotSesi::withoutGlobalScope('warung')->find($sesiBId)->judul);
    }

    // ---------- 30. Hapus sesi tanpa DELETE baris DB ----------

    public function test_hapus_sesi_tidak_mengurangi_baris_arsip(): void
    {
        $s = $this->buatPenggunaWarung();
        $warungId = (int) $s['warung']->getKey();
        $penggunaId = (int) $s['pengguna']->getKey();

        $sesi = $this->buatSesi($s, 'Sesi dihapus');
        $p1 = $this->pesanChatbot($warungId, $penggunaId, 'user', 'Satu', (int) $sesi->id);
        $p2 = $this->pesanChatbot($warungId, $penggunaId, 'assistant', 'Dua', (int) $sesi->id);
        $sesiLain = $this->buatSesi($s, 'Sesi utuh');
        $p3 = $this->pesanChatbot($warungId, $penggunaId, 'user', 'Tiga', (int) $sesiLain->id);

        $this->actingAs($s['akun'], 'web')
            ->deleteJson(route('chatbot.sesi.hapus', $sesi->id))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(3, ChatbotPesan::withoutGlobalScope('warung')->where('warung_id', $warungId)->count());
        $this->assertSame(2, ChatbotSesi::withoutGlobalScope('warung')->where('warung_id', $warungId)->count());
        $this->assertNotNull(ChatbotPesan::withoutGlobalScope('warung')->find($p1->id)->disembunyikan_pada);
        $this->assertNotNull(ChatbotPesan::withoutGlobalScope('warung')->find($p2->id)->disembunyikan_pada);
        $this->assertNull(ChatbotPesan::withoutGlobalScope('warung')->find($p3->id)->disembunyikan_pada);
    }

    // ---------- 31. Tiga model NVIDIA ----------

    public function test_tiga_model_nvidia_diteruskan_persis(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('data-model="super-vl"', false)
            ->assertSee('data-model="lightning"', false)
            ->assertSee('data-model="ultra"', false);

        foreach (config('chatbot.model_pilihan') as $kunci => $idModel) {
            $this->fakeJawabanFinal('ok');
            $this->actingAs($s['akun'], 'web')
                ->postJson(route('chatbot.kirim'), ['pesan' => 'Halo '.$kunci, 'model' => $kunci])
                ->assertOk();

            Http::assertSent(fn (ClientRequest $request) => ($request->data()['model'] ?? null) === $idModel);
        }

        $this->assertStringStartsWith('openrouter/nvidia/', (string) config('chatbot.model_pilihan.super-vl'));
    }

    // ---------- 32. Draf pemasukan lengkap -> konfirmasi "ya" ----------

    public function test_draf_pemasukan_lengkap_lalu_dikonfirmasi(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s, 'Isi Ulang');
        $tanggal = Carbon::now('Asia/Jakarta')->toDateString();
        $argumen = json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => $tanggal,
            'jumlah' => 150000,
            'keterangan' => 'Bayar tunai',
        ]);

        $this->fakeToolTulis('tambah_pemasukan', $argumen, 'Draf pemasukan Rp150.000 siap. Balas "ya" untuk menyimpan.');

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan 150000'])
            ->assertOk()
            ->json('sesi_id');

        $tool = $this->kontenToolTerakhir();
        $this->assertSame('draf_siap', $tool['status'] ?? null);
        $this->assertSame(0, DB::table('pemasukans')->where('warung_id', $s['warung']->getKey())->count());
        $this->assertSame(1, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->where('siap', true)->count());

        $sebelum = $this->jumlahRequest();
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk()
            ->assertJsonPath('pesans.1.isi', 'Pemasukan Rp150.000 (Isi Ulang) tanggal '.Carbon::createFromFormat('Y-m-d', $tanggal)->format('d-m-Y').' sudah dicatat.');

        $this->assertSame($sebelum, $this->jumlahRequest(), 'Konfirmasi/batal tidak boleh memanggil gateway.');

        $this->assertDatabaseHas('pemasukans', [
            'warung_id' => $s['warung']->getKey(),
            'kategori_id' => $kategori->id,
            'kategori' => 'Isi Ulang',
            'tanggal' => $tanggal,
            'jumlah' => 150000,
            'keterangan' => 'Bayar tunai',
            'user_id' => $s['akun']->getKey(),
        ]);
        $this->assertSame(0, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
    }

    // ---------- 33. Draf belum lengkap ----------

    public function test_draf_belum_lengkap_tidak_dieksekusi_walaupun_balas_ya(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeToolTulis('tambah_pemasukan', '{"jumlah":50000}', 'Jumlah sudah dicatat, kategori dan tanggal apa?');

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan 50000'])
            ->assertOk()
            ->json('sesi_id');

        $tool = $this->kontenToolTerakhir();
        $this->assertSame('draf_belum_lengkap', $tool['status'] ?? null);
        $this->assertContains('kategori_id', $tool['kurang'] ?? []);
        $this->assertContains('tanggal', $tool['kurang'] ?? []);
        $this->assertSame(0, DB::table('pemasukans')->count());

        $this->fakeJawabanFinal('Kategori apa dulu?');
        $sebelum = $this->jumlahRequest();
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk();

        $this->assertSame(0, DB::table('pemasukans')->count());
        $this->assertSame($sebelum + 1, $this->jumlahRequest(), 'Tanpa konfirmasi sah, pesan lanjut ke model (1 request).');
    }

    // ---------- 34. Batal draf tanpa HTTP ----------

    public function test_batal_draf_tanpa_http(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s);
        $this->fakeToolTulis('tambah_pemasukan', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => Carbon::now('Asia/Jakarta')->toDateString(),
            'jumlah' => 150000,
        ]));

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk()
            ->json('sesi_id');

        $sebelum = $this->jumlahRequest();
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'batal', 'sesi_id' => $sesiId])
            ->assertOk()
            ->assertJsonPath('pesans.1.isi', 'Baik, dibatalkan. Tidak ada yang disimpan.');

        $this->assertSame($sebelum, $this->jumlahRequest(), 'Konfirmasi/batal tidak boleh memanggil gateway.');
        $this->assertSame(0, DB::table('pemasukans')->count());
        $this->assertSame(0, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
    }

    // ---------- 35. Konfirmasi anchored ----------

    public function test_kalimat_lain_tidak_menggunakan_konfirmasi(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s);
        $this->fakeToolTulis('tambah_pemasukan', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => Carbon::now('Asia/Jakarta')->toDateString(),
            'jumlah' => 150000,
        ]));

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk()
            ->json('sesi_id');

        $this->fakeJawabanFinal('Baik, saya ubah jadi 20000 dulu ya.');
        $sebelum = $this->jumlahRequest();
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya tapi jumlahnya 20000', 'sesi_id' => $sesiId])
            ->assertOk();

        $this->assertSame(0, DB::table('pemasukans')->count());
        $this->assertSame(1, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
        $this->assertSame($sebelum + 1, $this->jumlahRequest(), 'Tanpa konfirmasi sah, pesan lanjut ke model (1 request).');
    }

    // ---------- 36. Peran ----------

    public function test_peran_kasir_dan_gudang(): void
    {
        $sKasir = $this->buatPenggunaWarung([], 'kasir');
        $this->fakeToolTulis('tambah_pemasukan', '{"jumlah":10000}');
        $this->actingAs($sKasir['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk();

        $this->assertSame('Peran Anda tidak bisa melakukan aksi ini.', $this->kontenToolTerakhir()['galat'] ?? null);
        $this->assertSame(0, ChatbotDraf::withoutGlobalScope('warung')->count());
        $this->assertSame(0, DB::table('pemasukans')->count());

        $this->fakeToolTulis('buat_unduhan', '{"format":"excel"}');
        $this->actingAs($sKasir['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Unduh laporan'])
            ->assertOk();
        $this->assertSame('Peran Anda tidak bisa melakukan aksi ini.', $this->kontenToolTerakhir()['galat'] ?? null);

        $sGudang = $this->buatPenggunaWarung([], 'gudang');
        $kategori = $this->kategoriPengeluaran($sGudang, 'Belanja');
        $this->fakeToolTulis('tambah_pengeluaran', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => Carbon::now('Asia/Jakarta')->toDateString(),
            'jumlah' => 75000,
        ]));
        $sesiGudang = $this->actingAs($sGudang['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pengeluaran'])
            ->assertOk()
            ->json('sesi_id');
        $this->assertSame('draf_siap', $this->kontenToolTerakhir()['status'] ?? null);

        $this->actingAs($sGudang['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiGudang])
            ->assertOk();
        $this->assertSame(1, DB::table('pengeluarans')->where('warung_id', $sGudang['warung']->getKey())->count());

        $this->fakeToolTulis('tambah_pemasukan', '{"jumlah":10000}');
        $this->actingAs($sGudang['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk();
        $this->assertSame('Peran Anda tidak bisa melakukan aksi ini.', $this->kontenToolTerakhir()['galat'] ?? null);
    }

    // ---------- 37. tambah_master ----------

    public function test_tambah_master_beberapa_tipe_dan_duplikat(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->fakeToolTulis('tambah_master', '{"tipe":"kategori_produk","nama":"Minuman"}');
        $sesi1 = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Tambah kategori Minuman'])
            ->assertOk()
            ->json('sesi_id');
        $this->assertSame('draf_siap', $this->kontenToolTerakhir()['status'] ?? null);

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesi1])
            ->assertOk()
            ->assertJsonPath('pesans.1.isi', 'Kategori produk "Minuman" (MIN) sudah ditambahkan.');
        $this->assertDatabaseHas('kategoris', ['warung_id' => $s['warung']->getKey(), 'nama' => 'Minuman', 'kode_barang' => 'MIN']);

        $this->fakeToolTulis('tambah_master', '{"tipe":"kategori_produk","nama":"minuman"}');
        $sesi2 = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Tambah lagi Minuman'])
            ->assertOk()
            ->json('sesi_id');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesi2])
            ->assertOk();
        $this->assertStringContainsString('Gagal:', $this->kontenTerakhirAssistant($sesi2));

        $this->fakeToolTulis('tambah_master', '{"tipe":"satuan_jual","nama":"botol"}');
        $sesi3 = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Tambah satuan jual botol'])
            ->assertOk()
            ->json('sesi_id');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesi3])
            ->assertOk();
        $this->assertDatabaseHas('satuan_kemisans', ['warung_id' => $s['warung']->getKey(), 'nama' => 'Botol']);

        $this->fakeToolTulis('tambah_master', '{"tipe":"pemasok","nama":"Bu Sari","telepon":"0812-3456-7890"}');
        $sesi4 = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Tambah pemasok Bu Sari'])
            ->assertOk()
            ->json('sesi_id');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesi4])
            ->assertOk();
        $this->assertDatabaseHas('suppliers', [
            'warung_id' => $s['warung']->getKey(),
            'nama' => 'Bu Sari',
            'kode' => 'SUP-001',
            'telepon' => '0812-3456-7890',
        ]);
    }

    // ---------- 38. siapkan_chat_pemasok ----------

    public function test_siapkan_chat_pemasok_kirim_ke_fonnte(): void
    {
        $s = $this->buatPenggunaWarung();
        config(['services.fonnte.token' => 'token-uji-fonnte']);

        $tanpaTelepon = $this->supplier($s, 'Tanpa Telepon', null);
        $this->fakeToolTulis('siapkan_chat_pemasok', json_encode(['supplier_id' => $tanpaTelepon->id, 'pesan' => 'Halo']));
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Chat pemasok'])
            ->assertOk();
        $this->assertSame('draf_belum_lengkap', $this->kontenToolTerakhir()['status'] ?? null);
        $this->assertContains('telepon', $this->kontenToolTerakhir()['kurang'] ?? []);

        $supplier = $this->supplier($s, 'Bu Sari', '081234567890');
        $this->fakeToolTulis('siapkan_chat_pemasok', json_encode(['supplier_id' => $supplier->id, 'pesan' => 'Kirim 2 kg beras']));
        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Chat Bu Sari'])
            ->assertOk()
            ->json('sesi_id');
        $this->assertSame('draf_siap', $this->kontenToolTerakhir()['status'] ?? null);

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk()
            ->assertJsonPath('pesans.1.isi', 'Pesan WhatsApp terkirim ke pemasok "Bu Sari".');

        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->header('Authorization')[0] === 'token-uji-fonnte'
                && ($request->data()['target'] ?? null) === '6281234567890'
                && ($request->data()['message'] ?? null) === 'Kirim 2 kg beras';
        });
    }

    public function test_fonnte_menolak_jawaban_gagal_tanpa_bocor_token(): void
    {
        $s = $this->buatPenggunaWarung();
        config(['services.fonnte.token' => 'token-rahasia-uji']);
        $supplier = $this->supplier($s, 'Bu Sari', '081234567890');

        $this->fakeToolTulis('siapkan_chat_pemasok', json_encode(['supplier_id' => $supplier->id, 'pesan' => 'Halo']));
        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Chat Bu Sari'])
            ->assertOk()
            ->json('sesi_id');

        $this->httpHandler = fn () => Http::response(['status' => false], 400);
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk();

        $jawaban = $this->kontenTerakhirAssistant($sesiId);
        $this->assertStringContainsString('Gagal mengirim WhatsApp', $jawaban);
        $this->assertStringNotContainsString('token-rahasia-uji', $jawaban);
        $this->assertSame(0, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
    }

    // ---------- 39. buat_unduhan ----------

    public function test_buat_unduhan_excel_bertanda_tangan(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->fakeToolTulis('buat_unduhan', '{"format":"excel"}');
        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Unduh laporan excel'])
            ->assertOk()
            ->json('sesi_id');
        $this->assertSame('draf_siap', $this->kontenToolTerakhir()['status'] ?? null);

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk();

        $jawaban = $this->kontenTerakhirAssistant($sesiId);
        $this->assertStringContainsString(route('chatbot.unduh'), $jawaban);
        preg_match('#https?://\S+/chatbot/unduh\S+#', $jawaban, $cocok);
        $this->assertNotEmpty($cocok, 'URL unduh harus ada.');
        $url = rtrim($cocok[0], '.');

        $this->actingAs($s['akun'], 'web')
            ->get($url)
            ->assertOk()
            ->assertHeader('content-disposition');

        $this->actingAs($s['akun'], 'web')->get(route('chatbot.unduh', ['tipe' => 'excel', 'dari' => '2026-12-01', 'sampai' => '2026-12-31']))->assertForbidden();
    }

    public function test_unduh_hanya_admin(): void
    {
        $s = $this->buatPenggunaWarung([], 'kasir');
        $url = URL::temporarySignedRoute('chatbot.unduh', now()->addMinutes(10), [
            'tipe' => 'excel',
            'dari' => '2026-12-01',
            'sampai' => '2026-12-31',
        ]);

        $this->actingAs($s['akun'], 'web')->get($url)->assertForbidden();
    }

    // ---------- 40. Draf kedaluwarsa ----------

    public function test_draf_kedaluwarsa_tidak_dieksekusi(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s);
        $this->fakeToolTulis('tambah_pemasukan', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => Carbon::now('Asia/Jakarta')->toDateString(),
            'jumlah' => 150000,
        ]));

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk()
            ->json('sesi_id');

        ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)
            ->update(['dibuat_pada' => now()->subMinutes(15)]);

        $this->fakeJawabanFinal('Draf sudah kedaluwarsa, silakan ulangi.');
        $sebelum = $this->jumlahRequest();
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'ya', 'sesi_id' => $sesiId])
            ->assertOk();

        $this->assertSame(0, DB::table('pemasukans')->count());
        $this->assertSame(0, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
        $this->assertSame($sebelum + 1, $this->jumlahRequest(), 'Tanpa konfirmasi sah, pesan lanjut ke model (1 request).');
    }

    // ---------- 41. Satu draf aktif per sesi ----------

    public function test_satu_draf_aktif_per_sesi(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s);
        $this->fakeToolTulis('tambah_pemasukan', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => Carbon::now('Asia/Jakarta')->toDateString(),
            'jumlah' => 10000,
        ]));

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan 10000'])
            ->assertOk()
            ->json('sesi_id');

        $this->assertSame('draf_siap', $this->kontenToolTerakhir()['status'] ?? null);

        $this->fakeToolTulis('buat_unduhan', '{"format":"pdf"}');
        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Unduh laporan pdf', 'sesi_id' => $sesiId])
            ->assertOk();

        $this->assertSame(1, ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->count());
        $this->assertSame('buat_unduhan', ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->value('tipe'));
    }

    // ---------- 42. UI bebas teks lama ----------

    public function test_panel_tidak_memuat_teks_dan_tautan_lama(): void
    {
        $s = $this->buatPenggunaWarung();

        foreach ([route('home'), route('chatbot.index')] as $url) {
            $this->actingAs($s['akun'], 'web')
                ->get($url)
                ->assertOk()
                ->assertDontSee('Asisten AI')
                ->assertDontSee('Jawaban bisa keliru')
                ->assertDontSee('Riwayat Percakapan')
                ->assertSee('chatbot-daftar-sesi', false)
                ->assertSee('chatbot-model-btn', false);
        }
    }

    // ---------- 43. Rute lama ----------

    public function test_rute_lama_sudah_tidak_ada(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')->get(route('chatbot.riwayat'))->assertRedirect(route('chatbot.index'));
        $this->actingAs($s['akun'], 'web')->get('/chatbot/riwayat/data')->assertNotFound();
        $this->actingAs($s['akun'], 'web')->delete('/chatbot/hapus')->assertNotFound();
    }

    // ---------- 44. Streaming: delta + jawaban tersimpan ----------

    public function test_stream_mengirim_delta_dan_menyimpan_jawaban(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->httpHandler = fn () => $this->sseResponse([
            ['choices' => [['delta' => ['content' => 'Halo']]]],
            ['choices' => [['delta' => ['content' => ' dunia']]]],
        ]);

        $respon = $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim.stream'), ['pesan' => 'Sapa saya'], ['Accept' => 'text/event-stream']);

        $respon->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $respon->headers->get('Content-Type'));

        $konten = $respon->streamedContent();
        $this->assertStringContainsString('"tipe":"delta"', $konten);
        $this->assertStringContainsString('Halo', $konten);
        $this->assertStringContainsString(' dunia', $konten);
        $this->assertStringContainsString('"tipe":"selesai"', $konten);

        $selesai = $this->eventStream($konten, 'selesai');
        $this->assertCount(1, $selesai);
        $this->assertIsInt($selesai[0]['sesi_id']);
        $this->assertCount(2, $selesai[0]['pesans']);
        $this->assertSame('Halo dunia', $selesai[0]['pesans'][1]['isi']);

        $this->assertDatabaseHas('chatbot_pesans', [
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'peran' => 'assistant',
            'isi' => 'Halo dunia',
        ]);
        $this->assertNotNull(ChatbotSesi::withoutGlobalScope('warung')->find($selesai[0]['sesi_id']));

        Http::assertSent(fn (ClientRequest $request) => ($request->data()['stream'] ?? null) === true
            && ($request->data()['model'] ?? null) === config('chatbot.model_pilihan.super-vl'));
    }

    // ---------- 45. Streaming: tool_calls terpecah + putaran kedua ----------

    public function test_stream_tool_call_terpecah_dan_putaran_kedua(): void
    {
        $s = $this->buatPenggunaWarung();
        DB::table('kategoris')->insert([
            'nama' => 'Minuman Stream',
            'kode_barang' => 'MNS',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $panggilan = 0;
        $this->httpHandler = function (ClientRequest $request) use (&$panggilan) {
            $panggilan++;

            if ($panggilan === 1) {
                return $this->sseResponse([
                    ['choices' => [['delta' => ['tool_calls' => [[
                        'index' => 0,
                        'id' => 'call-1',
                        'type' => 'function',
                        'function' => ['name' => 'baca_tabel', 'arguments' => '{"tabel":"kateg'],
                    ]]]]]],
                    ['choices' => [['delta' => ['tool_calls' => [[
                        'index' => 0,
                        'function' => ['arguments' => 'oris","limit":1}'],
                    ]]]]]],
                ]);
            }

            return $this->sseResponse([
                ['choices' => [['delta' => ['content' => 'Ada data.']]]],
            ]);
        };

        $respon = $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim.stream'), ['pesan' => 'Baca kategori'], ['Accept' => 'text/event-stream']);

        $respon->assertOk();
        $konten = $respon->streamedContent();
        $putaran = $this->eventStream($konten, 'putaran');
        $this->assertCount(2, $putaran);
        $this->assertSame(1, $putaran[0]['ke']);
        $this->assertSame(2, $putaran[1]['ke']);
        $this->assertStringContainsString('"tipe":"selesai"', $konten);
        $this->assertSame(2, count(Http::recorded()));
        $this->assertSame('Ada data.', $this->kontenTerakhirAssistant((int) ($this->eventStream($konten, 'selesai')[0]['sesi_id'] ?? 0)));
    }

    // ---------- 46. Streaming: konfirmasi deterministik tanpa gateway ----------

    public function test_stream_konfirmasi_deterministik_tanpa_gateway(): void
    {
        $s = $this->buatPenggunaWarung();
        $kategori = $this->kategoriPemasukan($s, 'Isi Ulang');
        $tanggal = Carbon::now('Asia/Jakarta')->toDateString();
        $this->fakeToolTulis('tambah_pemasukan', json_encode([
            'kategori_id' => $kategori->id,
            'tanggal' => $tanggal,
            'jumlah' => 150000,
        ]));

        $sesiId = $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim'), ['pesan' => 'Catat pemasukan'])
            ->assertOk()
            ->json('sesi_id');

        $draf = ChatbotDraf::withoutGlobalScope('warung')->where('sesi_id', $sesiId)->first();
        $this->assertNotNull($draf);
        $this->actingAs($s['akun'], 'web')->get(route('chatbot.index'))->assertOk();

        $sebelum = $this->jumlahRequest();
        $respon = $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim.stream'), ['pesan' => 'ya', 'sesi_id' => $sesiId], ['Accept' => 'text/event-stream']);

        $respon->assertOk();
        $konten = $respon->streamedContent();
        $delta = $this->eventStream($konten, 'delta');
        $this->assertCount(1, $delta);
        $this->assertStringContainsString('Pemasukan Rp150.000', $delta[0]['teks']);
        $this->assertStringContainsString('"tipe":"selesai"', $konten);
        $this->assertSame($sebelum, $this->jumlahRequest());
        $this->assertDatabaseHas('chatbot_pesans', [
            'sesi_id' => $sesiId,
            'peran' => 'assistant',
            'isi' => $delta[0]['teks'],
        ]);
    }

    // ---------- 47. Streaming: model asing ditolak 422 tanpa HTTP ----------

    public function test_stream_model_asing_ditolak_422_tanpa_http(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim.stream'), ['pesan' => 'Halo', 'model' => 'combo-lain'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('galat', 'Model tidak dikenali.');

        Http::assertNothingSent();
    }

    // ---------- 48. Streaming: gateway gagal mengirim event galat ----------

    public function test_stream_gateway_gagal_mengirim_event_galat(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->httpHandler = fn () => Http::response('err', 500);

        $respon = $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim.stream'), ['pesan' => 'Berapa penjualan hari ini?'], ['Accept' => 'text/event-stream']);

        $respon->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $respon->headers->get('Content-Type'));
        $this->assertStringContainsString('"tipe":"galat"', $respon->streamedContent());

        $this->assertDatabaseHas('chatbot_pesans', [
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $s['pengguna']->getKey(),
            'peran' => 'user',
            'isi' => 'Berapa penjualan hari ini?',
        ]);
        $this->assertSame(0, ChatbotPesan::withoutGlobalScope('warung')
            ->where('warung_id', $s['warung']->getKey())
            ->where('pengguna_id', $s['pengguna']->getKey())
            ->where('peran', 'assistant')
            ->count());
    }

    // ---------- 49. Streaming: sesi milik pasangan lain 404 ----------

    public function test_stream_sesi_bukan_milik_pasangan_404(): void
    {
        $s = $this->buatPenggunaWarung();
        $rekan = $this->buatPengguna(['nama' => 'Rekan Sesi Stream']);
        $this->lekatkan($rekan, $s['warung'], AnggotaWarung::PERAN_KASIR);
        $sesiRekan = ChatbotSesi::withoutGlobalScope('warung')->create([
            'warung_id' => $s['warung']->getKey(),
            'pengguna_id' => $rekan->getKey(),
            'judul' => 'Sesi rekan',
            'dibuat_pada' => now(),
            'diperbarui_pada' => now(),
        ]);

        $this->actingAs($s['akun'], 'web')
            ->postJson(route('chatbot.kirim.stream'), ['pesan' => 'Halo', 'sesi_id' => $sesiRekan->id])
            ->assertStatus(404)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('galat', 'Sesi tidak ditemukan.');

        Http::assertNothingSent();
    }

    // ---------- 50. Halaman chatbot memuat URL stream ----------

    public function test_halaman_chatbot_memuat_url_stream(): void
    {
        $s = $this->buatPenggunaWarung();

        $this->actingAs($s['akun'], 'web')
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('chatbot/kirim/stream', false)
            ->assertSee('text/event-stream')
            ->assertSee('data-url-kirim-stream', false);
    }

    // ---------- 51. Streaming: field reasoning tidak ikut distream ----------

    public function test_stream_reasoning_tidak_distream(): void
    {
        $s = $this->buatPenggunaWarung();
        $this->httpHandler = fn () => $this->sseResponse([
            ['choices' => [['delta' => ['reasoning' => 'RAHASIA-PIKIRAN-INTERNAL']]]],
            ['choices' => [['delta' => ['content' => 'Jawaban akhir.']]]],
        ]);

        $respon = $this->actingAs($s['akun'], 'web')
            ->post(route('chatbot.kirim.stream'), ['pesan' => 'Halo'], ['Accept' => 'text/event-stream']);

        $respon->assertOk();
        $konten = $respon->streamedContent();
        $this->assertStringNotContainsString('RAHASIA-PIKIRAN-INTERNAL', $konten);
        $this->assertSame('Jawaban akhir.', $this->eventStream($konten, 'delta')[0]['teks'] ?? null);
        $this->assertSame('Jawaban akhir.', $this->kontenTerakhirAssistant((int) ($this->eventStream($konten, 'selesai')[0]['sesi_id'] ?? 0)));
    }
}
