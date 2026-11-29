<?php

namespace Tests\Feature;

use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * OTP WhatsApp (Fonnte) — S2.5.
 *
 * Semua panggilan jaringan memakai Http::fake; tidak ada request sungguhan ke
 * Fonnte. Token dibaca lewat config('services.fonnte.token') di service, jadi
 * test di sini menyetel/mengosongkan config dan memulihkannya di tearDown.
 */
class OtpTest extends TestCase
{
    use RefreshDatabase;

    private mixed $tokenAsli = null;

    private string $envAsli = 'testing';

    protected function setUp(): void
    {
        parent::setUp();

        // Simpan nilai config asli (bisa null) lalu kosongkan agar default
        // mayoritas test berada di mode dev tanpa jaringan.
        $this->tokenAsli = config('services.fonnte.token');
        config(['services.fonnte.token' => null]);

        $this->envAsli = (string) $this->app['env'];
    }

    protected function tearDown(): void
    {
        config(['services.fonnte.token' => $this->tokenAsli]);
        $this->app['env'] = $this->envAsli;

        parent::tearDown();
    }

    private function setToken(?string $token): void
    {
        config(['services.fonnte.token' => $token]);
    }

    /**
     * Http::fake yang menangkap OTP dari isi pesan Fonnte.
     */
    private function fakeFonnte(?string &$otpTertangkap = null, bool $status = true): void
    {
        Http::fake(function ($request) use (&$otpTertangkap, $status) {
            $data = $this->dataPermintaan($request);
            $pesan = (string) ($data['message'] ?? '');

            if (preg_match('/Kode verifikasi Warungku: (\d{6})/', $pesan, $m) === 1) {
                $otpTertangkap = $m[1];
            }

            return Http::response(['status' => $status]);
        });
    }

    /**
     * Ambil parameter form dari request terkirim, dengan cadangan parse body
     * supaya tidak bergantung pada deteksi Content-Type.
     *
     * @return array<string, mixed>
     */
    private function dataPermintaan($request): array
    {
        $data = $request->data();

        if (empty($data['target'])) {
            parse_str($request->body(), $data);
        }

        return $data;
    }

    private function layanan(): OtpService
    {
        return $this->app->make(OtpService::class);
    }

    public function test_kirim_normal_menyimpan_baris_dan_mengirim_ke_fonnte(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $hasil = $this->layanan()->kirim('0812 3456 7890');

        $this->assertTrue($hasil['success']);
        $this->assertNotNull($otp, 'OTP 6 digit harus ada di pesan.');

        $baris = DB::table('otp_verifikasis')->first();
        $this->assertNotNull($baris, 'Baris OTP harus tersimpan.');
        $this->assertSame('6281234567890', $baris->tujuan);
        $this->assertSame('daftar-warung', $baris->konteks);
        // Hash diikat ke app.key (HMAC), bukan hash polos.
        $this->assertSame(hash_hmac('sha256', $otp, (string) config('app.key')), $baris->kode_hash);
        $this->assertNull($baris->verified_at);
        $this->assertSame(0, (int) $baris->attempts);
        // Expiry = sekarang + 5 menit.
        $this->assertTrue(
            now()->addMinutes(4)->lessThan($baris->expires_at)
            && now()->addMinutes(6)->greaterThan($baris->expires_at),
            'Expiry harus sekitar 5 menit dari sekarang.'
        );

        Http::assertSent(function ($request) use ($otp) {
            $data = $this->dataPermintaan($request);

            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'token-uji')
                && (string) ($data['target'] ?? '') === '6281234567890'
                && str_contains((string) ($data['message'] ?? ''), $otp);
        });
    }

    public function test_cooldown_menolak_kirim_ulang_dalam_60_detik(): void
    {
        // Mode dev: tanpa jaringan.
        $this->fakeFonnte();

        $pertama = $this->layanan()->kirim('081234567890');
        $kedua = $this->layanan()->kirim('081234567890');

        $this->assertTrue($pertama['success']);
        $this->assertFalse($kedua['success']);
        $this->assertStringContainsString('Coba lagi dalam', $kedua['message']);
        $this->assertSame(1, DB::table('otp_verifikasis')->count());
    }

    public function test_maksimal_tiga_kirim_per_jam(): void
    {
        $this->fakeFonnte();

        // Tiga baris lama (5 menit lalu: lewat cooldown, masih dalam 1 jam).
        for ($i = 0; $i < OtpService::MAKS_PER_JAM; $i++) {
            DB::table('otp_verifikasis')->insert([
                'tujuan' => '6281234567890',
                'kode_hash' => hash('sha256', '000000'),
                'konteks' => 'daftar-warung',
                'verified_at' => null,
                'expires_at' => now()->subMinutes(5),
                'attempts' => 0,
                'created_at' => now()->subMinutes(5),
                'updated_at' => now()->subMinutes(5),
            ]);
        }

        $hasil = $this->layanan()->kirim('081234567890');

        $this->assertFalse($hasil['success']);
        $this->assertStringContainsString('per jam', $hasil['message']);
        $this->assertSame(OtpService::MAKS_PER_JAM, DB::table('otp_verifikasis')->count());
    }

    public function test_verifikasi_kode_benar_menandai_verified(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $this->layanan()->kirim('081234567890');
        $this->assertNotNull($otp);

        $sah = $this->layanan()->verifikasi('081234567890', $otp);

        $this->assertTrue($sah);
        $this->assertNotNull(DB::table('otp_verifikasis')->first()->verified_at);
    }

    public function test_verifikasi_kode_salah_menambah_attempts(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $this->layanan()->kirim('081234567890');
        $this->assertNotNull($otp);

        // Kode "salah" yang dijamin berbeda dari kode asli.
        $salah = $otp === '000000' ? '111111' : '000000';

        $sah = $this->layanan()->verifikasi('081234567890', $salah);

        $this->assertFalse($sah);
        $this->assertSame(1, (int) DB::table('otp_verifikasis')->first()->attempts);
    }

    public function test_verifikasi_kode_kedaluwarsa_gagal(): void
    {
        DB::table('otp_verifikasis')->insert([
            'tujuan' => '6281234567890',
            'kode_hash' => hash('sha256', '123456'),
            'konteks' => 'daftar-warung',
            'verified_at' => null,
            'expires_at' => now()->subMinute(),
            'attempts' => 0,
            'created_at' => now()->subMinutes(6),
            'updated_at' => now()->subMinutes(6),
        ]);

        $this->assertFalse($this->layanan()->verifikasi('081234567890', '123456'));
    }

    public function test_verifikasi_gagal_setelah_lima_kali_salah(): void
    {
        DB::table('otp_verifikasis')->insert([
            'tujuan' => '6281234567890',
            'kode_hash' => hash('sha256', '123456'),
            'konteks' => 'daftar-warung',
            'verified_at' => null,
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        for ($i = 0; $i < OtpService::MAKS_PERCOBAAN; $i++) {
            $this->assertFalse($this->layanan()->verifikasi('081234567890', '000000'));
        }

        // Kode benar pun ditolak karena percobaan sudah habis.
        $this->assertFalse($this->layanan()->verifikasi('081234567890', '123456'));
    }

    public function test_kode_tidak_bisa_dipakai_ulang_setelah_verifikasi(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $this->layanan()->kirim('081234567890');
        $this->assertNotNull($otp);

        $this->assertTrue($this->layanan()->verifikasi('081234567890', $otp));
        // Replay dengan kode sama harus gagal (single-use).
        $this->assertFalse($this->layanan()->verifikasi('081234567890', $otp));
    }

    public function test_nomor_tidak_valid_ditolak(): void
    {
        $this->fakeFonnte();

        $hasil = $this->layanan()->kirim('bukan-nomor');

        $this->assertFalse($hasil['success']);
        $this->assertSame('Nomor tidak valid.', $hasil['message']);
        $this->assertSame(0, DB::table('otp_verifikasis')->count());
        Http::assertNothingSent();
    }

    public function test_varian_prefix_00_dan_aneh_ditolak(): void
    {
        $this->fakeFonnte();

        foreach (['006281234567890', '00 62 812 3456 7890', '00123456789', 'aneh-xyz!'] as $nomor) {
            $hasil = $this->layanan()->kirim($nomor);

            $this->assertFalse($hasil['success'], "Nomor '{$nomor}' harus ditolak.");
            $this->assertSame('Nomor tidak valid.', $hasil['message']);
        }

        $this->assertSame(0, DB::table('otp_verifikasis')->count());
        Http::assertNothingSent();
    }

    public function test_varian_e164_valid_dinormalisasi_ke_62(): void
    {
        $this->setToken('token-uji');
        $this->fakeFonnte();

        $kasus = [
            '+62-812-3456-7890' => '6281234567890',
            '0812 3456 7891' => '6281234567891',
            '6281234567892' => '6281234567892',
        ];

        foreach ($kasus as $masukan => $harapan) {
            $hasil = $this->layanan()->kirim($masukan);

            $this->assertTrue($hasil['success'], "Nomor '{$masukan}' harus diterima.");
            $this->assertSame(
                $harapan,
                DB::table('otp_verifikasis')->orderByDesc('id')->first()->tujuan
            );
        }
    }

    public function test_token_kosong_masuk_mode_dev_tanpa_memanggil_fonnte(): void
    {
        $this->fakeFonnte();

        $hasil = $this->layanan()->kirim('081234567890');

        $this->assertTrue($hasil['success']);
        $this->assertStringContainsString('mode dev', $hasil['message']);
        $this->assertSame(1, DB::table('otp_verifikasis')->count());
        Http::assertNothingSent();
    }

    public function test_produksi_tanpa_token_gagal_fast_tanpa_fallback_dev(): void
    {
        $this->setToken(null);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FONNTE_TOKEN');

        $this->layanan()->kirim('081234567890');
    }

    public function test_fonnte_status_false_gagal_rapi_dan_menyertakan_cooldown(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp, false);

        $hasil = $this->layanan()->kirim('081234567890');

        $this->assertFalse($hasil['success']);
        $this->assertStringContainsString('Gagal mengirim kode verifikasi', $hasil['message']);
        $this->assertStringContainsString('Coba lagi dalam', $hasil['message']);
        // Baris tetap tersimpan sebelum pengiriman (riwayat untuk batas).
        $this->assertSame(1, DB::table('otp_verifikasis')->count());
    }

    public function test_fonnte_exception_gagal_rapi(): void
    {
        $this->setToken('token-uji');
        Http::fake(fn () => throw new RuntimeException('jaringan Fonnte mati'));

        $hasil = $this->layanan()->kirim('081234567890');

        $this->assertFalse($hasil['success']);
        $this->assertStringContainsString('Gagal mengirim kode verifikasi', $hasil['message']);
        // Detail exception tidak bocor ke pemanggil.
        $this->assertStringNotContainsString('jaringan Fonnte mati', $hasil['message']);
        $this->assertSame(1, DB::table('otp_verifikasis')->count());
    }

    public function test_rute_kirim_tidak_membocorkan_otp(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $response = $this->postJson('/otp/kirim', ['telepon' => '081234567890']);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNotNull($otp);
        $this->assertStringNotContainsString($otp, $response->getContent(), 'OTP tidak boleh bocor di respons.');
    }

    public function test_rute_mengabaikan_konteks_dari_klien(): void
    {
        // Mode dev: tanpa jaringan.
        $this->fakeFonnte();

        // Konteks acak tidak boleh mengubah kunci cooldown/batas.
        $this->postJson('/otp/kirim', ['telepon' => '081234567890', 'konteks' => 'acak-1'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->postJson('/otp/kirim', ['telepon' => '081234567890', 'konteks' => 'acak-2'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(1, DB::table('otp_verifikasis')->count());
        $this->assertSame('daftar-warung', DB::table('otp_verifikasis')->first()->konteks);
    }

    public function test_rute_dibatasi_throttle_sepuluh_per_menit(): void
    {
        // Mode dev: tanpa jaringan; nomor berbeda supaya tiap kirim lolos
        // cooldown dan yang membatasi murni throttle per IP.
        $this->fakeFonnte();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/otp/kirim', ['telepon' => '08123456789'.$i])
                ->assertStatus(200);
        }

        $this->postJson('/otp/kirim', ['telepon' => '081234567899'])
            ->assertStatus(429);
    }

    public function test_rute_verifikasi_benar_dan_salah(): void
    {
        $this->setToken('token-uji');
        $otp = null;
        $this->fakeFonnte($otp);

        $this->postJson('/otp/kirim', ['telepon' => '081234567890'])->assertOk();
        $this->assertNotNull($otp);

        $salah = $otp === '000000' ? '111111' : '000000';

        $this->postJson('/otp/verifikasi', [
            'telepon' => '081234567890',
            'kode' => $salah,
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->postJson('/otp/verifikasi', [
            'telepon' => '081234567890',
            'kode' => $otp,
        ])->assertOk()->assertJson(['success' => true]);
    }
}
