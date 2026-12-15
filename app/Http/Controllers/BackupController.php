<?php

namespace App\Http\Controllers;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\BackupService;
use App\Services\GoogleDriveBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Laman Backup Warungku (admin warung saja; middleware IsAdmin di rute).
 *
 * Semua arsip yang ditangani wajib milik warung aktif
 * (`currentWarung()->id`); arsip warung lain selalu 404 (cross-tenant).
 * Restore memakai passphrase platform dari config — admin tidak pernah
 * diminta sandi arsip.
 */
class BackupController extends Controller
{
    /**
     * Prefix state OAuth untuk intent menghubungkan Google Drive.
     */
    public const DRIVE_STATE_PREFIX = 'backup-drive:';

    private const DRIVE_STATE_SESSION = 'backup_drive_state';

    public function __construct(
        private BackupService $backup,
        private GoogleDriveBackup $drive,
    ) {}

    public function index()
    {
        $warungId = (int) currentWarung()->getKey();

        $arsips = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->get();

        $drive = BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->first();

        $totalUkuran = $arsips->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->sum('ukuran_byte');

        return view('backup.index', [
            'arsips' => $arsips,
            'drive' => $drive,
            'driveTerhubung' => $drive !== null && $drive->terhubung(),
            'warungKosong' => $this->warungKosongUntukAdmin(),
            'totalUkuranLokal' => (int) $totalUkuran,
            'passphraseSiap' => filled(config('backup.passphrase')),
        ]);
    }

    /**
     * Tombol "Backup sekarang": sinkron, hasil per tujuan di flash.
     */
    public function jalankan()
    {
        $warung = currentWarung();

        if (blank(config('backup.passphrase'))) {
            return redirect()->route('backup.index')
                ->with('error', 'Sandi backup belum diatur — hubungi pemilik platform.');
        }

        $hasil = $this->backup->jalankan($warung, BackupArsip::PEMICU_MANUAL);

        $pesan = [];
        $lokal = $hasil['lokal'] ?? null;

        if ($lokal !== null && $lokal->status === BackupArsip::STATUS_SUKSES) {
            $pesan[] = BackupService::LABEL_LOKAL.': sukses ('.$this->formatUkuran((int) $lokal->ukuran_byte).')';
        } elseif ($lokal !== null) {
            $pesan[] = BackupService::LABEL_LOKAL.': gagal: '.($lokal->pesan_gagal ?? 'terjadi kesalahan');
        }

        $drive = $hasil['drive'] ?? null;

        if ($drive !== null) {
            if ($drive->status === BackupArsip::STATUS_SUKSES) {
                $pesan[] = 'Google Drive: sukses ('.$this->formatUkuran((int) $drive->ukuran_byte).')';
            } else {
                $pesan[] = 'Google Drive: gagal: '.($drive->pesan_gagal ?? 'terjadi kesalahan');
            }
        }

        $semuaSukses = ($lokal === null || $lokal->status === BackupArsip::STATUS_SUKSES)
            && ($drive === null || $drive->status === BackupArsip::STATUS_SUKSES);

        return redirect()->route('backup.index')
            ->with($semuaSukses ? 'success' : 'error', implode(' · ', $pesan));
    }

    /**
     * Unduh arsip lokal sebagai berkas unduhan.
     */
    public function unduh(BackupArsip $arsip)
    {
        $this->pastikanMilikWarungAktif($arsip);

        if ($arsip->tujuan !== BackupArsip::TUJUAN_LOKAL || $arsip->status !== BackupArsip::STATUS_SUKSES) {
            abort(404);
        }

        $path = $this->backup->pathLokal($arsip->nama_berkas);

        if (! is_file($path)) {
            abort(404);
        }

        return response()->download($path, $arsip->nama_berkas);
    }

    /**
     * Unduh arsip Drive lewat proxy stream (token tidak pernah ke klien).
     */
    public function unduhDrive(BackupArsip $arsip)
    {
        $this->pastikanMilikWarungAktif($arsip);

        if ($arsip->tujuan !== BackupArsip::TUJUAN_GOOGLE_DRIVE
            || $arsip->status !== BackupArsip::STATUS_SUKSES
            || blank($arsip->drive_file_id)
        ) {
            abort(404);
        }

        $koneksi = $this->drive->koneksiAktif((int) currentWarung()->getKey());

        if ($koneksi === null) {
            return redirect()->route('backup.index')
                ->with('error', 'Akun Drive perlu dihubungkan ulang');
        }

        try {
            $stream = $this->drive->unduhStream($koneksi, (string) $arsip->drive_file_id);
        } catch (Throwable) {
            return redirect()->route('backup.index')
                ->with('error', 'Unduh dari Google Drive gagal.');
        }

        return response()->stream(function () use ($stream) {
            while (! $stream->eof()) {
                echo $stream->read(8192);
            }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.str_replace('"', '', $arsip->nama_berkas).'"',
        ]);
    }

    /**
     * Mulai OAuth Google Drive. State berprefix `backup-drive:` disimpan di
     * session bersama warung/user pemicu supaya callback tidak bisa ditanam
     * lintas sesi.
     */
    public function hubungkanDrive()
    {
        if (blank(config('services.google_drive.client_id')) || blank(config('services.google_drive.client_secret'))) {
            return redirect()->route('backup.index')
                ->with('error', 'Google Drive belum diaktifkan. Hubungi admin warung.');
        }

        $state = self::DRIVE_STATE_PREFIX.Str::random(32);

        session([
            self::DRIVE_STATE_SESSION => [
                'state' => $state,
                'warung_id' => (int) currentWarung()->getKey(),
                'user_id' => (int) Auth::id(),
            ],
        ]);

        return Socialite::driver('google')
            ->stateless()
            ->scopes(GoogleDriveBackup::scopesDrive())
            ->with(['state' => $state, 'access_type' => 'offline', 'prompt' => 'consent'])
            ->redirect();
    }

    /**
     * Callback OAuth Drive dari rute bersama `/auth/google/callback`.
     *
     * Dipanggil GoogleController::handleCallback bila state berawalan
     * `backup-drive:`. Validasi state (hash_equals + prefix) di sini;
     * penukaran code + email + upsert token diserahkan ke GoogleDriveBackup.
     */
    public function callbackDrive(Request $request)
    {
        $tersimpan = session(self::DRIVE_STATE_SESSION);
        session()->forget(self::DRIVE_STATE_SESSION);

        $state = (string) $request->input('state', '');
        $stateSesi = is_array($tersimpan) ? (string) ($tersimpan['state'] ?? '') : '';

        if (! str_starts_with($state, self::DRIVE_STATE_PREFIX)
            || $stateSesi === ''
            || ! hash_equals($stateSesi, $state)
            || ! is_array($tersimpan)
            || ! isset($tersimpan['warung_id'], $tersimpan['user_id'])
        ) {
            return redirect()->route('backup.index')
                ->with('error', 'Sesi menghubungkan Google Drive tidak valid. Coba lagi dari laman Backup.');
        }

        if ($request->filled('error') || blank($request->input('code'))) {
            return redirect()->route('backup.index')
                ->with('error', 'Menghubungkan Google Drive dibatalkan atau gagal. Coba lagi.');
        }

        try {
            $koneksi = $this->drive->tukarKodeDanSimpan(
                (string) $request->input('code'),
                (int) $tersimpan['warung_id']
            );
        } catch (Throwable) {
            return redirect()->route('backup.index')
                ->with('error', 'Gagal menghubungkan Google Drive. Coba lagi.');
        }

        return redirect()->route('backup.index')
            ->with('success', 'Google Drive terhubung: '.$koneksi->email_drive);
    }

    public function putuskanDrive()
    {
        $this->drive->putuskan((int) currentWarung()->getKey());

        return redirect()->route('backup.index')
            ->with('success', 'Google Drive diputuskan. Berkas yang sudah terunggah tidak ikut terhapus.');
    }

    /**
     * Pulihkan dari unggahan `.zip` ATAU arsip lokal terdaftar (`arsip_id`,
     * milik warung target saja) ke warung kosong terpilih (`warung_id`).
     */
    public function restore(Request $request)
    {
        $aturan = [
            'warung_id' => ['required', 'integer'],
            'arsip_id' => ['nullable', 'integer'],
            'file' => ['nullable', 'file', 'mimes:zip', 'max:'.(int) ((int) config('backup.max_upload', 200 * 1024 * 1024) / 1024)],
        ];

        $request->validate($aturan);

        if (! $request->hasFile('file') && blank($request->input('arsip_id'))) {
            return redirect()->route('backup.index')
                ->with('error', 'Pilih berkas .zip arsip atau arsip lokal terlebih dahulu.');
        }

        $target = $this->warungTargetRestore((int) $request->input('warung_id'));

        if ($target === null) {
            return redirect()->route('backup.index')
                ->with('error', 'Warung tujuan restore tidak ditemukan atau bukan warung kosong milik Anda.');
        }

        $admin = $this->penggunaLogin();

        if ($admin === null) {
            return redirect()->route('backup.index')
                ->with('error', 'Sesi pengguna tidak ditemukan. Masuk kembali lalu coba lagi.');
        }

        try {
            if ($request->hasFile('file')) {
                $pathZip = $request->file('file')->getRealPath();
            } else {
                $arsip = BackupArsip::withoutGlobalScope('warung')
                    ->whereKey((int) $request->input('arsip_id'))
                    ->where('warung_id', (int) $target->getKey())
                    ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                    ->where('status', BackupArsip::STATUS_SUKSES)
                    ->first();

                if ($arsip === null) {
                    return redirect()->route('backup.index')
                        ->with('error', 'Arsip lokal tidak ditemukan untuk warung tujuan.');
                }

                $pathZip = $this->backup->pathLokal($arsip->nama_berkas);
            }

            $this->backup->pulihkan($pathZip, $target, $admin);
        } catch (RuntimeException $e) {
            return redirect()->route('backup.index')
                ->with('error', $e->getMessage());
        } catch (Throwable) {
            return redirect()->route('backup.index')
                ->with('error', 'Restore gagal. Tidak ada data yang berubah.');
        }

        return redirect()->route('backup.index')
            ->with('success', 'Restore selesai ke warung '.$target->nama.'.');
    }

    public function hapus(BackupArsip $arsip)
    {
        $this->pastikanMilikWarungAktif($arsip);
        $this->backup->hapusArsip($arsip);

        return redirect()->route('backup.index')
            ->with('success', 'Arsip backup dihapus.');
    }

    /**
     * Daftar warung kosong milik pengguna login yang jadi admin aktif —
     * satu-satunya tujuan restore yang sah dari UI.
     *
     * @return list<Warung>
     */
    private function warungKosongUntukAdmin(): array
    {
        $pengguna = $this->penggunaLogin();

        if ($pengguna === null) {
            return [];
        }

        return $this->backup->warungKosongMilik($pengguna);
    }

    /**
     * Warung target restore: milik pengguna login sebagai admin aktif DAN
     * lolos cek kosong. Null bila tidak memenuhi salah satunya.
     */
    private function warungTargetRestore(int $warungId): ?Warung
    {
        $pengguna = $this->penggunaLogin();

        if ($pengguna === null) {
            return null;
        }

        $adminAktif = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warungId)
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->exists();

        if (! $adminAktif) {
            return null;
        }

        if (! $this->backup->warungKosong($warungId, (int) $pengguna->getKey())) {
            return null;
        }

        return Warung::query()->find($warungId);
    }

    /**
     * Akun pengguna platform di balik akun panel yang sedang login.
     */
    private function penggunaLogin(): ?Pengguna
    {
        $user = Auth::user();

        if ($user === null || blank($user->pengguna_id ?? null)) {
            return null;
        }

        return Pengguna::query()->find((int) $user->pengguna_id);
    }

    private function pastikanMilikWarungAktif(BackupArsip $arsip): void
    {
        if ((int) $arsip->warung_id !== (int) currentWarung()->getKey()) {
            abort(404);
        }
    }

    private function formatUkuran(int $byte): string
    {
        if ($byte >= 1024 * 1024) {
            return number_format($byte / (1024 * 1024), 1, ',', '.').' MB';
        }

        if ($byte >= 1024) {
            return number_format($byte / 1024, 1, ',', '.').' KB';
        }

        return $byte.' B';
    }
}
