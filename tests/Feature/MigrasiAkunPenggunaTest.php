<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\MigrasiAkunPengguna;
use App\Services\UidGenerator;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Fondasi data akun pengguna (Sesi M): UID, backfill warung → pengguna,
 * salin hash sandi apa adanya, idempotensi, guard, telepon nullable, dan
 * keunikan UID di level database.
 *
 * Database test bisa sudah berisi akun "Warung Dev" hasil migrasi lama, dan
 * dinyatakan persisten antar-run. Karena itu fixture memakai nomor/email/UID
 * unik yang dihitung saat test berjalan, dan jumlah absolut tidak pernah
 * di-assert — yang diuji adalah delta antar-pemanggilan dan baris milik test
 * ini.
 */
class MigrasiAkunPenggunaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Nomor E.164 (62 + 10 digit) yang belum dipakai di `warungs`/`penggunas`.
     */
    private function teleponUnik(): string
    {
        do {
            $telepon = '62'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (
            DB::table('warungs')->where('telepon', $telepon)->exists()
            || DB::table('penggunas')->where('telepon', $telepon)->exists()
        );

        return $telepon;
    }

    private function buatWarung(array $atribut = []): Warung
    {
        return Warung::create(array_merge([
            'nama' => 'Warung Uji '.$this->teleponUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));
    }

    // ---------- 1. UidGenerator ----------

    public function test_uid_generator_menghasilkan_delapan_karakter_dari_alfabet_dan_unik(): void
    {
        $generator = app(UidGenerator::class);
        $alfabet = str_split(UidGenerator::ALFABET);

        $daftar = [];

        for ($i = 0; $i < 60; $i++) {
            $uid = $generator->buat();

            $this->assertSame(8, strlen($uid), 'UID harus 8 karakter.');
            $this->assertSame(
                [],
                array_values(array_diff(str_split($uid), $alfabet)),
                "UID '{$uid}' memuat karakter di luar alfabet yang diizinkan."
            );

            $daftar[] = $uid;
        }

        $this->assertCount(
            60,
            array_unique($daftar),
            'UID yang dibuat berulang kali tidak boleh ada yang kembar.'
        );
    }

    public function test_format_valid_menolak_karakter_dan_panjang_yang_salah(): void
    {
        $generator = app(UidGenerator::class);

        $this->assertTrue($generator->formatValid('ABCDEFGH'));
        $this->assertTrue($generator->formatValid('23456789'));

        // Karakter yang sengaja dibuang dari alfabet.
        foreach (['0', '1', 'I', 'O', 'L'] as $terlarang) {
            $this->assertFalse(
                $generator->formatValid('ABCDEFG'.$terlarang),
                "Karakter '{$terlarang}' seharusnya ditolak."
            );
        }

        // Huruf kecil tidak valid (UID selalu uppercase).
        $this->assertFalse($generator->formatValid('abcdefgh'));

        // Panjang salah.
        $this->assertFalse($generator->formatValid('ABCDEFG'), 'Kurang dari 8 harus ditolak.');
        $this->assertFalse($generator->formatValid('ABCDEFGHJ'), 'Lebih dari 8 harus ditolak.');
        $this->assertFalse($generator->formatValid(''));
    }

    // ---------- 2. Backfill + sandi lama ----------

    public function test_backfill_menyalin_data_dan_sandi_lama_tetap_bisa_login(): void
    {
        $telepon = $this->teleponUnik();
        $email = 'pemilik-'.$telepon.'@contoh.com';
        $googleId = 'google-'.$telepon;

        $warung = $this->buatWarung([
            'nama' => 'Warung Salin '.$telepon,
            'telepon' => $telepon,
            'email' => $email,
            'email_terverifikasi' => true,
            'password' => 'rahasia123',
        ]);
        // google_id tidak fillable: hanya boleh diikat lewat forceFill.
        $warung->forceFill(['google_id' => $googleId])->save();

        $ringkasan = app(MigrasiAkunPengguna::class)->jalankan();

        $this->assertGreaterThanOrEqual(1, $ringkasan['dibuat']);

        $pengguna = Pengguna::query()->where('telepon', $telepon)->firstOrFail();

        $this->assertSame($warung->nama, $pengguna->nama);
        $this->assertSame($telepon, $pengguna->telepon);
        $this->assertSame($email, $pengguna->email);
        $this->assertTrue($pengguna->email_terverifikasi);
        $this->assertSame($googleId, $pengguna->google_id);
        $this->assertSame(8, strlen((string) $pengguna->uid));

        // BUKTI hash disalin apa adanya: sandi plaintext lama harus cocok
        // dengan hash yang disalin ke kolom penggunas. Cast `hashed` vendor
        // tidak menghitung ulang hash yang sudah lolos isHashed, sehingga
        // query builder mentah menjaga konsistensi dan menghindari
        // RuntimeException verifyConfiguration.
        $this->assertTrue(
            Hash::check('rahasia123', $pengguna->password),
            'Sandi lama harus tetap valid: hash disalin apa adanya.'
        );

        $this->assertTrue(
            DB::table('anggota_warung')
                ->where('pengguna_id', $pengguna->id)
                ->where('warung_id', $warung->id)
                ->where('peran', 'pemilik')
                ->exists(),
            'Pivot pemilik harus dibuat untuk warung hasil migrasi.'
        );

        // Relasi model membaca pivot beserta peran.
        $this->assertTrue($pengguna->aksesWarung((int) $warung->id));
    }

    // ---------- 2b. Bentrok email/google_id tidak membatalkan run ----------

    public function test_backfill_melewati_warung_dengan_email_yang_sudah_dipakai_pengguna_lain(): void
    {
        Log::spy();

        // Email yang sama sudah terikat ke akun pengguna aplikasi lain
        // (mis. pemilik mendaftar akun baru dengan Gmail yang sama). Warung
        // dengan email itu harus dilewati, bukan mematikan seluruh backfill.
        $emailBentrok = 'bentrok-'.$this->teleponUnik().'@contoh.com';

        $warungBentrok = $this->buatWarung([
            'nama' => 'Warung Bentrok Email '.$this->teleponUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => $emailBentrok,
        ]);

        Pengguna::create([
            'nama' => 'Pengguna Pemakai Email',
            'telepon' => $this->teleponUnik(),
            'email' => $emailBentrok,
            'password' => 'rahasia123',
        ]);

        // Warung lain yang tidak bentrok tetap harus termigrasi pada run ini.
        $teleponNormal = $this->teleponUnik();
        $warungNormal = $this->buatWarung([
            'nama' => 'Warung Normal '.$teleponNormal,
            'telepon' => $teleponNormal,
            'email' => null,
        ]);

        // Tidak boleh melempar QueryException: bentrok hanya melewati warung.
        $ringkasan = app(MigrasiAkunPengguna::class)->jalankan();

        $this->assertGreaterThanOrEqual(1, $ringkasan['bentrok'], 'Bentrok harus tercatat, bukan menggagalkan run.');
        Log::shouldHaveReceived('warning')->atLeast()->once();

        // Warung yang bentrok tidak menghasilkan pengguna maupun pivot baru.
        $this->assertFalse(
            Pengguna::query()->where('telepon', $warungBentrok->telepon)->exists(),
            'Warung bentrok email tidak boleh menghasilkan pengguna baru.'
        );
        $this->assertFalse(
            DB::table('anggota_warung')->where('warung_id', $warungBentrok->id)->exists(),
            'Warung bentrok email tidak boleh menghasilkan pivot.'
        );

        // Warung lain tetap termigrasi pada run yang sama.
        $this->assertTrue(
            Pengguna::query()->where('telepon', $teleponNormal)->exists(),
            'Warung tanpa bentrok harus tetap termigrasi.'
        );
        $penggunaNormal = Pengguna::query()->where('telepon', $teleponNormal)->firstOrFail();
        $this->assertTrue(
            DB::table('anggota_warung')
                ->where('pengguna_id', $penggunaNormal->id)
                ->where('warung_id', $warungNormal->id)
                ->where('peran', 'pemilik')
                ->exists(),
            'Pivot pemilik warung normal harus dibuat.'
        );
    }

    // ---------- 3. Idempoten ----------

    public function test_backfill_idempoten_saat_dijalankan_dua_kali(): void
    {
        $telepon = $this->teleponUnik();
        $this->buatWarung(['nama' => 'Warung Idempoten '.$telepon, 'telepon' => $telepon]);

        $service = app(MigrasiAkunPengguna::class);
        $service->jalankan();

        $jumlahPengguna = Pengguna::query()->count();
        $jumlahPivot = DB::table('anggota_warung')->count();

        $service->jalankan();

        $this->assertSame(
            $jumlahPengguna,
            Pengguna::query()->count(),
            'Re-run tidak boleh menambah pengguna.'
        );
        $this->assertSame(
            $jumlahPivot,
            DB::table('anggota_warung')->count(),
            'Re-run tidak boleh menambah pivot.'
        );
    }

    // ---------- 4. Guard terdaftar ----------

    public function test_guard_pengguna_terdaftar_dan_default_tetap_web(): void
    {
        $this->assertSame('web', config('auth.defaults.guard'), 'Default guard tidak boleh berubah.');

        $guard = auth()->guard('pengguna');
        $this->assertInstanceOf(Guard::class, $guard);

        $this->assertSame(
            Pengguna::class,
            config('auth.providers.penggunas.model'),
            'Provider penggunas harus menunjuk ke model Pengguna.'
        );
    }

    // ---------- 5. Warung tanpa telepon ----------

    public function test_warung_tanpa_telepon_dilewati_dengan_peringatan_log(): void
    {
        Log::spy();

        $nama = 'Warung Tanpa Nomor '.$this->teleponUnik();
        $warung = $this->buatWarung([
            'nama' => $nama,
            'telepon' => null,
        ]);

        // Tidak boleh melempar exception: warung tanpa telepon hanya dilewati.
        $ringkasan = app(MigrasiAkunPengguna::class)->jalankan();

        $this->assertGreaterThanOrEqual(1, $ringkasan['tanpa_telepon']);

        Log::shouldHaveReceived('warning')->atLeast()->once();

        // Tidak ada pengguna maupun pivot yang dibuat untuk warung ini.
        $this->assertFalse(
            Pengguna::query()->where('nama', $nama)->exists(),
            'Warung tanpa telepon tidak boleh menghasilkan pengguna.'
        );
        $this->assertFalse(
            DB::table('anggota_warung')->where('warung_id', $warung->id)->exists(),
            'Warung tanpa telepon tidak boleh menghasilkan pivot.'
        );
    }

    // ---------- 6. UID unik di level database ----------

    public function test_uid_unik_di_level_database_menolak_duplikat(): void
    {
        $uid = app(UidGenerator::class)->buat();

        DB::table('penggunas')->insert([
            'uid' => $uid,
            'nama' => 'Pengguna Pertama',
            'telepon' => $this->teleponUnik(),
            'password' => Hash::make('rahasia123'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        // Telepon sengaja BEDA supaya satu-satunya bentrok adalah UID.
        DB::table('penggunas')->insert([
            'uid' => $uid,
            'nama' => 'Pengguna Kedua',
            'telepon' => $this->teleponUnik(),
            'password' => Hash::make('rahasia123'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
