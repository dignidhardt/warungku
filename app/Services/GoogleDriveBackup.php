<?php

namespace App\Services;

use App\Models\BackupGoogleDrive;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Klien Google Drive REST v3 untuk backup per warung.
 *
 * Seluruh panggilan jaringan lewat facade `Http` (Guzzle sudah ada, tanpa
 * paket baru) supaya test bisa memakai `Http::fake()`. Scope yang diminta
 * saat OAuth hanya `drive.file` + `openid email`: aplikasi hanya boleh
 * menyentuh berkas/folder yang dibuatnya sendiri.
 *
 * Folder "Warungku" dibuat get-or-create di root Drive akun admin dan
 * `folder_id`-nya disimpan di `backup_google_drives.folder_id`. Upload
 * memakai multipart `files.create?uploadType=multipart` dengan
 * `parents=[folder_id]`. Token refresh memakai endpoint token Google;
 * bila refresh gagal (mis. token dicabut admin di myaccount.google.com)
 * exception `Akun Drive perlu dihubungkan ulang` dilempar dan TIDAK ada
 * token/isi arsip yang pernah ditulis ke log.
 */
class GoogleDriveBackup
{
    private const API_BASE = 'https://www.googleapis.com/drive/v3';

    /**
     * Host unggah media. Endpoint metadata (API_BASE) MENOLAK body multipart
     * (`uploadType=multipart` di /drive/v3/files dijawab 400 parseError),
     * jadi unggahan wajib lewat /upload/drive/v3/files.
     */
    private const UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://www.googleapis.com/oauth2/v2/userinfo';

    /**
     * Pesan kegagalan refresh token yang harus tampil apa adanya di UI.
     */
    public const PESAN_PERLU_HUBUNG_ULANG = 'Akun Drive perlu dihubungkan ulang';

    /**
     * Scope OAuth Drive yang diminta saat menghubungkan akun.
     *
     * @return list<string>
     */
    public static function scopesDrive(): array
    {
        return ['openid', 'email', 'https://www.googleapis.com/auth/drive.file'];
    }

    /**
     * Koneksi Drive warung yang masih hidup (belum diputus + punya refresh token).
     */
    public function koneksiAktif(int $warungId): ?BackupGoogleDrive
    {
        $koneksi = BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->first();

        if ($koneksi === null || ! $koneksi->terhubung()) {
            return null;
        }

        return $koneksi;
    }

    /**
     * Tukar authorization code hasil OAuth Drive menjadi token, ambil email
     * akun Google, lalu upsert `backup_google_drives` untuk warung tsb.
     *
     * Dipakai cabang callback `backup-drive:` di GoogleController. Kredensial
     * client dibaca dari blok `google_drive` (reuse kredensial `google`).
     */
    public function tukarKodeDanSimpan(string $kode, int $warungId): BackupGoogleDrive
    {
        $token = $this->tukarKode($kode);

        $accessToken = (string) ($token['access_token'] ?? '');
        $refreshToken = (string) ($token['refresh_token'] ?? '');
        $expiresIn = (int) ($token['expires_in'] ?? 3600);

        if ($accessToken === '') {
            throw new RuntimeException('Google tidak memberikan token akses Drive.');
        }

        $email = $this->ambilEmail($accessToken);

        if ($email === '') {
            throw new RuntimeException('Google tidak memberikan email akun Drive.');
        }

        $sekarang = Carbon::now();

        return BackupGoogleDrive::withoutGlobalScope('warung')->updateOrCreate(
            ['warung_id' => $warungId],
            [
                'email_drive' => $email,
                'access_token' => $accessToken,
                // Refresh token baru hanya muncul saat consent pertama /
                // prompt=consent; bila kosong pertahankan yang lama.
                'refresh_token' => $refreshToken !== '' ? $refreshToken : $this->refreshTokenLama($warungId),
                'token_berlaku_sampai' => $sekarang->copy()->addSeconds($expiresIn),
                'folder_id' => null,
                'terhubung_pada' => $sekarang,
                'putus_pada' => null,
            ]
        );
    }

    /**
     * Soft-disconnect: isi `putus_pada`, kosongkan token + folder_id.
     * Baris tetap ada supaya riwayat arsip Drive lama tidak hilang, dan
     * file Drive yang sudah terunggah TIDAK dihapus otomatis.
     */
    public function putuskan(int $warungId): void
    {
        BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->update([
                'access_token' => null,
                'refresh_token' => null,
                'folder_id' => null,
                'putus_pada' => Carbon::now(),
            ]);
    }

    /**
     * Pastikan access token segar untuk koneksi ini: refresh bila sudah
     * kedaluwarsa (atau belum ada). Token hasil refresh ditulis kembali
     * (cast `encrypted` di model yang mengenkripsinya).
     *
     * @return string access token segar
     */
    public function pastikanTokenSegar(BackupGoogleDrive $koneksi): string
    {
        $berlakuSampai = $koneksi->token_berlaku_sampai;

        if (filled($koneksi->access_token)
            && $berlakuSampai instanceof Carbon
            && $berlakuSampai->isFuture()
        ) {
            return (string) $koneksi->access_token;
        }

        return $this->refreshToken($koneksi);
    }

    /**
     * Refresh access token dari refresh token yang tersimpan.
     *
     * @return string access token baru
     */
    public function refreshToken(BackupGoogleDrive $koneksi): string
    {
        $refreshToken = (string) $koneksi->refresh_token;

        if ($refreshToken === '') {
            throw new RuntimeException(self::PESAN_PERLU_HUBUNG_ULANG);
        }

        try {
            $respons = Http::asForm()->post(self::TOKEN_URL, [
                'client_id' => (string) config('services.google_drive.client_id'),
                'client_secret' => (string) config('services.google_drive.client_secret'),
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]);
        } catch (Throwable) {
            throw new RuntimeException(self::PESAN_PERLU_HUBUNG_ULANG);
        }

        if ($respons->failed()) {
            throw new RuntimeException(self::PESAN_PERLU_HUBUNG_ULANG);
        }

        $data = $respons->json();
        $accessToken = is_array($data) ? (string) ($data['access_token'] ?? '') : '';

        if ($accessToken === '') {
            throw new RuntimeException(self::PESAN_PERLU_HUBUNG_ULANG);
        }

        $expiresIn = is_array($data) ? (int) ($data['expires_in'] ?? 3600) : 3600;

        $koneksi->forceFill([
            'access_token' => $accessToken,
            'token_berlaku_sampai' => Carbon::now()->addSeconds($expiresIn),
        ])->save();

        return $accessToken;
    }

    /**
     * Folder "Warungku" get-or-create di root Drive akun (id disimpan).
     */
    public function pastikanFolder(BackupGoogleDrive $koneksi): string
    {
        if (filled($koneksi->folder_id)) {
            return (string) $koneksi->folder_id;
        }

        $namaFolder = (string) config('backup.folder_drive', 'Warungku');
        $token = $this->pastikanTokenSegar($koneksi);

        $query = "mimeType = 'application/vnd.google-apps.folder' and name = '"
            .str_replace("'", "\\'", $namaFolder)
            ."' and 'root' in parents and trashed = false";

        $respons = Http::withToken($token)
            ->get(self::API_BASE.'/files', [
                'q' => $query,
                'spaces' => 'drive',
                'fields' => 'files(id,name)',
                'pageSize' => 10,
            ]);

        if ($respons->failed()) {
            throw new RuntimeException('Gagal mencari folder Drive Warungku.');
        }

        $files = $respons->json('files');
        $folderId = is_array($files) && isset($files[0]['id']) ? (string) $files[0]['id'] : '';

        if ($folderId === '') {
            $buat = Http::withToken($token)
                ->acceptJson()
                ->post(self::API_BASE.'/files?fields=id', [
                    'name' => $namaFolder,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => ['root'],
                ]);

            if ($buat->failed()) {
                throw new RuntimeException('Gagal membuat folder Drive Warungku.');
            }

            $folderId = (string) $buat->json('id', '');
        }

        if ($folderId === '') {
            throw new RuntimeException('Folder Drive Warungku tidak ditemukan.');
        }

        $koneksi->forceFill(['folder_id' => $folderId])->save();

        return $folderId;
    }

    /**
     * Unggah satu berkas arsip ke folder Drive warung (multipart).
     *
     * @return string id file Drive hasil upload
     */
    public function unggah(BackupGoogleDrive $koneksi, string $pathFile, string $namaBerkas): string
    {
        $folderId = $this->pastikanFolder($koneksi);
        $token = $this->pastikanTokenSegar($koneksi);
        $isi = file_get_contents($pathFile);

        if ($isi === false) {
            throw new RuntimeException('Berkas arsip tidak dapat dibaca untuk diunggah ke Drive.');
        }

        // Body multipart/related disusun manual: attach() Laravel mengirim
        // multipart/form-data yang ditolak Google untuk uploadType=multipart.
        $boundary = 'warungku-'.bin2hex(random_bytes(16));
        $metadata = json_encode([
            'name' => $namaBerkas,
            'parents' => [$folderId],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $body = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .$metadata."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: application/zip\r\n\r\n"
            .$isi."\r\n"
            ."--{$boundary}--\r\n";

        $respons = Http::withToken($token)
            ->withBody($body, 'multipart/related; boundary='.$boundary)
            ->post(self::UPLOAD_BASE.'/files?uploadType=multipart&fields=id');

        if ($respons->failed()) {
            throw new RuntimeException('Unggah ke Google Drive gagal.');
        }

        $id = (string) $respons->json('id', '');

        if ($id === '') {
            throw new RuntimeException('Unggah ke Google Drive gagal.');
        }

        return $id;
    }

    /**
     * Hapus satu berkas Drive (dipakai retensi). Kegagalan di sini tidak
     * boleh menggagalkan retensi lokal — pemanggil yang memutuskan.
     */
    public function hapusFile(BackupGoogleDrive $koneksi, string $driveFileId): void
    {
        if ($driveFileId === '') {
            return;
        }

        $token = $this->pastikanTokenSegar($koneksi);

        Http::withToken($token)->delete(self::API_BASE.'/files/'.urlencode($driveFileId));
    }

    /**
     * Unduh berkas Drive sebagai stream (proxy unduh di controller).
     *
     * @return \Psr\Http\Message\StreamInterface
     */
    public function unduhStream(BackupGoogleDrive $koneksi, string $driveFileId)
    {
        $token = $this->pastikanTokenSegar($koneksi);

        $responspon = Http::withToken($token)
            ->withOptions(['sink' => false])
            ->get(self::API_BASE.'/files/'.urlencode($driveFileId).'?alt=media');

        if ($responspon->failed()) {
            throw new RuntimeException('Unduh dari Google Drive gagal.');
        }

        return $responspon->toPsrResponse()->getBody();
    }

    /**
     * Tukar authorization code Drive menjadi payload token Google.
     *
     * @return array<string, mixed>
     */
    private function tukarKode(string $kode): array
    {
        $respons = Http::asForm()->post(self::TOKEN_URL, [
            'code' => $kode,
            'client_id' => (string) config('services.google_drive.client_id'),
            'client_secret' => (string) config('services.google_drive.client_secret'),
            'redirect_uri' => (string) config('services.google_drive.redirect'),
            'grant_type' => 'authorization_code',
        ]);

        if ($respons->failed()) {
            throw new RuntimeException('Penukaran kode Google Drive gagal.');
        }

        $data = $respons->json();

        return is_array($data) ? $data : [];
    }

    private function refreshTokenLama(int $warungId): ?string
    {
        $lama = BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->first();

        return $lama?->refresh_token;
    }

    private function ambilEmail(string $accessToken): string
    {
        $respons = Http::withToken($accessToken)->get(self::USERINFO_URL);

        if ($respons->failed()) {
            return '';
        }

        return mb_strtolower(trim((string) $respons->json('email', '')));
    }
}
