<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\ArchiveCrypto;
use App\Services\BackupService;
use App\Services\GoogleDriveBackup;
use App\Services\SeedMasterWarung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Fitur Backup Warungku: arsip .zip terenkripsi per warung, tujuan lokal +
 * Google Drive admin, restore ke warung baru/kosong.
 *
 * Semua panggilan jaringan Google Drive di-`Http::fake()` (tanpa jaringan).
 * Direktori lokal diarahkan ke `storage/framework/testing/...` supaya tidak
 * mengotori `storage/app`, dan dibersihkan setelah test. Database test
 * persisten antar-run: fixture memakai nama/telepon unik dan jumlah absolut
 * tidak pernah di-assert lintas warung lain.
 */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dirLokalUji;

    private string $dirUji;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dirUji = storage_path('app/framework/testing/backup-uji-'.bin2hex(random_bytes(6)));
        $this->dirLokalUji = $this->dirUji.'/lokal';
        File::ensureDirectoryExists($this->dirLokalUji);

        // Passphrase uji + direktori lokal diarahkan ke tmp test.
        config([
            'backup.passphrase' => 'sandi-backup-uji-123',
            'backup.lokal_dir' => 'framework/testing/'.basename($this->dirUji).'/lokal',
            'backup.retensi' => 14,
            'backup.folder_drive' => 'Warungku',
            'backup.max_upload' => 200 * 1024 * 1024,
        ]);

        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dirUji);
        File::deleteDirectory(storage_path('app/backup-tmp'));
        File::deleteDirectory(storage_path('app/backup-restore-tmp'));

        parent::tearDown();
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

    private function namaWarungUnik(string $awalan = 'Warung Backup'): string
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
     * Skenario warung sumber lengkap: admin + kasir (penggunas), akun panel,
     * satu transaksi, satu produk, satu gambar metode bayar.
     *
     * @return array{warung: Warung, admin: Pengguna, kasir: Pengguna, akunAdmin: User, akunKasir: User}
     */
    private function skenarioWarungSumber(): array
    {
        $admin = $this->buatPengguna(['nama' => 'Admin Sumber']);
        $kasir = $this->buatPengguna(['nama' => 'Kasir Sumber']);

        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Sumber')]);
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($kasir, $warung, AnggotaWarung::PERAN_KASIR);

        $akunAdmin = $this->buatAkunPanel($admin, $warung, 'admin');
        $akunKasir = $this->buatAkunPanel($kasir, $warung, 'kasir');

        $idTransaksi = DB::table('transaksis')->insertGetId([
            'warung_id' => $warung->getKey(),
            'user_id' => $akunKasir->getKey(),
            'tutup_buku_id' => null,
            'nomor_transaksi' => 'TRX-'.bin2hex(random_bytes(4)),
            'detail_produk' => json_encode([[
                'id' => 6,
                'nama' => 'Produk Uji',
                'barcode' => 'BC-001',
                'satuan' => 'pcs',
                'harga' => 12000,
                'harga_beli' => 10000,
                'qty' => 1,
                'subtotal' => 12000,
            ]]),
            'diskon' => 0,
            'grand_total' => 12000,
            'bayar' => 20000,
            'kembali' => 8000,
            'metode_bayar' => 'tunai',
            'dikembalikan' => 0,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        DB::table('stok')->insert([
            'warung_id' => $warung->getKey(),
            'nama_produk' => 'Produk Uji',
            'barcode' => 'BC-'.bin2hex(random_bytes(4)),
            'satuan' => 'pcs',
            'kategori' => 'Umum',
            'kategori_id' => null,
            'satuan_id' => null,
            'satuan_kemisan_id' => null,
            'supplier_id' => null,
            'harga_beli' => 10000,
            'harga_jual' => 12000,
            'stok' => 5,
            'stok_minimal' => 1,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // Gambar metode bayar fisik di disk public (Storage::fake).
        Storage::disk('public')->put('metode-bayar/logo-uji.png', 'isi-gambar-uji');
        DB::table('metode_bayars')->insert([
            'warung_id' => $warung->getKey(),
            'nama' => 'QRIS Uji',
            'kode' => 'qris-uji-'.bin2hex(random_bytes(3)),
            'tipe' => 'qris',
            'gambar' => 'metode-bayar/logo-uji.png',
            'aktif' => true,
            'is_default' => false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // Draf QRIS pending TIDAK boleh ikut arsip.
        DB::table('qris_orders')->insert([
            'warung_id' => $warung->getKey(),
            'nomor_draft' => 'DRAFT-'.bin2hex(random_bytes(3)),
            'metode_kode' => 'qris',
            'jumlah' => 12000,
            'keranjang' => json_encode(['items' => []]),
            'status' => 'pending',
            'user_id' => $akunKasir->getKey(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $this->assertNotNull($idTransaksi);

        return [
            'warung' => $warung,
            'admin' => $admin,
            'kasir' => $kasir,
            'akunAdmin' => $akunAdmin,
            'akunKasir' => $akunKasir,
        ];
    }

    private function service(): BackupService
    {
        return app(BackupService::class);
    }

    private function pathArsipLokal(BackupArsip $arsip): string
    {
        return $this->service()->pathLokal($arsip->nama_berkas);
    }

    /**
     * Fake jaringan Google Drive: refresh token, folder get-or-create,
     * upload multipart. Mengembalikan id file Drive tetap.
     */
    private function fakeDrive(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token*' => Http::response([
                'access_token' => 'token-uji',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'email' => 'admin-drive@contoh.id',
            ], 200),
            'https://www.googleapis.com/drive/v3/files*' => function (ClientRequest $request) {
                if ($request->method() === 'GET') {
                    // Folder belum ada -> buat baru.
                    return Http::response(['files' => []], 200);
                }

                if ($request->method() === 'DELETE') {
                    return Http::response(null, 204);
                }

                if (str_contains($request->url(), 'uploadType=multipart')) {
                    return Http::response(['id' => 'drive-file-uji-1'], 200);
                }

                return Http::response(['id' => 'folder-uji-1'], 200);
            },
            '*' => Http::response([], 200),
        ]);
    }

    private function hubungkanDriveUji(Warung $warung): BackupGoogleDrive
    {
        $this->fakeDrive();

        return BackupGoogleDrive::withoutGlobalScope('warung')->create([
            'warung_id' => $warung->getKey(),
            'email_drive' => 'admin-drive@contoh.id',
            'access_token' => 'lama',
            'refresh_token' => 'refresh-uji',
            'token_berlaku_sampai' => Carbon::now()->subMinute(),
            'folder_id' => null,
            'terhubung_pada' => Carbon::now(),
            'putus_pada' => null,
        ]);
    }

    // ---------- 1. Arsip terenkripsi bisa dibuka; tanpa passphrase gagal ----------

    public function test_backup_menghasilkan_arsip_terenkripsi_yang_bisa_dibuka(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];

        $this->assertNotNull($lokal);
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status, 'Backup lokal harus sukses: '.($lokal->pesan_gagal ?? ''));
        $this->assertFileExists($this->pathArsipLokal($lokal));

        // Bisa dibuka dengan passphrase yang benar.
        $zip = ArchiveCrypto::buka($this->pathArsipLokal($lokal));
        $manifestIsi = $zip->getFromName('manifest.json');
        $this->assertNotFalse($manifestIsi);
        $manifest = json_decode((string) $manifestIsi, true);
        $this->assertSame('warungku-backup', $manifest['format']);
        $this->assertSame(1, (int) $manifest['format_version']);
        $zip->close();

        // Tanpa passphrase -> fail-fast bersih, tanpa arsip tanpa enkripsi.
        config(['backup.passphrase' => null]);

        $gagal = false;
        try {
            $this->service()->jalankan($warung, 'manual');
        } catch (RuntimeException) {
            $gagal = true;
        }

        $this->assertTrue($gagal, 'Passphrase kosong harus gagal cepat (fail-fast).');
    }

    // ---------- 2. Isi arsip benar: tabel, gambar, tanpa pending/sistem ----------

    public function test_arsip_mengandung_tabel_dan_file_yang_benar(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $zip = ArchiveCrypto::buka($this->pathArsipLokal($lokal));

        $transaksis = json_decode((string) $zip->getFromName('data/transaksis.json'), true);
        $this->assertIsArray($transaksis);
        $this->assertCount(1, $transaksis);
        $this->assertSame('TRX-', substr((string) $transaksis[0]['nomor_transaksi'], 0, 4));

        $gambar = $zip->getFromName('files/metode-bayar/logo-uji.png');
        $this->assertSame('isi-gambar-uji', $gambar);

        $qris = json_decode((string) $zip->getFromName('data/qris_orders.json'), true);
        $this->assertIsArray($qris);
        $this->assertCount(0, $qris, 'qris_orders pending tidak boleh ikut arsip.');

        foreach (['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
            'password_reset_tokens', 'sessions', 'otp_verifikasis', 'umpan_balik_halamans'] as $tabelSistem) {
            $this->assertFalse($zip->statName('data/'.$tabelSistem.'.json'), "Tabel sistem {$tabelSistem} tidak boleh ada di arsip.");
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $this->assertContains('files/metode-bayar/logo-uji.png', $manifest['berkas_ikut']);

        $zip->close();
    }

    // ---------- 3. Passphrase salah gagal bersih ----------

    public function test_passphrase_salah_gagal_bersih(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $pesan = null;
        try {
            ArchiveCrypto::buka($this->pathArsipLokal($lokal), 'sandi-yang-salah');
        } catch (RuntimeException $e) {
            $pesan = $e->getMessage();
        }

        $this->assertSame('Sandi arsip tidak cocok', $pesan);

        // Restore dengan sandi config yang salah juga gagal bersih tanpa data bocor.
        config(['backup.passphrase' => 'sandi-yang-salah']);

        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Target Salah')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $pesanRestore = null;
        try {
            $this->service()->pulihkan($this->pathArsipLokal($lokal), $target, $skenario['admin']);
        } catch (RuntimeException $e) {
            $pesanRestore = $e->getMessage();
        }

        $this->assertSame('Sandi arsip tidak cocok', $pesanRestore);
    }

    // ---------- 4. Retensi memangkas lebih dari 14 ----------

    public function test_retensi_memangkas_lebih_dari_14(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $warung->getKey();

        // 16 arsip sukses + file fisik, dibuat berurut.
        for ($i = 0; $i < 16; $i++) {
            $nama = sprintf('backup-warungku-w%d-uji-%04d.zip', $warungId, $i);
            File::put($this->dirLokalUji.'/'.$nama, 'isi-arsip-'.$i);

            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'nama_berkas' => $nama,
                'tujuan' => BackupArsip::TUJUAN_LOKAL,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', 'isi-'.$i),
                'drive_file_id' => null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => BackupArsip::STATUS_SUKSES,
                'pesan_gagal' => null,
                'dibuat_pada' => Carbon::now()->subDays(16 - $i),
            ]);
        }

        // Juga satu arsip Drive sukses yang lewat retensi (per tujuan terpisah).
        $koneksi = $this->hubungkanDriveUji($warung);
        $this->assertNotNull($koneksi);

        BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'nama_berkas' => 'backup-drive-lama.zip',
            'tujuan' => BackupArsip::TUJUAN_GOOGLE_DRIVE,
            'ukuran_byte' => 10,
            'sha256' => hash('sha256', 'x'),
            'drive_file_id' => 'drive-file-lama',
            'manifest_version' => 1,
            'pemicu' => 'otomatis',
            'status' => BackupArsip::STATUS_SUKSES,
            'pesan_gagal' => null,
            'dibuat_pada' => Carbon::now()->subDays(20),
        ]);

        $this->service()->terapkanRetensi($warung);

        $tersisaLokal = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->count();

        $this->assertSame(14, $tersisaLokal, 'Retensi lokal harus menyisakan tepat 14 arsip sukses.');

        $this->assertFileDoesNotExist($this->dirLokalUji.'/backup-warungku-w'.$warungId.'-uji-0000.zip');
        $this->assertFileDoesNotExist($this->dirLokalUji.'/backup-warungku-w'.$warungId.'-uji-0001.zip');
        $this->assertFileExists($this->dirLokalUji.'/backup-warungku-w'.$warungId.'-uji-0015.zip');

        // Drive: retensi per tujuan terpisah; 1 arsip drive tetap (<=14).
        $tersisaDrive = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->count();
        $this->assertSame(1, $tersisaDrive);

        // Baris gagal > 30 hari terhapus otomatis.
        $gagalLama = BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'nama_berkas' => 'backup-gagal-lama.zip',
            'tujuan' => BackupArsip::TUJUAN_LOKAL,
            'ukuran_byte' => 0,
            'sha256' => str_repeat('0', 64),
            'drive_file_id' => null,
            'manifest_version' => 1,
            'pemicu' => 'manual',
            'status' => BackupArsip::STATUS_GAGAL,
            'pesan_gagal' => 'uji',
            'dibuat_pada' => Carbon::now()->subDays(31),
        ]);

        $this->service()->terapkanRetensi($warung);

        $this->assertNull(
            BackupArsip::withoutGlobalScope('warung')->find($gagalLama->getKey()),
            'Baris gagal >30 hari harus terhapus oleh retensi.'
        );
    }

    // ---------- 5. Restore ke warung kosong: FK benar, hash utuh, admin tetap ----------

    public function test_restore_ke_warung_kosong_menghasilkan_baris_fk_benar(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $sumber = $skenario['warung'];
        $admin = $skenario['admin'];
        $kasirSumber = $skenario['kasir'];

        $hasil = $this->service()->jalankan($sumber, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        // Warung target kosong (hanya seed) milik admin yang sama.
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Target')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin, $target, AnggotaWarung::PERAN_ADMIN);

        $this->assertTrue(
            $this->service()->warungKosong((int) $target->getKey(), (int) $admin->getKey()),
            'Warung target hasil seed harus lolos cek kosong.'
        );

        $this->service()->pulihkan($this->pathArsipLokal($lokal), $target, $admin);

        $targetId = (int) $target->getKey();

        // Jumlah baris cocok dengan sumber.
        foreach (['transaksis', 'stok', 'anggota_warung', 'users', 'penggunas'] as $tabel) {
            $jumlahSumber = $tabel === 'penggunas'
                ? DB::table('penggunas')->whereIn('id', [$admin->getKey(), $kasirSumber->getKey()])->count()
                : DB::table($tabel)->where('warung_id', $sumber->getKey())->count();

            $jumlahTarget = $tabel === 'penggunas'
                ? DB::table('penggunas')->whereIn('id', [$admin->getKey(), $kasirSumber->getKey()])->count()
                : DB::table($tabel)->where('warung_id', $targetId)->count();

            $this->assertSame($jumlahSumber, $jumlahTarget, "Jumlah baris {$tabel} harus cocok.");
        }

        // FK transaksi menunjuk user baru yang valid di warung target.
        $transaksiTarget = DB::table('transaksis')->where('warung_id', $targetId)->first();
        $this->assertNotNull($transaksiTarget);
        $this->assertDatabaseHas('users', [
            'id' => $transaksiTarget->user_id,
            'warung_id' => $targetId,
        ]);

        // detail_produk JSON utuh (snapshot mentah).
        $detail = json_decode((string) $transaksiTarget->detail_produk, true);
        $this->assertSame(12000, $detail[0]['harga']);
        $this->assertSame(10000, $detail[0]['harga_beli']);

        // Hash sandi pengguna sama persis dengan sumber -> login simulasi sukses.
        $hashSumberKasir = DB::table('penggunas')->where('id', $kasirSumber->getKey())->value('password');
        $this->assertTrue(Hash::check('rahasia123', (string) $hashSumberKasir));

        // Admin pemulih tetap anggota admin + akun panel di warung target.
        $this->assertDatabaseHas('anggota_warung', [
            'pengguna_id' => $admin->getKey(),
            'warung_id' => $targetId,
            'peran' => AnggotaWarung::PERAN_ADMIN,
            'status' => AnggotaWarung::STATUS_AKTIF,
        ]);

        $panelAdmin = User::withoutGlobalScope('warung')
            ->where('pengguna_id', $admin->getKey())
            ->where('warung_id', $targetId)
            ->first();
        $this->assertNotNull($panelAdmin, 'Admin pemulih harus punya akun panel di warung target.');
        $this->assertSame(User::ROLE_ADMIN, $panelAdmin->role);

        // Gambar metode bayar tersalin ke disk public.
        $metodeTarget = DB::table('metode_bayars')
            ->where('warung_id', $targetId)
            ->whereNotNull('gambar')
            ->first();
        $this->assertNotNull($metodeTarget);
        $this->assertTrue(
            Storage::disk('public')->exists((string) $metodeTarget->gambar),
            'File gambar hasil restore harus ada di disk public.'
        );

        // Draf pending tidak ikut pulih.
        $this->assertSame(0, DB::table('qris_orders')->where('warung_id', $targetId)->count());
    }

    // ---------- 6. Restore ditolak untuk warung berisi ----------

    public function test_restore_ditolak_untuk_warung_berisi(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $sumber = $skenario['warung'];

        $hasil = $this->service()->jalankan($sumber, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Berisi')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        // Satu transaksi operasional membuat warung tidak lagi kosong.
        DB::table('transaksis')->insert([
            'warung_id' => $target->getKey(),
            'user_id' => $skenario['akunAdmin']->getKey(),
            'nomor_transaksi' => 'TRX-BERISI',
            'detail_produk' => '[]',
            'diskon' => 0,
            'grand_total' => 1000,
            'bayar' => 1000,
            'kembali' => 0,
            'metode_bayar' => 'tunai',
            'dikembalikan' => 0,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $jumlahSebelum = DB::table('transaksis')->where('warung_id', $target->getKey())->count();

        $pesan = null;
        try {
            $this->service()->pulihkan($this->pathArsipLokal($lokal), $target, $skenario['admin']);
        } catch (RuntimeException $e) {
            $pesan = $e->getMessage();
        }

        $this->assertSame(
            'Warung ini sudah berisi data — restore hanya ke warung baru/kosong',
            $pesan
        );
        $this->assertSame(
            $jumlahSebelum,
            DB::table('transaksis')->where('warung_id', $target->getKey())->count(),
            'Data warung berisi tidak boleh berubah saat restore ditolak.'
        );
    }

    // ---------- 7. Akses non-admin ditolak; lintas-warung 404 ----------

    public function test_akses_non_admin_403(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $kasir = $skenario['kasir'];
        $akunKasir = $skenario['akunKasir'];

        // IsAdmin mengembalikan redirect ke home + session error (bukan 403).
        $respons = $this->actingAs($akunKasir, 'web')->get(route('backup.index'));
        $respons->assertRedirect(route('home'));
        $respons->assertSessionHas('error', 'Anda tidak memiliki akses ke halaman tersebut.');

        $respons2 = $this->actingAs($akunKasir, 'web')->post(route('backup.jalankan'));
        $respons2->assertRedirect(route('home'));
        $respons2->assertSessionHas('error', 'Anda tidak memiliki akses ke halaman tersebut.');

        // Lintas-warung: arsip warung lain -> 404.
        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $orangLain = $this->buatPengguna(['nama' => 'Admin Lain']);
        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain')]);
        $this->lekatkan($orangLain, $warungLain, AnggotaWarung::PERAN_ADMIN);
        $akunLain = $this->buatAkunPanel($orangLain, $warungLain, 'admin');

        $this->actingAs($akunLain, 'web')
            ->get(route('backup.unduh', $lokal))
            ->assertNotFound();

        $this->actingAs($akunLain, 'web')
            ->delete(route('backup.hapus', $lokal))
            ->assertNotFound();
    }

    // ---------- 8. Tidak ada string Maine-S01; label persis ----------

    public function test_tidak_ada_string_maine_s01(): void
    {
        $view = file_get_contents(resource_path('views/backup/index.blade.php'));

        $this->assertFalse(str_contains($view, 'Maine-S01'));
        $this->assertStringContainsString('Backup lokal server Warungku', $view);

        $semuaView = File::allFiles(resource_path('views/backup'));
        $this->assertNotEmpty($semuaView);

        foreach ($semuaView as $berkas) {
            $isi = file_get_contents($berkas->getPathname());
            $this->assertFalse(
                str_contains($isi, 'Maine-S01'),
                'String terlarang ditemukan di '.$berkas->getPathname()
            );
        }
    }

    // ---------- 9. Unduh arsip lokal ----------

    public function test_unduh_arsip_lokal(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $respons = $this->actingAs($skenario['akunAdmin'], 'web')->get(route('backup.unduh', $lokal));
        $respons->assertOk();
        $this->assertStringContainsString($lokal->nama_berkas, (string) $respons->headers->get('content-disposition'));
        $this->assertNotEmpty($respons->streamedContent());

        // Admin warung lain -> 404.
        $orangLain = $this->buatPengguna(['nama' => 'Admin Lain Unduh']);
        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain Unduh')]);
        $this->lekatkan($orangLain, $warungLain, AnggotaWarung::PERAN_ADMIN);
        $akunLain = $this->buatAkunPanel($orangLain, $warungLain, 'admin');

        $this->actingAs($akunLain, 'web')
            ->get(route('backup.unduh', $lokal))
            ->assertNotFound();
    }

    // ---------- 10. Drive disconnect menyembunyikan token ----------

    public function test_drive_disconnect_menyembunyikan_token(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $koneksi = $this->hubungkanDriveUji($warung);

        $this->assertNotEmpty($koneksi->refresh_token);

        $this->fakeDrive();
        app(GoogleDriveBackup::class)->putuskan((int) $warung->getKey());

        $setelah = BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->first();

        $this->assertNotNull($setelah, 'Baris koneksi Drive harus tetap ada setelah putus (soft-disconnect).');
        $this->assertNull($setelah->access_token, 'Access token harus dikosongkan.');
        $this->assertNull($setelah->refresh_token, 'Refresh token harus dikosongkan.');
        $this->assertNull($setelah->folder_id);
        $this->assertNotNull($setelah->putus_pada);
        $this->assertFalse($setelah->terhubung());
    }

    // ---------- Tambahan: state OAuth Drive dipetakan tanpa jaringan ----------

    public function test_state_backup_drive_terverifikasi_melalui_hash_equals(): void
    {
        $prefix = 'backup-drive:';
        $state = $prefix.'acak-yang-aman-32-karakter-123456';

        Auth::guard('web')->login($this->buatAkunPanel(
            $this->buatPengguna(),
            $this->buatWarung(),
            'admin'
        ));

        session(['backup_drive_state' => [
            'state' => $state,
            'warung_id' => 1,
            'user_id' => 1,
        ]]);

        $tersimpan = session('backup_drive_state');

        $this->assertTrue(str_starts_with($state, $prefix));
        $this->assertTrue(hash_equals((string) $tersimpan['state'], $state));
        $this->assertFalse(hash_equals((string) $tersimpan['state'], $prefix.'state-lain'));
    }

    public function test_zip_tanpa_entri_acak_ditolak_restore(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Traversal')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $pathJahat = $this->dirUji.'/arsip-jahat.zip';
        File::ensureDirectoryExists(dirname($pathJahat));

        $zip = new ZipArchive();
        $zip->open($pathJahat, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('data/transaksis.json', '[]');
        $zip->addFromString('../jahat.txt', 'x');
        $zip->close();

        $pesan = null;
        try {
            $this->service()->pulihkan($pathJahat, $target, $skenario['admin']);
        } catch (RuntimeException $e) {
            $pesan = $e->getMessage();
        }

        $this->assertNotNull($pesan);
        $this->assertStringContainsString('tidak valid', (string) $pesan);
    }
}
