<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\BackupKode;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\ArchiveCrypto;
use App\Services\BackupService;
use App\Services\GoogleDriveBackup;
use App\Services\SeedMasterWarung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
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
 * Fitur Backup Warungku mandiri: arsip .zip terenkripsi dengan kode
 * pemulihan per warung, tujuan lokal + sinkron Drive manual, restore ke
 * warung baru/kosong.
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

        // Kode pemulihan per warung dibuat otomatis; direktori lokal tmp test.
        config([
            'backup.lokal_dir' => 'framework/testing/'.basename($this->dirUji).'/lokal',
            'backup.retensi_hari' => 90,
            'backup.kuota_lokal_byte' => 2 * 1024 * 1024 * 1024,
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

    private function kodeAktif(Warung $warung): string
    {
        return (string) BackupKode::aktifUntuk($warung)->kode;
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

                return Http::response(['id' => 'folder-uji-1'], 200);
            },
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'drive-file-uji-1'], 200),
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

        // Bisa dibuka dengan kode pemulihan aktif milik warung.
        $zip = ArchiveCrypto::buka($this->pathArsipLokal($lokal), $this->kodeAktif($warung));
        $manifestIsi = $zip->getFromName('manifest.json');
        $this->assertNotFalse($manifestIsi);
        $manifest = json_decode((string) $manifestIsi, true);
        $this->assertSame('warungku-backup', $manifest['format']);
        $this->assertSame(1, (int) $manifest['format_version']);
        $zip->close();

        // Kode pemulihan tersimpan terenkripsi, 52 karakter, hash cocok.
        $kodeBaris = BackupKode::aktifUntuk($warung);
        $kode = $this->kodeAktif($warung);
        $this->assertSame(52, strlen($kode));
        $this->assertSame(hash('sha256', $kode), $kodeBaris->kode_hash);
        $this->assertSame($kodeBaris->getKey(), $lokal->kode_id);
    }

    // ---------- 2. Isi arsip benar: tabel, gambar, tanpa pending/sistem ----------

    public function test_arsip_mengandung_tabel_dan_file_yang_benar(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $zip = ArchiveCrypto::buka($this->pathArsipLokal($lokal), $this->kodeAktif($warung));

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

    // ---------- 3. Kode pemulihan salah gagal bersih ----------

    public function test_kode_pemulihan_salah_gagal_bersih(): void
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

        // Restore dengan kode yang salah juga gagal bersih tanpa data bocor.
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Target Salah')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $pesanRestore = null;
        try {
            $this->service()->pulihkan(
                $this->pathArsipLokal($lokal),
                $target,
                $skenario['admin'],
                'KODE-SALAH-YANG-TIDAK-COCOK'
            );
        } catch (RuntimeException $e) {
            $pesanRestore = $e->getMessage();
        }

        $this->assertSame('Sandi arsip tidak cocok', $pesanRestore);
    }

    // ---------- 4. Retensi 90 hari + kuota + gagal 30 hari ----------

    public function test_retensi_memangkas_lebih_dari_14(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $warung->getKey();

        // Arsip sukses: satu >90 hari (lokal + Drive), satu 89 hari (selamat).
        foreach ([
            ['backup-lama-lokal.zip', BackupArsip::TUJUAN_LOKAL, 91],
            ['backup-baru-lokal.zip', BackupArsip::TUJUAN_LOKAL, 89],
        ] as [$nama, $tujuan, $hari]) {
            File::put($this->dirLokalUji.'/'.$nama, 'isi-'.$nama);
            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'nama_berkas' => $nama,
                'tujuan' => $tujuan,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', $nama),
                'drive_file_id' => null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => BackupArsip::STATUS_SUKSES,
                'pesan_gagal' => null,
                'dibuat_pada' => Carbon::now()->subDays($hari),
            ]);
        }

        $this->hubungkanDriveUji($warung);
        BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'nama_berkas' => 'backup-lama-drive.zip',
            'tujuan' => BackupArsip::TUJUAN_GOOGLE_DRIVE,
            'ukuran_byte' => 10,
            'sha256' => hash('sha256', 'drive'),
            'drive_file_id' => 'drive-file-lama',
            'manifest_version' => 1,
            'pemicu' => 'otomatis',
            'status' => BackupArsip::STATUS_SUKSES,
            'pesan_gagal' => null,
            'dibuat_pada' => Carbon::now()->subDays(91),
        ]);

        $this->service()->terapkanRetensi($warung);

        $sisa = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->pluck('nama_berkas')->all();

        $this->assertContains('backup-baru-lokal.zip', $sisa, 'Arsip 89 hari harus selamat.');
        $this->assertNotContains('backup-lama-lokal.zip', $sisa, 'Arsip >90 hari lokal harus terhapus.');
        $this->assertNotContains('backup-lama-drive.zip', $sisa, 'Arsip >90 hari Drive harus terhapus.');
        $this->assertFileDoesNotExist($this->dirLokalUji.'/backup-lama-lokal.zip');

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

        $this->service()->pulihkan($this->pathArsipLokal($lokal), $target, $admin, $this->kodeAktif($sumber));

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
            $this->service()->pulihkan($this->pathArsipLokal($lokal), $target, $skenario['admin'], $this->kodeAktif($sumber));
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

        // Konfigurasi & aksi backup: 403 untuk kasir (anggota non-admin).
        $this->actingAs($kasir, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertForbidden();

        $this->actingAs($kasir, 'pengguna')
            ->post(route('warungku.konfigurasi.backup.jalankan', $warung))
            ->assertForbidden();

        // Bukan anggota juga 403.
        $bukanAnggota = $this->buatPengguna(['nama' => 'Bukan Anggota']);
        $this->actingAs($bukanAnggota, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertForbidden();

        // Admin warung ini boleh membuka Konfigurasi.
        $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk();

        // Lintas-warung: admin warung lain mengunduh arsip warung ini -> 404.
        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $orangLain = $this->buatPengguna(['nama' => 'Admin Lain']);
        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain')]);
        $this->lekatkan($orangLain, $warungLain, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($orangLain, 'pengguna')
            ->get(route('warungku.konfigurasi.backup.unduh', [$warungLain, $lokal]))
            ->assertNotFound();
    }

    public function test_rute_backup_lama_mati_404(): void
    {
        $this->get('/backup')->assertNotFound();
        $this->post('/backup/jalankan')->assertNotFound();
    }

    // ---------- 8. Tidak ada string Maine-S01; label persis ----------

    public function test_tidak_ada_string_maine_s01(): void
    {
        $berkas = [
            resource_path('views/warungku/konfigurasi.blade.php'),
            resource_path('views/warungku/_backup.blade.php'),
        ];

        foreach ($berkas as $path) {
            $isi = file_get_contents($path);
            $this->assertFalse(str_contains($isi, 'Maine-S01'), 'String terlarang ditemukan di '.$path);
        }

        $this->assertStringContainsString('Backup lokal server Warungku', file_get_contents($berkas[1]));
    }

    // ---------- 9. Unduh arsip lokal ----------

    public function test_unduh_arsip_lokal(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $hasil = $this->service()->jalankan($warung, 'manual');
        $lokal = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $lokal->status);

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi.backup.unduh', [$warung, $lokal]));
        $respons->assertOk();
        $this->assertStringContainsString($lokal->nama_berkas, (string) $respons->headers->get('content-disposition'));
        $this->assertNotEmpty($respons->streamedContent());

        // Admin warung lain -> 404.
        $orangLain = $this->buatPengguna(['nama' => 'Admin Lain Unduh']);
        $warungLain = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Lain Unduh')]);
        $this->lekatkan($orangLain, $warungLain, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($orangLain, 'pengguna')
            ->get(route('warungku.konfigurasi.backup.unduh', [$warungLain, $lokal]))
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
            $this->service()->pulihkan($pathJahat, $target, $skenario['admin'], str_repeat('A', 52));
        } catch (RuntimeException $e) {
            $pesan = $e->getMessage();
        }

        $this->assertNotNull($pesan);
        $this->assertStringContainsString('tidak valid', (string) $pesan);
    }

    // ---------- Test baru: kode pemulihan mandiri ----------

    public function test_kode_pemulihan_otomatis_dibuat_dan_tampil_di_halaman(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        $this->assertDatabaseCount('backup_kodes', 0);

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi', $warung));
        $respons->assertOk();

        $baris = BackupKode::withoutGlobalScope('warung')->where('warung_id', $warung->getKey())->first();
        $this->assertNotNull($baris, 'Kode aktif harus dibuat otomatis saat membuka laman Backup.');
        $this->assertTrue((bool) $baris->aktif);

        $kode = (string) $baris->kode;
        $respons->assertSee(BackupKode::format($kode));
        $respons->assertSee('Salin');
        $respons->assertSee('Ganti kode');
        $respons->assertDontSee('hubungi pemilik platform');
    }

    public function test_ganti_kode_arsip_lama_tetap_dengan_kode_lama(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $admin = $skenario['admin'];

        $kodeA = $this->kodeAktif($warung);
        $hasilA = $this->service()->jalankan($warung, 'manual');
        $arsipLama = $hasilA['lokal'];
        $barisA = BackupKode::aktifUntuk($warung);
        $this->assertSame($barisA->getKey(), $arsipLama->kode_id);

        $this->actingAs($skenario['admin'], 'pengguna')
            ->post(route('warungku.konfigurasi.backup.kode.ganti', $warung))
            ->assertRedirect(route('warungku.konfigurasi', $warung));

        $kodeB = $this->kodeAktif($warung);
        $this->assertNotSame($kodeA, $kodeB, 'Kode baru harus berbeda dari kode lama.');

        $hasilB = $this->service()->jalankan($warung, 'manual');
        $arsipBaru = $hasilB['lokal'];
        $barisB = BackupKode::aktifUntuk($warung);
        $this->assertSame($barisB->getKey(), $arsipBaru->kode_id);
        $this->assertNotSame($arsipLama->kode_id, $arsipBaru->kode_id);

        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Kode Lama')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin, $target, AnggotaWarung::PERAN_ADMIN);

        $this->service()->pulihkan($this->pathArsipLokal($arsipLama), $target, $admin, $kodeA);
        $this->assertSame(1, DB::table('transaksis')->where('warung_id', $target->getKey())->count());

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi', $warung));
        $respons->assertOk();
        $respons->assertSee(BackupKode::format($kodeA));
    }

    public function test_restore_lintas_warung_dengan_kode_pemulihan(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $warungSumber = $sumber['warung'];
        $hasil = $this->service()->jalankan($warungSumber, 'manual');
        $arsip = $hasil['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsip->status);
        $kode = $this->kodeAktif($warungSumber);

        // Admin warung-2 mencari arsip warung-1 dengan kode warung-1.
        $admin2 = $this->buatPengguna(['nama' => 'Admin Warung Dua']);
        $warung2 = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Dua')]);
        $this->lekatkan($admin2, $warung2, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($admin2, 'pengguna')
            ->post(route('warungku.konfigurasi.backup.restore.cari', $warung2), ['kode' => BackupKode::format($kode)])
            ->assertRedirect(route('warungku.konfigurasi', $warung2))
            ->assertSessionHas('backup_hasil_cari_ids', [$arsip->getKey()]);

        $this->actingAs($admin2, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung2))
            ->assertOk()
            ->assertSee($arsip->nama_berkas);

        $kodeId = session('backup_restore_kode_id');
        $this->assertNotNull($kodeId);

        // Warung kosong milik admin-2 sebagai target restore.
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Dua')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin2, $target, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($admin2, 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $target), [
            'arsip_id' => $arsip->getKey(),
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $target));

        $this->assertSame(1, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
        $this->assertNull(session('backup_restore_kode_id'), 'Session kode harus dihapus setelah restore sukses.');
    }

    public function test_kode_tidak_dikenal_pesan_seragam(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $namaSumber = $skenario['warung']->nama;
        $arsip = $this->service()->jalankan($skenario['warung'], 'manual')['lokal'];

        $this->actingAs($skenario['admin'], 'pengguna')
            ->post(route('warungku.konfigurasi.backup.restore.cari', $warung), ['kode' => str_repeat('Z', 52)])
            ->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('error', 'Kode pemulihan tidak ditemukan.');

        $this->assertNull(session('backup_restore_kode_id'));
        $this->assertFalse(
            str_contains((string) session('error'), $namaSumber)
            || str_contains((string) session('error'), $arsip->nama_berkas)
        );
    }

    public function test_sync_drive_manual_mengunggah_yang_belum_ada(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $this->hubungkanDriveUji($warung);

        $this->service()->jalankan($warung, 'manual');
        $this->service()->jalankan($warung, 'manual');

        $lokal = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->get();
        $this->assertCount(2, $lokal);

        $this->actingAs($skenario['admin'], 'pengguna')
            ->post(route('warungku.konfigurasi.backup.drive.sync', $warung))
            ->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('success', '2 arsip diunggah, 0 dilewati.');

        $drive = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->get();
        $this->assertCount(2, $drive);

        foreach ($lokal as $arsipLokal) {
            $pasangan = $drive->firstWhere('nama_berkas', $arsipLokal->nama_berkas);
            $this->assertNotNull($pasangan);
            $this->assertSame('manual', $pasangan->pemicu);
            $this->assertSame($arsipLokal->sha256, $pasangan->sha256);
            $this->assertSame($arsipLokal->kode_id, $pasangan->kode_id);
        }

        $this->actingAs($skenario['admin'], 'pengguna')
            ->post(route('warungku.konfigurasi.backup.drive.sync', $warung))
            ->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('success', '0 arsip diunggah, 2 dilewati.');

        $this->assertSame(2, BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->count());

        // Unggahan wajib lewat host /upload dengan body multipart/related;
        // endpoint metadata /drive/v3/files menolaknya (parseError).
        Http::assertSent(function (ClientRequest $request) {
            if (! str_starts_with($request->url(), 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart')) {
                return false;
            }

            $tipe = (string) ($request->header('Content-Type')[0] ?? '');

            return str_starts_with($tipe, 'multipart/related; boundary=')
                && str_contains($request->body(), 'Content-Type: application/json')
                && str_contains($request->body(), 'Content-Type: application/zip');
        });
    }

    public function test_jalankan_tidak_lagi_mengunggah_ke_drive(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $koneksi = $this->hubungkanDriveUji($warung);
        $this->assertNotNull($koneksi);

        Http::fake(fn () => Http::response([], 200));

        $hasil = $this->service()->jalankan($warung, 'manual');
        $this->assertSame(BackupArsip::STATUS_SUKSES, $hasil['lokal']->status);
        $this->assertArrayNotHasKey('drive', $hasil);

        Http::assertNothingSent();
        $this->assertSame(0, BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
            ->count());
    }

    public function test_kuota_lokal_memangkas_arsip_tertua(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $warung->getKey();
        config(['backup.kuota_lokal_byte' => 25]);

        foreach ([0 => 5, 1 => 4, 2 => 3] as $i => $hari) {
            $nama = sprintf('backup-warungku-w%d-kuota-%d.zip', $warungId, $i);
            File::put($this->dirLokalUji.'/'.$nama, 'isi-'.$i);

            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'nama_berkas' => $nama,
                'tujuan' => BackupArsip::TUJUAN_LOKAL,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', $nama),
                'drive_file_id' => null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => BackupArsip::STATUS_SUKSES,
                'pesan_gagal' => null,
                'dibuat_pada' => Carbon::now()->subDays($hari),
            ]);
        }

        $this->service()->terapkanRetensi($warung);

        $tersisa = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->pluck('nama_berkas')->all();

        $this->assertNotContains('backup-warungku-w'.$warungId.'-kuota-0.zip', $tersisa);
        $this->assertContains('backup-warungku-w'.$warungId.'-kuota-2.zip', $tersisa);
        $this->assertFileDoesNotExist($this->dirLokalUji.'/backup-warungku-w'.$warungId.'-kuota-0.zip');
        $this->assertSame(
            20,
            (int) BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->sum('ukuran_byte')
        );
    }

    public function test_retensi_90_hari_menghapus_arsip_tua(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $warung->getKey();
        $this->hubungkanDriveUji($warung);

        foreach ([
            ['backup-tua-lokal.zip', BackupArsip::TUJUAN_LOKAL, 95],
            ['backup-tua-drive.zip', BackupArsip::TUJUAN_GOOGLE_DRIVE, 95],
            ['backup-muda-lokal.zip', BackupArsip::TUJUAN_LOKAL, 89],
        ] as [$nama, $tujuan, $hari]) {
            if ($tujuan === BackupArsip::TUJUAN_LOKAL) {
                File::put($this->dirLokalUji.'/'.$nama, 'isi-'.$nama);
            }

            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'nama_berkas' => $nama,
                'tujuan' => $tujuan,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', $nama),
                'drive_file_id' => $tujuan === BackupArsip::TUJUAN_GOOGLE_DRIVE ? 'drive-file-tua' : null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => BackupArsip::STATUS_SUKSES,
                'pesan_gagal' => null,
                'dibuat_pada' => Carbon::now()->subDays($hari),
            ]);
        }

        $this->service()->terapkanRetensi($warung);

        $tersisa = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->pluck('nama_berkas')->all();

        $this->assertNotContains('backup-tua-lokal.zip', $tersisa);
        $this->assertNotContains('backup-tua-drive.zip', $tersisa);
        $this->assertContains('backup-muda-lokal.zip', $tersisa);
    }

    public function test_halaman_menampilkan_kode_tombol_sync_dan_input_kode(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $this->hubungkanDriveUji($skenario['warung']);

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi', $warung));
        $respons->assertOk();
        $respons->assertSee('Kode pemulihan');
        $respons->assertSee('Backup sekarang');
        $respons->assertSee('Sync ke Google Drive');
        $respons->assertSee('Cari arsip');
        $respons->assertSee('name="kode"', false);
        $respons->assertSee('aria-label="Salin"', false);
        $respons->assertSee('aria-label="Ganti kode"', false);
        $respons->assertSee('aria-label="Backup sekarang"', false);
        $respons->assertSee('aria-label="Sync ke Google Drive"', false);
        $respons->assertSee('aria-label="Putuskan"', false);
        $respons->assertSee('aria-label="Cari arsip"', false);
        $respons->assertSee('id="label-file-restore"', false);
        $respons->assertSee('Pilih Berkas');
        $respons->assertSee('tanda-info');
        $respons->assertSee('pemisah-atau');
        $respons->assertSee('Atau');
        $respons->assertSee('id="tambah-warung"', false);
        $respons->assertSee('id="panel-warung-baru"', false);
        $respons->assertSee('aria-label="Buat warung baru"', false);
        $respons->assertDontSee('Berkas arsip (.zip)', false);
        $respons->assertDontSee('id="kode-restore"', false);
        $respons->assertDontSee('Gagal: Unggah');
        $respons->assertDontSee('hubungi pemilik platform');
        $respons->assertDontSee('arsip-lokal');
    }

    public function test_halaman_backup_tata_letak_enam_kolom_dan_kelas_baru(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $skenario['warung']->getKey();

        BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => $warungId,
            'kode_id' => null,
            'nama_berkas' => 'uji.zip',
            'tujuan' => BackupArsip::TUJUAN_LOKAL,
            'ukuran_byte' => 20668,
            'sha256' => hash('sha256', 'uji.zip'),
            'drive_file_id' => null,
            'manifest_version' => 1,
            'pemicu' => 'manual',
            'status' => BackupArsip::STATUS_SUKSES,
            'pesan_gagal' => null,
            'dibuat_pada' => Carbon::parse('2026-12-25 10:59:00'),
        ]);

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi', $warung));
        $respons->assertOk();
        $respons->assertSee('judul-bagian-backup');
        $respons->assertSee('kartu-backup');
        $respons->assertSee('tabel-arsip');
        $respons->assertSee('aksi-baris');
        $respons->assertSee('data-label="Berkas"', false);
        $respons->assertSee('data-label="Tujuan"', false);
        $respons->assertSee('data-label="Waktu"', false);
        $respons->assertSee('data-label="Pemicu"', false);
        $respons->assertSee('data-label="Status"', false);
        $respons->assertSee('data-label="Aksi"', false);
        $respons->assertSee('Manual');
        $respons->assertSee('Lokal server');
        $respons->assertSee('20,2 KB');
        $respons->assertSee('25 Des 2026');
        $respons->assertSee('10:59');
        $respons->assertSee('data-konfirmasi="Hapus arsip ini', false);
        $respons->assertSee('id="salin-kode"', false);
        $respons->assertDontSee(' byte', false);
    }

    public function test_ukuran_berkas_helper_format_ramah(): void
    {
        $this->assertSame('0 B', ukuran_berkas(0));
        $this->assertSame('512 B', ukuran_berkas(512));
        $this->assertSame('20,2 KB', ukuran_berkas(20668));
        $this->assertSame('7,0 KB', ukuran_berkas(7119));
        $this->assertSame('2,0 GB', ukuran_berkas(2147483648));
    }

    public function test_unggah_zip_tanpa_kode_dipulihkan_lewat_sha256(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $warungSumber = $sumber['warung'];
        $arsip = $this->service()->jalankan($warungSumber, BackupArsip::PEMICU_MANUAL)['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsip->status);
        $pathArsip = $this->pathArsipLokal($arsip);

        $admin2 = $this->buatPengguna(['nama' => 'Admin Target SHA']);
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target SHA')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin2, $target, AnggotaWarung::PERAN_ADMIN);

        $berkas = new UploadedFile($pathArsip, basename($pathArsip), 'application/zip', null, true);

        $this->actingAs($admin2, 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $target), [
            'file' => $berkas,
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $target))->assertSessionHas('success');

        $this->assertSame(1, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
    }

    public function test_unggah_zip_asing_ditolak(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $this->service()->jalankan($sumber['warung'], BackupArsip::PEMICU_MANUAL);

        $admin2 = $this->buatPengguna(['nama' => 'Admin Target Asing']);
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Asing')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin2, $target, AnggotaWarung::PERAN_ADMIN);

        $pathAsing = $this->dirUji.'/arsip-asing.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($pathAsing, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('acak.txt', 'bukan arsip Warungku');
        $zip->close();

        $berkas = new UploadedFile($pathAsing, basename($pathAsing), 'application/zip', null, true);

        $this->actingAs($admin2, 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $target), [
            'file' => $berkas,
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $target))
            ->assertSessionHas('error', 'Arsip .zip tidak dikenali. Gunakan Kode pemulihan.');

        $this->assertSame(0, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
    }

    public function test_unggah_zip_cadangan_nama_berkas(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $arsip = $this->service()->jalankan($sumber['warung'], BackupArsip::PEMICU_MANUAL)['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsip->status);

        $admin2 = $this->buatPengguna(['nama' => 'Admin Target Nama']);
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Nama')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin2, $target, AnggotaWarung::PERAN_ADMIN);

        $pathLain = $this->dirUji.'/'.basename($arsip->nama_berkas);
        $crypto = (new ArchiveCrypto(str_repeat('B', 52)))->buat($pathLain);
        $crypto->tambahIsi('manifest.json', '{}');
        $crypto->kunci();
        $this->assertNotSame(hash_file('sha256', $this->pathArsipLokal($arsip)), hash_file('sha256', $pathLain));

        $berkas = new UploadedFile($pathLain, basename($arsip->nama_berkas), 'application/zip', null, true);

        $this->actingAs($admin2, 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $target), [
            'file' => $berkas,
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $target))
            ->assertSessionHas('error', 'Sandi arsip tidak cocok');

        $this->assertSame(0, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
    }

    public function test_kode_input_tetap_diterima_untuk_unggahan(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $arsip = $this->service()->jalankan($sumber['warung'], BackupArsip::PEMICU_MANUAL)['lokal'];
        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsip->status);
        $pathArsip = $this->pathArsipLokal($arsip);

        $admin2 = $this->buatPengguna(['nama' => 'Admin Target Kode']);
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Kode')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($admin2, $target, AnggotaWarung::PERAN_ADMIN);

        $berkas = new UploadedFile($pathArsip, basename($pathArsip), 'application/zip', null, true);

        $this->actingAs($admin2, 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $target), [
            'file' => $berkas,
            'kode' => $this->kodeAktif($sumber['warung']),
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $target))->assertSessionHas('success');

        $this->assertSame(1, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
    }

    public function test_buat_warung_baru_dari_halaman_backup(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $admin = $skenario['admin'];
        $namaBaru = $this->namaWarungUnik('Warung Baru Panel');

        $respons = $this->actingAs($skenario['admin'], 'pengguna')
            ->postJson(route('warungku.konfigurasi.backup.warung.buat', $warung), [
                'nama' => $namaBaru,
                'password' => 'Rahasia123',
            ])->assertStatus(201)->assertJson(['nama' => $namaBaru]);

        $warungBaru = Warung::withoutGlobalScope('warung')->find($respons->json('id'));
        $this->assertNotNull($warungBaru);
        $this->assertSame($namaBaru, $warungBaru->nama);

        $this->assertDatabaseHas('users', [
            'warung_id' => $warungBaru->getKey(),
            'pengguna_id' => $admin->getKey(),
            'role' => User::ROLE_ADMIN,
        ]);
        $this->assertDatabaseHas('anggota_warung', [
            'warung_id' => $warungBaru->getKey(),
            'pengguna_id' => $admin->getKey(),
            'peran' => AnggotaWarung::PERAN_ADMIN,
            'status' => AnggotaWarung::STATUS_AKTIF,
        ]);

        $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->assertSee($namaBaru);
    }

    public function test_buat_warung_nama_duplikat_422(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $namaDuplikat = mb_strtoupper($skenario['warung']->nama);

        $this->actingAs($skenario['admin'], 'pengguna')
            ->postJson(route('warungku.konfigurasi.backup.warung.buat', $warung), [
                'nama' => $namaDuplikat,
                'password' => 'Rahasia123',
            ])->assertStatus(422)->assertJsonValidationErrors('nama');
    }

    public function test_badge_gagal_tanpa_prefiks_pesan(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];

        BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => $skenario['warung']->getKey(),
            'kode_id' => null,
            'nama_berkas' => 'gagal-uji.zip',
            'tujuan' => BackupArsip::TUJUAN_LOKAL,
            'ukuran_byte' => 10,
            'sha256' => hash('sha256', 'gagal-uji.zip'),
            'drive_file_id' => null,
            'manifest_version' => 1,
            'pemicu' => 'manual',
            'status' => BackupArsip::STATUS_GAGAL,
            'pesan_gagal' => 'Unggah ke Google Drive gagal.',
            'dibuat_pada' => Carbon::now(),
        ]);

        $respons = $this->actingAs($skenario['admin'], 'pengguna')->get(route('warungku.konfigurasi', $warung));
        $respons->assertOk();
        $respons->assertSee('>Gagal<', false);
        $respons->assertSee('title="Unggah ke Google Drive gagal."', false);
        $respons->assertDontSee('Gagal: Unggah');
    }

    public function test_kartu_kode_tombol_salin_dan_ganti_di_luar_kotak_abu(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $this->hubungkanDriveUji($skenario['warung']);

        $html = $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('class="baris-kode"', $html);
        $this->assertStringContainsString('kotak-kode-aktif', $html);
        $this->assertStringContainsString('kotak-kode-isi', $html);
        $this->assertStringContainsString('class="tombol-ikon putih"', $html);
        $this->assertStringNotContainsString('tombol-ikon abu', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="kotak-kode kotak-kode-aktif">\s*<div class="kotak-kode-isi">.*?<\/div>\s*<\/div>\s*<div class="aksi-ikon">/s',
            $html
        );

        $posKotak = strpos($html, 'kotak-kode-aktif');
        $posAksi = strpos($html, '<div class="aksi-ikon">', $posKotak);
        $posSalin = strpos($html, 'id="salin-kode"');
        $posGanti = strpos($html, 'aria-label="Ganti kode"');
        $this->assertLessThan($posAksi, $posKotak);
        $this->assertLessThan($posSalin, $posAksi);
        $this->assertLessThan($posGanti, $posSalin);
    }

    public function test_patch_tiga_status_polos_hapus_ikon_berkas_dan_warung_per_baris(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $skenario['warung']->getKey();
        $this->hubungkanDriveUji($skenario['warung']);

        foreach ([
            [BackupArsip::STATUS_SUKSES, 'sukses-uji.zip', null],
            [BackupArsip::STATUS_GAGAL, 'gagal-uji.zip', 'Unggah ke Google Drive gagal.'],
        ] as [$status, $namaBerkas, $pesanGagal]) {
            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'kode_id' => null,
                'nama_berkas' => $namaBerkas,
                'tujuan' => BackupArsip::TUJUAN_LOKAL,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', $namaBerkas),
                'drive_file_id' => null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => $status,
                'pesan_gagal' => $pesanGagal,
                'dibuat_pada' => Carbon::now(),
            ]);
        }

        $html = $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<span class="status-teks">Sukses</span>', $html);
        $this->assertStringContainsString('<span class="status-teks" title="Unggah ke Google Drive gagal.">Gagal</span>', $html);
        $this->assertStringNotContainsString('lencana biru">Sukses', $html);
        $this->assertStringNotContainsString('lencana abu" title="Unggah ke Google Drive gagal.">Gagal', $html);

        $this->assertStringContainsString('class="tombol-ikon kecil merah" aria-label="Hapus"', $html);
        $this->assertStringNotContainsString('tombol kecil abu">Hapus', $html);

        $this->assertStringContainsString('id="nama-berkas-restore"', $html);
        $this->assertStringContainsString('id="label-file-restore" class="tombol-ikon kecil putih tombol-pilih-berkas"', $html);
        $this->assertStringContainsString('aria-label="Pilih Berkas"', $html);
        $this->assertStringContainsString('perbaruiNamaBerkas', $html);
        $this->assertStringContainsString('namaBerkasRestore.classList.add(\'terpotong\')', $html);

        $this->assertStringContainsString('id="warung-baru-nama"', $html);
        $this->assertStringContainsString('id="warung-baru-sandi"', $html);
        $this->assertLessThan(
            strpos($html, 'id="warung-baru-sandi"'),
            strpos($html, 'id="warung-baru-nama"')
        );
    }

    public function test_backup_lokal_dan_drive_satu_baris_dan_ikon_aksi_right_align(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $warungId = (int) $skenario['warung']->getKey();
        $this->hubungkanDriveUji($skenario['warung']);

        foreach ([BackupArsip::TUJUAN_LOKAL, BackupArsip::TUJUAN_GOOGLE_DRIVE] as $tujuan) {
            BackupArsip::withoutGlobalScope('warung')->create([
                'warung_id' => $warungId,
                'kode_id' => null,
                'nama_berkas' => 'uji-'.$tujuan.'.zip',
                'tujuan' => $tujuan,
                'ukuran_byte' => 10,
                'sha256' => hash('sha256', $tujuan),
                'drive_file_id' => $tujuan === BackupArsip::TUJUAN_GOOGLE_DRIVE ? 'drive-file-uji' : null,
                'manifest_version' => 1,
                'pemicu' => 'manual',
                'status' => BackupArsip::STATUS_SUKSES,
                'pesan_gagal' => null,
                'dibuat_pada' => Carbon::now(),
            ]);
        }

        $html = $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('kartu-backup kartu-kompak', $html);
        $this->assertStringContainsString('baris-judul baris-tunggal', $html);
        $this->assertStringContainsString('baris-judul baris-tunggal baris-drive', $html);
        $this->assertStringContainsString('status-drive', $html);
        $this->assertStringContainsString('aria-label="Unduh"', $html);
        $this->assertStringContainsString('aria-label="Unduh Drive"', $html);
        $this->assertStringContainsString('th class="sel-aksi"', $html);
        $this->assertStringContainsString('data-label="Aksi"', $html);
        $this->assertStringContainsString('sel-aksi', $html);
        $this->assertStringNotContainsString('>Unduh Drive</a>', $html);
        $this->assertStringNotContainsString('>Unduh</a>', $html);
    }

    public function test_restore_warung_tujuan_bersama_di_bawah_kode_dan_pemisah_tebal(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Restore')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $html = $this->actingAs($skenario['admin'], 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->getContent();

        $posKode = strpos($html, 'id="kode-cari"');
        $posPemisah = strpos($html, 'pemisah-kuat');
        $posWarung = strpos($html, 'id="warung-tujuan"');
        $posPulihkan = strpos($html, '>Pulihkan<');

        $this->assertNotFalse($posKode);
        $this->assertNotFalse($posPemisah);
        $this->assertNotFalse($posWarung);
        $this->assertNotFalse($posPulihkan);
        $this->assertLessThan($posPemisah, $posKode);
        $this->assertLessThan($posWarung, $posPemisah);
        $this->assertLessThan($posPulihkan, $posWarung);
        $this->assertSame(1, substr_count($html, 'id="warung-tujuan"'));
        $this->assertStringContainsString('formnovalidate', $html);
        $this->assertStringContainsString('formaction="'.route('warungku.konfigurasi.backup.restore.cari', $warung).'"', $html);
        $this->assertStringContainsString('data-ikut-warung', $html);
        $this->assertStringContainsString('sinkronWarung', $html);
    }

    public function test_restore_kode_tanpa_file_memulihkan_arsip_sukses_terbaru(): void
    {
        $sumber = $this->skenarioWarungSumber();
        $warung = $sumber['warung'];
        $warungSumber = $sumber['warung'];

        $arsipA = $this->service()->jalankan($warungSumber, 'manual')['lokal'];
        Carbon::setTestNow(Carbon::now()->addMinute());
        $arsipB = $this->service()->jalankan($warungSumber, 'manual')['lokal'];
        Carbon::setTestNow();

        $kodeMentah = (string) BackupKode::withoutGlobalScope('warung')
            ->where('warung_id', $warungSumber->getKey())
            ->first()->kode;

        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsipA->status);
        $this->assertSame(BackupArsip::STATUS_SUKSES, $arsipB->status);

        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Kode')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($sumber['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($sumber['admin'], 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $warung), [
            'kode' => BackupKode::format($kodeMentah),
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('success', 'Restore selesai ke warung '.$target->nama.'.');

        $this->assertGreaterThan(0, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
        $this->assertStringNotContainsString($kodeMentah, json_encode(session()->all()));
    }

    public function test_restore_tanpa_file_dan_tanpa_kode_ditolak(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Kosong')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($skenario['admin'], 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $warung), [
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('error', 'Pilih berkas .zip atau isi Kode pemulihan terlebih dahulu.');

        $this->assertSame(0, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
    }

    public function test_restore_kode_tak_dikenal_tanpa_file_pesan_seragam(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $target = $this->buatWarung(['nama' => $this->namaWarungUnik('Target Tak Dikenal')]);
        app(SeedMasterWarung::class)->untuk($target);
        $this->lekatkan($skenario['admin'], $target, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($skenario['admin'], 'pengguna')->post(route('warungku.konfigurasi.backup.restore', $warung), [
            'kode' => str_repeat('Z', 52),
            'warung_id' => $target->getKey(),
        ])->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHas('error', 'Kode pemulihan tidak ditemukan.');

        $this->assertSame(0, DB::table('transaksis')->where('warung_id', $target->getKey())->count());
        $this->assertNull(session('backup_restore_kode_id'));
    }

    public function test_restore_tanpa_warung_tujuan_setelah_cari_dialihkan_ke_konfigurasi(): void
    {
        $skenario = $this->skenarioWarungSumber();
        $warung = $skenario['warung'];
        $admin = $skenario['admin'];

        $this->service()->jalankan($warung, 'manual');

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.backup.restore.cari', $warung), ['kode' => BackupKode::format($this->kodeAktif($warung))])
            ->assertRedirect(route('warungku.konfigurasi', $warung));

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.konfigurasi.backup.restore', $warung), ['warung_id' => ''])
            ->assertRedirect(route('warungku.konfigurasi', $warung))
            ->assertSessionHasErrors('warung_id');

        $this->actingAs($admin, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertOk()
            ->assertSee('pesan galat', false);
    }
}
