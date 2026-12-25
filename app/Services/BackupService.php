<?php

namespace App\Services;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\BackupKode;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Orkestrasi backup & restore per warung (fitur Backup Warungku).
 *
 * Backup: kutip 21 tabel ber-`warung_id` + 1 baris profil `warungs` +
 * `penggunas`/`notifikasis` parsial (hanya milik anggota warung), gambar
 * metode bayar, manifest, SHA256SUMS -> satu `.zip` AES-256 dengan
 * passphrase = kode pemulihan aktif milik warung -> ditulis HANYA ke lokal.
 * Google Drive diisi manual lewat `sinkronDrive()`. Tiap hasil dicatat
 * sebagai satu baris `backup_arsips` per tujuan, lengkap dengan `kode_id`.
 *
 * Restore: validasi whitelist + checksum + traversal, warung target wajib
 * kosong (hanya seed), seluruh tulis DB dalam satu transaksi, file gambar
 * ditulis setelah commit. Baris `warungs` target tidak pernah ditimpa
 * `data/warungs.json` (hanya metadata). Hash sandi disalin mentah lewat
 * insert DB::table agar bisa login kembali tanpa rehash.
 */
class BackupService
{
    /**
     * 21 tabel ber-`warung_id` yang selalu ikut (C.1).
     *
     * @var list<string>
     */
    public const TABEL_WARUNG = [
        'anggota_warung',
        'kategori_pemasukans',
        'kategori_pengeluarans',
        'kategoris',
        'login_logs',
        'metode_bayars',
        'pemasukans',
        'pembelian_items',
        'pembelians',
        'pengeluarans',
        'qris_orders',
        'retur_items',
        'returs',
        'satuan_kemisans',
        'satuans',
        'stok',
        'stok_mutasis',
        'suppliers',
        'transaksis',
        'tutup_bukus',
        'users',
    ];

    /**
     * Tabel lain yang boleh ada di arsip selain 21 tabel di atas.
     * `warungs` = 1 baris profil (metadata, TIDAK diimpor saat restore);
     * `penggunas`/`notifikasis` = parsial (hanya milik anggota warung).
     *
     * @var list<string>
     */
    public const TABEL_LAIN = ['warungs', 'penggunas', 'notifikasis'];

    /**
     * Tabel operasional: kehadirannya membuat warung TIDAK lagi "kosong".
     * Baris seed `SeedMasterWarung` (satuans, satuan_kemisans, kategori
     * pemasukan/pengeluaran, metode_bayars) tidak termasuk di sini.
     *
     * @var list<string>
     */
    private const TABEL_OPERASIONAL = [
        'transaksis',
        'stok',
        'pemasukans',
        'pengeluarans',
        'pembelians',
        'pembelian_items',
        'returs',
        'retur_items',
        'tutup_bukus',
        'qris_orders',
        'stok_mutasis',
        'suppliers',
        'login_logs',
        'anggota_warung',
    ];

    /**
     * Urutan hapus aman FK saat restore (anak dulu, J.3 langkah 1).
     *
     * @var list<string>
     */
    private const URUTAN_HAPUS = [
        'retur_items',
        'returs',
        'pembelian_items',
        'stok_mutasis',
        'transaksis',
        'qris_orders',
        'tutup_bukus',
        'pemasukans',
        'pengeluarans',
        'login_logs',
        'anggota_warung',
        'stok',
        'suppliers',
        'metode_bayars',
        'satuans',
        'satuan_kemisans',
        'kategoris',
        'kategori_pemasukans',
        'kategori_pengeluarans',
        'users',
    ];

    /**
     * Kolom FK yang di-remap saat restore: kolom => tabel tujuan peta ID.
     *
     * @var array<string, array<string, string>>
     */
    private const REMAP_FK = [
        'anggota_warung' => ['pengguna_id' => 'penggunas'],
        'users' => ['pengguna_id' => 'penggunas'],
        'login_logs' => ['user_id' => 'users'],
        'pemasukans' => ['kategori_id' => 'kategori_pemasukans', 'user_id' => 'users'],
        'pengeluarans' => ['kategori_id' => 'kategori_pengeluarans', 'user_id' => 'users'],
        'pembelians' => ['user_id' => 'users'],
        'pembelian_items' => ['pembelian_id' => 'pembelians', 'stok_id' => 'stok', 'supplier_id' => 'suppliers'],
        'qris_orders' => ['user_id' => 'users'],
        'returs' => ['transaksi_id' => 'transaksis', 'user_id' => 'users'],
        'retur_items' => ['retur_id' => 'returs', 'stok_id' => 'stok'],
        'stok' => [
            'kategori_id' => 'kategoris',
            'satuan_id' => 'satuans',
            'satuan_kemisan_id' => 'satuan_kemisans',
            'supplier_id' => 'suppliers',
        ],
        'stok_mutasis' => ['stok_id' => 'stok', 'user_id' => 'users'],
        'transaksis' => ['user_id' => 'users', 'tutup_buku_id' => 'tutup_bukus', 'dibatalkan_oleh' => 'users'],
        'tutup_bukus' => ['user_id' => 'users'],
        'notifikasis' => ['pengguna_id' => 'penggunas'],
    ];

    public const LABEL_LOKAL = 'Backup lokal server Warungku';

    public function __construct(
        private GoogleDriveBackup $drive,
    ) {}

    /**
     * Direktori lokal tujuan arsip (relatif ke storage/app, bisa di-override
     * `config backup.lokal_dir`).
     */
    public function direktoriLokal(): string
    {
        $relatif = trim((string) config('backup.lokal_dir', 'backup-lokal'), '/');

        if ($relatif === '') {
            $relatif = 'backup-lokal';
        }

        return storage_path('app/'.$relatif);
    }

    /**
     * Path fisik penuh satu arsip lokal.
     */
    public function pathLokal(string $namaBerkas): string
    {
        return $this->direktoriLokal().'/'.basename($namaBerkas);
    }

    /**
     * Nama berkas baku: backup-warungku-w<id>-<slug>-YYYYMMDD-HHMMSS.zip.
     * Bila nama itu sudah dipakai (file lokal atau baris arsip), tambahkan
     * sufiks 4 hex agar backup kedua dalam detik yang sama tidak menimpa
     * arsip pertama.
     */
    public function namaBerkas(Warung $warung, ?Carbon $waktu = null): string
    {
        $slug = Str::slug($warung->nama) ?: 'warung';
        $waktu ??= Carbon::now();

        $nama = sprintf(
            'backup-warungku-w%d-%s-%s.zip',
            (int) $warung->getKey(),
            $slug,
            $waktu->format('Ymd-His')
        );

        while ($this->namaBerkasDipakai($nama)) {
            $nama = sprintf(
                'backup-warungku-w%d-%s-%s-%s.zip',
                (int) $warung->getKey(),
                $slug,
                $waktu->format('Ymd-His'),
                bin2hex(random_bytes(2))
            );
        }

        return $nama;
    }

    private function namaBerkasDipakai(string $namaBerkas): bool
    {
        if (is_file($this->pathLokal($namaBerkas))) {
            return true;
        }

        return BackupArsip::withoutGlobalScope('warung')
            ->where('nama_berkas', $namaBerkas)
            ->exists();
    }

    /**
     * Jalankan satu backup untuk warung: buat arsip terenkripsi dengan kode
     * pemulihan aktif milik warung dan tulis HANYA ke lokal. Google Drive
     * hanya diisi manual lewat `sinkronDrive()`.
     *
     * @return array{lokal: ?BackupArsip}
     */
    public function jalankan(Warung $warung, string $pemicu): array
    {
        $kodeBaris = BackupKode::aktifUntuk($warung);
        $kode = (string) $kodeBaris->kode;

        $waktu = Carbon::now();
        $namaBerkas = $this->namaBerkas($warung, $waktu);
        $dirTmp = storage_path('app/backup-tmp');
        File::ensureDirectoryExists($dirTmp);
        $pathTmp = $dirTmp.'/'.$namaBerkas;

        $hasil = ['lokal' => null];

        try {
            $this->buatArsip($warung, $pemicu, $pathTmp, $waktu, $kode);
        } catch (Throwable $e) {
            Log::error('Pembuatan arsip backup gagal.', [
                'warung_id' => $warung->getKey(),
                'pesan' => $e->getMessage(),
            ]);

            $hasil['lokal'] = $this->catat($warung, $namaBerkas, BackupArsip::TUJUAN_LOKAL, $pemicu, BackupArsip::STATUS_GAGAL, $this->pesanGagal($e, $waktu), $waktu, 0, '', null, (int) $kodeBaris->getKey());
            @unlink($pathTmp);

            return $hasil;
        }

        $ukuran = (int) (filesize($pathTmp) ?: 0);
        $sha256 = (string) hash_file('sha256', $pathTmp);

        try {
            File::ensureDirectoryExists($this->direktoriLokal());
            File::move($pathTmp, $this->pathLokal($namaBerkas));
            $hasil['lokal'] = $this->catat($warung, $namaBerkas, BackupArsip::TUJUAN_LOKAL, $pemicu, BackupArsip::STATUS_SUKSES, null, $waktu, $ukuran, $sha256, null, (int) $kodeBaris->getKey());
        } catch (Throwable $e) {
            Log::error('Menulis arsip backup lokal gagal.', [
                'warung_id' => $warung->getKey(),
                'pesan' => $e->getMessage(),
            ]);
            $hasil['lokal'] = $this->catat($warung, $namaBerkas, BackupArsip::TUJUAN_LOKAL, $pemicu, BackupArsip::STATUS_GAGAL, $this->pesanGagal($e, $waktu), $waktu, $ukuran, $sha256, null, (int) $kodeBaris->getKey());
        }

        if (file_exists($pathTmp)) {
            @unlink($pathTmp);
        }

        $this->terapkanRetensi($warung);

        return $hasil;
    }

    /**
     * Sync manual: unggah semua arsip lokal sukses yang belum punya baris
     * `google_drive` sukses dengan nama berkas sama. Token mati / koneksi
     * null dilempar ke controller untuk ditampilkan sebagai pesan hubung
     * ulang. Kegagalan per arsip TIDAK membatalkan arsip berikutnya.
     *
     * @return array{terunggah: int, gagal: int, dilewati: int}
     */
    public function sinkronDrive(Warung $warung): array
    {
        $warungId = (int) $warung->getKey();
        $koneksi = $this->drive->koneksiAktif($warungId);

        if ($koneksi === null) {
            throw new RuntimeException(GoogleDriveBackup::PESAN_PERLU_HUBUNG_ULANG);
        }

        $hasil = ['terunggah' => 0, 'gagal' => 0, 'dilewati' => 0];

        $lokal = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->orderBy('dibuat_pada')
            ->orderBy('id')
            ->get();

        foreach ($lokal as $arsip) {
            $sudahAda = BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->where('nama_berkas', $arsip->nama_berkas)
                ->exists();

            if ($sudahAda) {
                $hasil['dilewati']++;
                continue;
            }

            $path = $this->pathLokal($arsip->nama_berkas);

            if (! is_file($path)) {
                $hasil['gagal']++;
                continue;
            }

            try {
                $driveFileId = $this->drive->unggah($koneksi, $path, $arsip->nama_berkas);

                $this->catat(
                    $warung,
                    $arsip->nama_berkas,
                    BackupArsip::TUJUAN_GOOGLE_DRIVE,
                    BackupArsip::PEMICU_MANUAL,
                    BackupArsip::STATUS_SUKSES,
                    null,
                    Carbon::now(),
                    (int) $arsip->ukuran_byte,
                    (string) $arsip->sha256,
                    $driveFileId,
                    $arsip->kode_id === null ? null : (int) $arsip->kode_id
                );

                $hasil['terunggah']++;
            } catch (Throwable $e) {
                Log::error('Unggah arsip backup ke Drive gagal.', [
                    'warung_id' => $warungId,
                    'pesan' => $e->getMessage(),
                ]);

                $this->catat(
                    $warung,
                    $arsip->nama_berkas,
                    BackupArsip::TUJUAN_GOOGLE_DRIVE,
                    BackupArsip::PEMICU_MANUAL,
                    BackupArsip::STATUS_GAGAL,
                    $this->pesanGagal($e, Carbon::now()),
                    Carbon::now(),
                    (int) $arsip->ukuran_byte,
                    (string) $arsip->sha256,
                    null,
                    $arsip->kode_id === null ? null : (int) $arsip->kode_id
                );

                $hasil['gagal']++;
            }
        }

        $this->terapkanRetensi($warung);

        return $hasil;
    }

    /**
     * Retensi: arsip sukses lebih tua dari 90 hari (kedua tujuan) dihapus;
     * kuota lokal 2 GB per warung (arsip lokal sukses tertua dipangkas satu
     * per satu sampai total <= kuota); baris `gagal` lebih dari 30 hari
     * dibersihkan. Kegagalan menghapus file Drive TIDAK menggagalkan
     * penghapusan baris lokal.
     */
    public function terapkanRetensi(Warung $warung): void
    {
        $warungId = (int) $warung->getKey();
        $batas = Carbon::now()->subDays(max(1, (int) config('backup.retensi_hari', 90)));

        $tua = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->where('dibuat_pada', '<', $batas)
            ->orderBy('dibuat_pada')
            ->orderBy('id')
            ->get();

        foreach ($tua as $arsip) {
            $this->hapusFisikArsip($arsip, $warungId);
            BackupArsip::withoutGlobalScope('warung')->whereKey($arsip->getKey())->delete();
        }

        $kuota = max(1, (int) config('backup.kuota_lokal_byte', 2 * 1024 * 1024 * 1024));

        while (true) {
            $total = (int) BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->sum('ukuran_byte');

            if ($total <= $kuota) {
                break;
            }

            $tertua = BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->orderBy('dibuat_pada')
                ->orderBy('id')
                ->first();

            if ($tertua === null) {
                break;
            }

            $this->hapusFisikArsip($tertua, $warungId);
            BackupArsip::withoutGlobalScope('warung')->whereKey($tertua->getKey())->delete();
        }

        BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('status', BackupArsip::STATUS_GAGAL)
            ->where('dibuat_pada', '<', Carbon::now()->subDays(30))
            ->delete();
    }

    /**
     * Hapus satu arsip: file fisik sesuai tujuan + baris DB-nya.
     */
    public function hapusArsip(BackupArsip $arsip): void
    {
        $this->hapusFisikArsip($arsip, (int) $arsip->warung_id);
        BackupArsip::withoutGlobalScope('warung')->whereKey($arsip->getKey())->delete();
    }

    /**
     * Cek "warung kosong" (C.3): hanya baris seed `SeedMasterWarung` yang
     * boleh ada; satu pun baris operasional membuat warung TIDAK kosong.
     * Pengecualian: `anggota_warung` milik admin pembuat diizinkan.
     */
    public function warungKosong(int $warungId, ?int $kecualiAnggotaPenggunaId = null): bool
    {
        foreach (self::TABEL_OPERASIONAL as $tabel) {
            $query = DB::table($tabel)->where('warung_id', $warungId);

            if ($tabel === 'anggota_warung' && $kecualiAnggotaPenggunaId !== null) {
                $query->where('pengguna_id', '!=', $kecualiAnggotaPenggunaId);
            }

            if ($query->exists()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Daftar warung kosong milik pengguna yang sedang login (untuk dropdown
     * restore di UI): pengguna wajib anggota admin aktif di warung tsb.
     *
     * @return list<Warung>
     */
    public function warungKosongMilik(Pengguna $pengguna): array
    {
        $idAdmin = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->pluck('warung_id')
            ->all();

        $hasil = [];

        foreach ($idAdmin as $id) {
            $id = (int) $id;

            if ($this->warungKosong($id, (int) $pengguna->getKey())) {
                $warung = Warung::query()->find($id);
                if ($warung !== null) {
                    $hasil[] = $warung;
                }
            }
        }

        return $hasil;
    }

    /**
     * Cari kode pemulihan untuk berkas .zip unggahan lewat SHA-256 isi,
     * dengan cadangan nama berkas bila hash tidak cocok.
     */
    public function kodeUntukUnggahan(string $pathZip, ?string $namaBerkasAsli): ?BackupKode
    {
        $sha = hash_file('sha256', $pathZip);

        $baris = BackupArsip::withoutGlobalScope('warung')
            ->where('sha256', (string) $sha)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->whereNotNull('kode_id')
            ->orderByDesc('id')
            ->first();

        if ($baris === null && filled($namaBerkasAsli)) {
            $baris = BackupArsip::withoutGlobalScope('warung')
                ->where('nama_berkas', basename((string) $namaBerkasAsli))
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->whereNotNull('kode_id')
                ->orderByDesc('id')
                ->first();
        }

        if ($baris === null) {
            return null;
        }

        return BackupKode::withoutGlobalScope('warung')->find((int) $baris->kode_id);
    }

    /**
     * Pulihkan arsip dari berkas .zip (unggahan) atau arsip lokal terdaftar.
     */
    public function pulihkan(string $pathZip, Warung $target, Pengguna $adminPemulih, string $kode): void
    {
        $extraksi = $this->validasiArsip($pathZip, $kode);

        try {
            if (! $this->warungKosong((int) $target->getKey(), (int) $adminPemulih->getKey())) {
                throw new RuntimeException('Warung ini sudah berisi data — restore hanya ke warung baru/kosong');
            }

            $gambar = [];

            DB::transaction(function () use ($extraksi, $target, $adminPemulih, &$gambar) {
                $this->eksekusiRestore($extraksi, $target, $adminPemulih, $gambar);
            });

            // File gambar ditulis SETELAH commit DB supaya tidak ada file
            // yatim bila transaksi DB gagal/rollback (J.4).
            foreach ($gambar as $item) {
                Storage::disk('public')->put($item['tujuan'], $item['isi'], 'public');
            }
        } finally {
            $extraksi['bersih']();
        }
    }

    // ------------------------------------------------------------------
    // Pembuatan arsip
    // ------------------------------------------------------------------

    private function buatArsip(Warung $warung, string $pemicu, string $pathTmp, Carbon $waktu, string $kode): void
    {
        $warungId = (int) $warung->getKey();
        $data = $this->kutipData($warungId);

        $isiPerBerkas = [];

        foreach ($data as $tabel => $baris) {
            $isiPerBerkas['data/'.$tabel.'.json'] = json_encode($baris, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $fileGambar = $this->kutipGambar($warungId, $data['metode_bayars'] ?? []);

        foreach ($fileGambar as $entri => $isi) {
            $isiPerBerkas[$entri] = $isi;
        }

        // SHA256SUMS per berkas isi (manifest dikecualikan agar tidak sirkular).
        $barisJumlah = [];
        foreach ($isiPerBerkas as $nama => $isi) {
            $barisJumlah[] = hash('sha256', $isi).'  '.$nama;
        }
        $isiPerBerkas['SHA256SUMS'] = implode("\n", $barisJumlah)."\n";

        $jumlahBaris = [];
        foreach ($data as $tabel => $baris) {
            $jumlahBaris[$tabel] = is_array($baris) && $baris !== [null] ? count($baris) : count(array_filter((array) $baris));
        }

        $manifest = [
            'format' => 'warungku-backup',
            'format_version' => 1,
            'dibuat_pada' => $waktu->toIso8601String(),
            'dibuat_oleh' => $pemicu,
            'app' => 'Warungku',
            'warung' => [
                'id_asli' => $warungId,
                'nama' => $warung->nama,
                'slug' => Str::slug($warung->nama),
            ],
            'jumlah_baris' => $jumlahBaris,
            'berkas_ikut' => array_keys($fileGambar),
            'petunjuk_enkripsi' => 'AES-256 (WinZip AES) via ZipArchive::setEncryptionName, mode E_AES_256',
        ];
        $isiPerBerkas['manifest.json'] = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $krypto = new ArchiveCrypto($kode);
        $krypto->buat($pathTmp);

        foreach ($isiPerBerkas as $nama => $isi) {
            if (strlen($isi) > 50 * 1024 * 1024) {
                $tmpTabel = storage_path('app/backup-tmp/'.bin2hex(random_bytes(8)).'.tmp');
                File::put($tmpTabel, $isi);
                $krypto->tambahBerkas($nama, $tmpTabel);
                @unlink($tmpTabel);
            } else {
                $krypto->tambahIsi($nama, $isi);
            }
        }

        $krypto->kunci();

        $this->verifikasiArsip($pathTmp, $isiPerBerkas, $kode);
    }

    private function verifikasiArsip(string $pathTmp, array $isiPerBerkas, string $kode): void
    {
        $zip = ArchiveCrypto::buka($pathTmp, $kode);

        try {
            if ($zip->numFiles < 1) {
                throw new RuntimeException('Arsip backup tidak valid.');
            }

            foreach (array_keys($isiPerBerkas) as $nama) {
                $stat = $zip->statName($nama);
                if ($stat === false) {
                    throw new RuntimeException('Arsip backup tidak lengkap.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Kutip seluruh tabel untuk satu warung (C.1).
     *
     * @return array<string, array<int, mixed>>
     */
    private function kutipData(int $warungId): array
    {
        $data = [];

        foreach (self::TABEL_WARUNG as $tabel) {
            $query = DB::table($tabel)->where('warung_id', $warungId)->orderBy('id');

            if ($tabel === 'qris_orders') {
                // Draf pending tidak ikut: polling iPaymu-nya sudah mati.
                $query->where('status', '!=', 'pending');
            }

            $data[$tabel] = $query->get()->all();
        }

        $data['warungs'] = [DB::table('warungs')->where('id', $warungId)->first()];
        $data['warungs'] = array_values(array_filter($data['warungs']));

        $anggotaPenggunaId = DB::table('anggota_warung')
            ->where('warung_id', $warungId)
            ->pluck('pengguna_id')
            ->all();

        $data['penggunas'] = $anggotaPenggunaId === []
            ? []
            : DB::table('penggunas')->whereIn('id', $anggotaPenggunaId)->orderBy('id')->get()->all();

        $data['notifikasis'] = $anggotaPenggunaId === []
            ? []
            : DB::table('notifikasis')->whereIn('pengguna_id', $anggotaPenggunaId)->orderBy('id')->get()->all();

        return $data;
    }

    /**
     * Isi berkas gambar metode bayar milik warung: peta entri zip => isi.
     *
     * @param  array<int, mixed>  $barisMetode
     * @return array<string, string>
     */
    private function kutipGambar(int $warungId, array $barisMetode): array
    {
        $hasil = [];

        foreach ($barisMetode as $baris) {
            $gambar = is_object($baris) ? ($baris->gambar ?? null) : ($baris['gambar'] ?? null);

            if (! is_string($gambar) || $gambar === '') {
                continue;
            }

            $gambar = ltrim(str_replace('\\', '/', $gambar), '/');
            $namaFile = basename($gambar);

            if ($namaFile === '' || $namaFile === '.' || $namaFile === '..') {
                continue;
            }

            $entri = 'files/metode-bayar/'.$namaFile;

            if (isset($hasil[$entri])) {
                continue;
            }

            $disk = Storage::disk('public');

            if (! $disk->exists($gambar)) {
                continue;
            }

            $isi = $disk->get($gambar);

            if (is_string($isi)) {
                $hasil[$entri] = $isi;
            }
        }

        return $hasil;
    }

    private function catat(
        Warung $warung,
        string $namaBerkas,
        string $tujuan,
        string $pemicu,
        string $status,
        ?string $pesanGagal,
        Carbon $waktu,
        int $ukuran = 0,
        string $sha256 = '',
        ?string $driveFileId = null,
        ?int $kodeId = null
    ): BackupArsip {
        return BackupArsip::withoutGlobalScope('warung')->create([
            'warung_id' => (int) $warung->getKey(),
            'kode_id' => $kodeId,
            'nama_berkas' => $namaBerkas,
            'tujuan' => $tujuan,
            'ukuran_byte' => $ukuran,
            'sha256' => $sha256 === '' ? str_repeat('0', 64) : $sha256,
            'drive_file_id' => $driveFileId,
            'manifest_version' => 1,
            'pemicu' => $pemicu,
            'status' => $status,
            'pesan_gagal' => $pesanGagal,
            'dibuat_pada' => $waktu,
        ]);
    }

    private function pesanGagal(Throwable $e, Carbon $waktu): string
    {
        $pesan = trim($e->getMessage());

        if ($pesan === '') {
            $pesan = 'Terjadi kesalahan saat membuat backup.';
        }

        return Str::limit($pesan, 500, '');
    }

    private function hapusFisikArsip(BackupArsip $arsip, int $warungId): void
    {
        if ($arsip->tujuan === BackupArsip::TUJUAN_LOKAL) {
            $path = $this->pathLokal($arsip->nama_berkas);

            if (is_file($path)) {
                @unlink($path);
            }

            return;
        }

        if ($arsip->tujuan === BackupArsip::TUJUAN_GOOGLE_DRIVE && filled($arsip->drive_file_id)) {
            $koneksi = $this->drive->koneksiAktif($warungId);

            if ($koneksi !== null) {
                try {
                    $this->drive->hapusFile($koneksi, (string) $arsip->drive_file_id);
                } catch (Throwable $e) {
                    Log::warning('Gagal menghapus file Drive saat retensi.', [
                        'warung_id' => $warungId,
                        'pesan' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------

    /**
     * Validasi arsip restore (J.1): dekripsi passphrase, whitelist entri,
     * tolak traversal, verifikasi manifest + SHA256SUMS.
     *
     * @return array{data: array<string, mixed>, berkas: array<string, string>, bersih: \Closure}
     */
    private function validasiArsip(string $pathZip, string $kode): array
    {
        try {
            $zip = ArchiveCrypto::buka($pathZip, $kode);
        } catch (RuntimeException) {
            throw new RuntimeException('Sandi arsip tidak cocok');
        }

        $dirTmp = storage_path('app/backup-restore-tmp/'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($dirTmp);

        $bersih = function () use ($dirTmp) {
            File::deleteDirectory($dirTmp);
        };

        try {
            $namaEntri = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $namaEntri[] = (string) $zip->getNameIndex($i);
            }

            foreach ($namaEntri as $nama) {
                $this->validasiNamaEntri($nama);
            }

            $manifestIsi = $zip->getFromName('manifest.json');

            if ($manifestIsi === false) {
                throw new RuntimeException('Arsip backup tidak valid: manifest tidak ditemukan.');
            }

            $manifest = json_decode($manifestIsi, true);

            if (! is_array($manifest)
                || ($manifest['format'] ?? null) !== 'warungku-backup'
                || (int) ($manifest['format_version'] ?? 0) > 1
                || ! isset($manifest['warung']['id_asli'])
            ) {
                throw new RuntimeException('Arsip backup tidak valid: manifest tidak cocok.');
            }

            $sumsIsi = $zip->getFromName('SHA256SUMS');

            if ($sumsIsi === false) {
                throw new RuntimeException('Arsip backup tidak valid: SHA256SUMS tidak ditemukan.');
            }

            $diharapkan = $this->parseSha256Sums($sumsIsi);
            $berkas = [];
            $data = [];

            foreach ($namaEntri as $nama) {
                if ($nama === 'manifest.json' || $nama === 'SHA256SUMS') {
                    continue;
                }

                $isi = $zip->getFromName($nama);

                if ($isi === false) {
                    throw new RuntimeException('Arsip backup tidak valid: isi entri tidak terbaca.');
                }

                if (! isset($diharapkan[$nama]) || ! hash_equals($diharapkan[$nama], hash('sha256', $isi))) {
                    throw new RuntimeException('Arsip backup tidak valid: checksum tidak cocok.');
                }

                $berkas[$nama] = $isi;

                if (str_starts_with($nama, 'data/')) {
                    $tabel = substr($nama, 5, -5);
                    $decoded = json_decode($isi, true);
                    $data[$tabel] = is_array($decoded) ? $decoded : [];
                }
            }
        } catch (Throwable $e) {
            $zip->close();
            $bersih();

            throw $e;
        }

        $zip->close();

        return [
            'data' => $data,
            'berkas' => $berkas,
            'bersih' => $bersih,
        ];
    }

    private function validasiNamaEntri(string $nama): void
    {
        if ($nama === '' || str_contains($nama, '\\') || str_starts_with($nama, '/')) {
            throw new RuntimeException('Arsip backup tidak valid: nama entri tidak aman.');
        }

        foreach (explode('/', $nama) as $segmen) {
            if ($segmen === '..' || $segmen === '.') {
                throw new RuntimeException('Arsip backup tidak valid: nama entri tidak aman.');
            }
        }

        if ($nama === 'manifest.json' || $nama === 'SHA256SUMS') {
            return;
        }

        if (preg_match('#^data/([a-z_]+)\.json$#', $nama, $cocok) === 1) {
            $tabelDiizinkan = array_merge(self::TABEL_WARUNG, self::TABEL_LAIN);

            if (! in_array($cocok[1], $tabelDiizinkan, true)) {
                throw new RuntimeException('Arsip backup tidak valid: tabel tidak dikenal.');
            }

            return;
        }

        if (str_starts_with($nama, 'files/metode-bayar/')) {
            $sisa = substr($nama, strlen('files/metode-bayar/'));

            if ($sisa === '' || str_contains($sisa, '/')) {
                throw new RuntimeException('Arsip backup tidak valid: nama entri tidak aman.');
            }

            return;
        }

        throw new RuntimeException('Arsip backup tidak valid: entri tidak dikenal.');
    }

    /**
     * @return array<string, string> peta nama entri => sha256 diharapkan
     */
    private function parseSha256Sums(string $isi): array
    {
        $hasil = [];

        foreach (preg_split("/\r\n|\n|\r/", trim($isi)) ?: [] as $baris) {
            $baris = trim($baris);

            if ($baris === '') {
                continue;
            }

            if (preg_match('/^([a-f0-9]{64})\s{2}(.+)$/', $baris, $cocok) !== 1) {
                throw new RuntimeException('Arsip backup tidak valid: SHA256SUMS rusak.');
            }

            $hasil[$cocok[2]] = $cocok[1];
        }

        return $hasil;
    }

    /**
     * Eksekusi restore di dalam transaksi pemanggil (J.3 langkah 1-6).
     *
     * @param  array{data: array<string, mixed>}  $extraksi
     * @param  array<int, array{tujuan: string, isi: string}>  $gambar
     */
    private function eksekusiRestore(array $extraksi, Warung $target, Pengguna $adminPemulih, array &$gambar): void
    {
        $data = $extraksi['data'];
        $targetId = (int) $target->getKey();
        $peta = [];

        // Langkah 1: hapus semua baris warung_id = target (urutan aman FK).
        // Baris `warungs` target TIDAK disentuh (J.3 langkah 2).
        foreach (self::URUTAN_HAPUS as $tabel) {
            DB::table($tabel)->where('warung_id', $targetId)->delete();
        }

        // Langkah 3 (awal): impor penggunas PARSE dengan upsert email/telepon.
        $peta['penggunas'] = $this->imporPenggunas($data['penggunas'] ?? []);

        // Urutan impor induk -> anak (J.3 langkah 3). `warungs` tidak diimpor;
        // `penggunas`/`notifikasis` ditangani terpisah di atas/akhir.
        $urutanImpor = [
            'users',
            'anggota_warung',
            'kategoris',
            'kategori_pemasukans',
            'kategori_pengeluarans',
            'satuans',
            'satuan_kemisans',
            'metode_bayars',
            'suppliers',
            'tutup_bukus',
            'stok',
            'transaksis',
            'returs',
            'retur_items',
            'pembelians',
            'pembelian_items',
            'stok_mutasis',
            'pemasukans',
            'pengeluarans',
            'qris_orders',
            'notifikasis',
            'login_logs',
        ];

        foreach ($urutanImpor as $tabel) {
            $peta[$tabel] = $this->imporTabel($tabel, $data[$tabel] ?? [], $peta, $targetId, $gambar, $extraksi['berkas']);
        }

        // Langkah 6 (J.3): admin pemulih tetap anggota admin + akun panel.
        $this->pastikanAdminPemulih($adminPemulih, $target);
    }

    /**
     * Impor `penggunas` (PARSE): cocokkan by email lalu telepon (non-null)
     * terhadap DB; cocok -> pakai baris yang ada; tidak -> buat baru dengan
     * hash sandi mentah. UID bentrok -> UID baru; google_id bentrok -> null.
     *
     * @param  array<int, mixed>  $barisList
     * @return array<int, int> peta id lama => id baru
     */
    private function imporPenggunas(array $barisList): array
    {
        $peta = [];

        foreach ($barisList as $baris) {
            if (! is_array($baris) || ! isset($baris['id'])) {
                continue;
            }

            $idLama = (int) $baris['id'];
            $email = isset($baris['email']) && $baris['email'] !== null && $baris['email'] !== ''
                ? mb_strtolower(trim((string) $baris['email']))
                : null;
            $telepon = isset($baris['telepon']) && $baris['telepon'] !== null && $baris['telepon'] !== ''
                ? (string) $baris['telepon']
                : null;

            $ada = null;

            if ($email !== null) {
                $ada = DB::table('penggunas')->whereRaw('LOWER(email) = ?', [$email])->first();
            }

            if ($ada === null && $telepon !== null) {
                $ada = DB::table('penggunas')->where('telepon', $telepon)->first();
            }

            if ($ada !== null) {
                $peta[$idLama] = (int) $ada->id;
                continue;
            }

            $uid = isset($baris['uid']) ? (string) $baris['uid'] : '';
            $googleId = $baris['google_id'] ?? null;

            if ($uid === '' || DB::table('penggunas')->where('uid', $uid)->exists()) {
                $uid = app(UidGenerator::class)->buat();
            }

            if ($googleId !== null && $googleId !== ''
                && DB::table('penggunas')->where('google_id', (string) $googleId)->exists()
            ) {
                $googleId = null;
            }

            $kolom = array_intersect_key($baris, array_flip([
                'nama', 'telepon', 'email', 'email_terverifikasi', 'password', 'remember_token',
                'created_at', 'updated_at',
            ]));
            $kolom['email'] = $email;
            $kolom['uid'] = $uid;
            $kolom['google_id'] = $googleId;

            $idBaru = $this->insertMentah('penggunas', $kolom);
            $peta[$idLama] = $idBaru;
        }

        return $peta;
    }

    /**
     * Impor satu tabel generik dengan remap FK.
     *
     * @param  array<int, mixed>  $barisList
     * @param  array<string, array<int, int>>  $peta
     * @param  array<int, array{tujuan: string, isi: string}>  $gambar
     * @param  array<string, string>  $berkasArsip
     * @return array<int, int>
     */
    private function imporTabel(string $tabel, array $barisList, array $peta, int $targetId, array &$gambar, array $berkasArsip): array
    {
        $petaBaru = [];
        $kolomTabel = $this->kolomTabel($tabel);

        foreach ($barisList as $baris) {
            if (! is_array($baris) || ! isset($baris['id'])) {
                continue;
            }

            $idLama = (int) $baris['id'];
            $kolom = array_intersect_key($baris, array_flip($kolomTabel));
            unset($kolom['id']);

            if (array_key_exists('warung_id', $kolom)) {
                $kolom['warung_id'] = $targetId;
            }

            foreach (self::REMAP_FK[$tabel] ?? [] as $kolomFk => $tabelTujuan) {
                if (! array_key_exists($kolomFk, $kolom)) {
                    continue;
                }

                $nilai = $kolom[$kolomFk];

                if ($nilai === null || $nilai === '') {
                    $kolom[$kolomFk] = null;
                    continue;
                }

                $kolom[$kolomFk] = $peta[$tabelTujuan][(int) $nilai] ?? null;
            }

            if ($tabel === 'users') {
                $kolom = $this->unikkanIdentitasUser($kolom);
            }

            if ($tabel === 'metode_bayars' && isset($kolom['gambar']) && is_string($kolom['gambar']) && $kolom['gambar'] !== '') {
                $kolom['gambar'] = $this->salinGambarKeDaftar($kolom['gambar'], $targetId, $berkasArsip, $gambar);
            }

            $idBaru = $this->insertMentah($tabel, $kolom);
            $petaBaru[$idLama] = $idBaru;
        }

        return $petaBaru;
    }

    /**
     * @return list<string>
     */
    private function kolomTabel(string $tabel): array
    {
        static $cache = [];

        if (! isset($cache[$tabel])) {
            $cache[$tabel] = array_map(
                static fn ($kolom) => (string) $kolom,
                DB::connection()->getSchemaBuilder()->getColumnListing($tabel)
            );
        }

        return $cache[$tabel];
    }

    /**
     * Insert mentah via query builder: hash sandi tersalin PERSIS tanpa
     * rehash, dan kolom non-fillable (uid/google_id) bisa diisi sesuai rencana.
     *
     * @param  array<string, mixed>  $kolom
     */
    private function insertMentah(string $tabel, array $kolom): int
    {
        $sekarang = Carbon::now()->toDateTimeString();
        $kolomTabel = $this->kolomTabel($tabel);

        if (in_array('created_at', $kolomTabel, true) && ! array_key_exists('created_at', $kolom)) {
            $kolom['created_at'] = $sekarang;
        }

        if (in_array('updated_at', $kolomTabel, true) && ! array_key_exists('updated_at', $kolom)) {
            $kolom['updated_at'] = $sekarang;
        }

        $id = DB::table($tabel)->insertGetId($kolom);

        return (int) $id;
    }

    /**
     * Unikkan username/email `users` yang bentrok (J.3 langkah 5): akhiran
     * `-2`, `-3`, ... seperti pola auto-provision; email placeholder
     * `<username>@warung.local` ikut di-unik-kan.
     *
     * @param  array<string, mixed>  $kolom
     * @return array<string, mixed>
     */
    private function unikkanIdentitasUser(array $kolom): array
    {
        $usernameAsli = isset($kolom['username']) ? (string) $kolom['username'] : '';
        $dasar = $usernameAsli !== '' ? $usernameAsli : 'anggota';
        $dasar = substr($dasar, 0, 40);
        $username = $dasar;
        $i = 2;

        while (DB::table('users')->where('username', $username)->exists()) {
            $username = $dasar.'-'.$i++;
        }

        $kolom['username'] = $username;

        $email = isset($kolom['email']) ? (string) $kolom['email'] : '';

        if ($email !== '') {
            $emailDasar = $email;
            $emailBaru = $emailDasar;
            $j = 2;

            while (DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower($emailBaru)])->exists()) {
                if (str_ends_with($emailDasar, '@warung.local')) {
                    $emailBaru = $username.'@warung.local';
                    break;
                }

                $bagian = explode('@', $emailDasar, 2);
                $emailBaru = ($bagian[0] ?? $emailDasar).'-'.$j++.('@'.($bagian[1] ?? ''));
            }

            $kolom['email'] = $emailBaru;
        }

        return $kolom;
    }

    /**
     * Siapkan penyalinan satu gambar metode bayar: kembalikan nama tujuan
     * (unik bila bentrok: prefix `w<id>-`) dan antrekan isi untuk ditulis
     * SETELAH commit DB.
     *
     * @param  array<string, string>  $berkasArsip
     * @param  array<int, array{tujuan: string, isi: string}>  $gambar
     */
    private function salinGambarKeDaftar(string $gambar, int $targetId, array $berkasArsip, array &$daftarGambar): string
    {
        $relatif = ltrim(str_replace('\\', '/', $gambar), '/');
        $namaFile = basename($relatif);

        if ($namaFile === '' || $namaFile === '.' || $namaFile === '..') {
            return $gambar;
        }

        $entri = 'files/metode-bayar/'.$namaFile;
        $isi = $berkasArsip[$entri] ?? null;

        if ($isi === null) {
            return $gambar;
        }

        $tujuan = 'metode-bayar/'.$namaFile;

        if (Storage::disk('public')->exists($tujuan)
            || DB::table('metode_bayars')->where('gambar', $tujuan)->exists()
        ) {
            $tujuan = 'metode-bayar/w'.$targetId.'-'.$namaFile;
        }

        $daftarGambar[] = ['tujuan' => $tujuan, 'isi' => $isi];

        return $tujuan;
    }

    /**
     * Langkah 6 J.3: pastikan admin pemulih tetap anggota admin (status
     * aktif) di warung target + punya akun panel `users` di sana.
     */
    private function pastikanAdminPemulih(Pengguna $adminPemulih, Warung $target): void
    {
        $targetId = (int) $target->getKey();
        $penggunaId = (int) $adminPemulih->getKey();

        $anggota = DB::table('anggota_warung')
            ->where('pengguna_id', $penggunaId)
            ->where('warung_id', $targetId)
            ->first();

        if ($anggota === null) {
            DB::table('anggota_warung')->insert([
                'pengguna_id' => $penggunaId,
                'warung_id' => $targetId,
                'peran' => AnggotaWarung::PERAN_ADMIN,
                'status' => AnggotaWarung::STATUS_AKTIF,
                'created_at' => Carbon::now()->toDateTimeString(),
                'updated_at' => Carbon::now()->toDateTimeString(),
            ]);
        } elseif ($anggota->peran !== AnggotaWarung::PERAN_ADMIN || $anggota->status !== AnggotaWarung::STATUS_AKTIF) {
            DB::table('anggota_warung')
                ->where('pengguna_id', $penggunaId)
                ->where('warung_id', $targetId)
                ->update([
                    'peran' => AnggotaWarung::PERAN_ADMIN,
                    'status' => AnggotaWarung::STATUS_AKTIF,
                ]);
        }

        $panel = User::withoutGlobalScope('warung')
            ->where('pengguna_id', $penggunaId)
            ->where('warung_id', $targetId)
            ->first();

        if ($panel !== null) {
            if ($panel->role !== User::ROLE_ADMIN) {
                $panel->forceFill(['role' => User::ROLE_ADMIN])->save();
            }

            return;
        }

        $dasar = Str::slug($adminPemulih->nama, '-') ?: 'admin';
        $dasar = substr($dasar, 0, 40);
        $username = $dasar;
        $i = 2;

        while (User::withoutGlobalScope('warung')->where('username', $username)->exists()) {
            $username = $dasar.'-'.$i++;
        }

        User::withoutGlobalScope('warung')->create([
            'name' => $adminPemulih->nama,
            'username' => $username,
            'email' => $username.'@warung.local',
            // Kata sandi acak tak pernah diumumkan: pola pastikanAkunPanel.
            'password' => Str::random(40),
            'role' => User::ROLE_ADMIN,
            'warung_id' => $targetId,
            'pengguna_id' => $penggunaId,
        ]);
    }
}
