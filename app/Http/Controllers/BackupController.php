<?php

namespace App\Http\Controllers;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\BackupKode;
use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\BackupService;
use App\Services\GoogleDriveBackup;
use App\Services\PembuatWarung;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Laman Backup Warungku (admin warung saja; middleware IsAdmin di rute).
 *
 * Semua arsip yang ditangani wajib milik warung aktif
 * (`currentWarung()->id`), kecuali pencarian/pemulihan lintas warung yang
 * terverifikasi lewat hash kode pemulihan. Kode disimpan terenkripsi dan
 * TIDAK pernah masuk flash/session/URL/old input — yang disimpan di session
 * hanya id baris kode (`backup_restore_kode_id`).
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
        $warung = currentWarung();
        $warungId = (int) $warung->getKey();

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

        $kodeAktifBaris = BackupKode::aktifUntuk($warung);

        $arsipBelumSync = 0;
        foreach ($arsips->where('tujuan', BackupArsip::TUJUAN_LOKAL)->where('status', BackupArsip::STATUS_SUKSES) as $lokal) {
            $sudahAda = BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->where('nama_berkas', $lokal->nama_berkas)
                ->exists();

            if (! $sudahAda) {
                $arsipBelumSync++;
            }
        }

        return view('backup.index', [
            'arsips' => $arsips,
            'drive' => $drive,
            'driveTerhubung' => $drive !== null && $drive->terhubung(),
            'warungKosong' => $this->warungKosongUntukAdmin(),
            'totalUkuranLokal' => (int) $totalUkuran,
            'kuotaLokalByte' => (int) config('backup.kuota_lokal_byte', 2 * 1024 * 1024 * 1024),
            'kodeAktif' => (string) $kodeAktifBaris->kode,
            'kodeSebelumnya' => BackupKode::sebelumnyaUntuk($warung),
            'arsipBelumSync' => $arsipBelumSync,
            'arsipHasilCari' => null,
            'kodeCariId' => null,
        ]);
    }

    /**
     * Tombol "Backup sekarang": lokal saja, tanpa unggah Drive.
     */
    public function jalankan()
    {
        $hasil = $this->backup->jalankan(currentWarung(), BackupArsip::PEMICU_MANUAL);

        $lokal = $hasil['lokal'] ?? null;

        if ($lokal !== null && $lokal->status === BackupArsip::STATUS_SUKSES) {
            return redirect()->route('backup.index')
                ->with('success', BackupService::LABEL_LOKAL.': sukses ('.$this->formatUkuran((int) $lokal->ukuran_byte).')');
        }

        return redirect()->route('backup.index')
            ->with('error', BackupService::LABEL_LOKAL.': gagal: '.($lokal->pesan_gagal ?? 'terjadi kesalahan'));
    }

    /**
     * Tombol "Ganti kode": arsip berikutnya memakai kode baru, arsip lama
     * tetap memakai kode lama (tidak di-re-enkripsi).
     */
    public function gantiKode()
    {
        BackupKode::ganti(currentWarung());

        return redirect()->route('backup.index')
            ->with('success', 'Kode pemulihan baru dibuat. Arsip lama tetap memakai kode sebelumnya.');
    }

    /**
     * Tombol "Sync ke Google Drive": unggah manual arsip lokal yang belum
     * tersinkron.
     */
    public function sinkronDrive()
    {
        try {
            $hasil = $this->backup->sinkronDrive(currentWarung());
        } catch (RuntimeException $e) {
            return redirect()->route('backup.index')->with('error', $e->getMessage());
        }

        return redirect()->route('backup.index')
            ->with('success', $hasil['terunggah'].' arsip diunggah, '.$hasil['dilewati'].' dilewati.');
    }

    /**
     * Cari arsip lintas warung dengan kode pemulihan. Hanya id baris kode
     * yang disimpan di session — kode mentah tidak pernah di-flash.
     */
    public function cariArsip(Request $request)
    {
        $request->validate(['kode' => ['required', 'string']]);

        $kodeBaris = BackupKode::cariDenganKode((string) $request->input('kode'));

        if ($kodeBaris === null) {
            session()->forget('backup_restore_kode_id');

            return redirect()->route('backup.index')
                ->with('error', 'Kode pemulihan tidak ditemukan.');
        }

        $arsips = BackupArsip::withoutGlobalScope('warung')
            ->where('kode_id', $kodeBaris->getKey())
            ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->get();

        if ($arsips->isEmpty()) {
            session()->forget('backup_restore_kode_id');

            return redirect()->route('backup.index')
                ->with('error', 'Kode pemulihan tidak ditemukan.');
        }

        $sessionId = (int) $kodeBaris->getKey();
        session(['backup_restore_kode_id' => $sessionId]);

        $view = $this->index();

        return $view->with([
            'arsipHasilCari' => $arsips,
            'kodeCariId' => $sessionId,
        ]);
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
     * Pulihkan dari hasil pencarian kode (`arsip_id`, diverifikasi terhadap
     * session) ATAU unggahan `.zip` + kode ke warung kosong terpilih.
     */
    public function restore(Request $request)
    {
        $aturan = [
            'warung_id' => ['required', 'integer'],
            'arsip_id' => ['nullable', 'integer'],
            'kode' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'mimes:zip', 'max:'.(int) ((int) config('backup.max_upload', 200 * 1024 * 1024) / 1024)],
        ];

        $request->validate($aturan);

        $adaFile = $request->hasFile('file');
        $arsipId = $request->input('arsip_id');
        $kodeInput = trim((string) $request->input('kode', ''));

        if (! $adaFile && blank($arsipId) && $kodeInput === '') {
            return redirect()->route('backup.index')
                ->with('error', 'Pilih berkas .zip atau isi Kode pemulihan terlebih dahulu.');
        }

        $dariArsip = ! $adaFile;

        $kodePakai = null;
        $arsip = null;

        if ($dariArsip) {
            if (blank($arsipId)) {
                $kodeBaris = BackupKode::cariDenganKode($kodeInput);

                if ($kodeBaris === null) {
                    session()->forget('backup_restore_kode_id');

                    return redirect()->route('backup.index')
                        ->with('error', 'Kode pemulihan tidak ditemukan.');
                }

                $arsip = BackupArsip::withoutGlobalScope('warung')
                    ->where('kode_id', $kodeBaris->getKey())
                    ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                    ->where('status', BackupArsip::STATUS_SUKSES)
                    ->orderByDesc('dibuat_pada')
                    ->orderByDesc('id')
                    ->first();

                if ($arsip === null) {
                    session()->forget('backup_restore_kode_id');

                    return redirect()->route('backup.index')
                        ->with('error', 'Kode pemulihan tidak ditemukan.');
                }

                $kodePakai = (string) $kodeBaris->kode;
            } else {
                $kodeId = session('backup_restore_kode_id');

                $arsip = BackupArsip::withoutGlobalScope('warung')
                    ->whereKey((int) $arsipId)
                    ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                    ->where('status', BackupArsip::STATUS_SUKSES)
                    ->first();

                if ($kodeId === null || $arsip === null || $arsip->kode_id === null
                    || (int) $arsip->kode_id !== (int) $kodeId
                ) {
                    session()->forget('backup_restore_kode_id');

                    return redirect()->route('backup.index')
                        ->with('error', 'Kode pemulihan tidak ditemukan.');
                }

                $kodeBaris = BackupKode::withoutGlobalScope('warung')->find((int) $kodeId);

                if ($kodeBaris === null) {
                    session()->forget('backup_restore_kode_id');

                    return redirect()->route('backup.index')
                        ->with('error', 'Kode pemulihan tidak ditemukan.');
                }

                $kodePakai = (string) $kodeBaris->kode;
            }
        } else {
            $file = $request->file('file');

            if ($kodeInput !== '') {
                $kodeBaris = BackupKode::cariDenganKode($kodeInput);

                if ($kodeBaris === null) {
                    return redirect()->route('backup.index')
                        ->with('error', 'Kode pemulihan tidak ditemukan.');
                }
            } else {
                $kodeBaris = $this->backup->kodeUntukUnggahan($file->getRealPath(), $file->getClientOriginalName());

                if ($kodeBaris === null) {
                    return redirect()->route('backup.index')
                        ->with('error', 'Arsip .zip tidak dikenali. Gunakan Kode pemulihan.');
                }
            }

            $kodePakai = (string) $kodeBaris->kode;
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
            if ($dariArsip) {
                $pathZip = $this->backup->pathLokal($arsip->nama_berkas);

                if (! is_file($pathZip)) {
                    return redirect()->route('backup.index')
                        ->with('error', 'Arsip lokal tidak ditemukan.');
                }
            } else {
                $pathZip = $request->file('file')->getRealPath();
            }

            $this->backup->pulihkan($pathZip, $target, $admin, $kodePakai);
        } catch (RuntimeException $e) {
            return redirect()->route('backup.index')
                ->with('error', $e->getMessage());
        } catch (Throwable) {
            return redirect()->route('backup.index')
                ->with('error', 'Restore gagal. Tidak ada data yang berubah.');
        }

        if ($dariArsip) {
            session()->forget('backup_restore_kode_id');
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

    public function buatWarung(Request $request): JsonResponse
    {
        $pengguna = $this->penggunaLogin();

        if ($pengguna === null) {
            return response()->json(['message' => 'Sesi pengguna tidak ditemukan. Masuk kembali lalu coba lagi.'], 403);
        }

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $nama = trim((string) $data['nama']);

        if ($nama === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama warung wajib diisi.',
            ]);
        }

        $duplikat = Warung::query()
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->exists();

        if ($duplikat) {
            throw ValidationException::withMessages([
                'nama' => 'Nama warung sudah dipakai.',
            ]);
        }

        try {
            $warung = app(PembuatWarung::class)->buat($pengguna, $nama, (string) $data['password']);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            throw ValidationException::withMessages([
                'nama' => 'Nama warung sudah dipakai.',
            ]);
        }

        return response()->json(['id' => $warung->getKey(), 'nama' => $warung->nama], 201);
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
        return ukuran_berkas($byte);
    }
}
