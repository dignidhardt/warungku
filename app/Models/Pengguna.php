<?php

namespace App\Models;

use App\Services\UidGenerator;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Akun pengguna platform ("orang"), terpisah dari `Warung` (tenant) dan
 * `User` (staf panel di dalam warung).
 *
 * Model ini SENGAJA tidak memakai trait `MilikWarung`: akun pengguna bersifat
 * lintas warung. Akses ke warung tertentu dijembatani relasi `warungs()`
 * lewat pivot `anggota_warung`.
 *
 * `uid` (identitas publik 8 karakter) TIDAK fillable — diisi otomatis oleh
 * hook `creating` lewat UidGenerator bila masih kosong, sehingga tidak bisa
 * dipalsukan dari input massal. `google_id` juga tidak fillable: hanya
 * controller yang boleh mengikatnya (lewat forceFill) setelah memverifikasi
 * akun Google.
 *
 * Balapan UID adalah by design: dua request serentak bisa sama-sama lolos
 * `sudahDipakai()` lalu bentrok di indeks UNIQUE (probabilitas ~0 pada ruang
 * 31^8). Hook `creating` TIDAK mencoba ulang; `QueryException` unique
 * dilempar ke caller untuk ditangani di sana.
 *
 * Kata sandi di-hash otomatis lewat cast `hashed`. Cast vendor TIDAK
 * menghitung ulang nilai yang sudah lolos `Hash::isHashed`: ia hanya
 * memvalidasi algoritma/opsi lewat `verifyConfiguration()` dan melempar
 * `RuntimeException` bila konfigurasinya berbeda. Bila perlu menyalin hash
 * dari tabel lain (mis. migrasi warung lama), salin lewat query builder dengan
 * hash apa adanya agar konsisten dan menghindari `RuntimeException` tersebut.
 */
class Pengguna extends Authenticatable
{
    /** Masa berlaku penanda verifikasi daftar (menit). */
    public const VERIFIKASI_BERLAKU_MENIT = 5;

    /** Masa berlaku penanda lengkapi-data daftar Google (menit). */
    public const DAFTAR_GOOGLE_BERLAKU_MENIT = 5;

    private const SESSION_TELEPON = 'pengguna.verifikasi.telepon';

    private const SESSION_TELEPON_AT = 'pengguna.verifikasi.telepon_at';

    private const SESSION_EMAIL = 'pengguna.verifikasi.email';

    private const SESSION_EMAIL_AT = 'pengguna.verifikasi.email_at';

    private const SESSION_DAFTAR_GOOGLE = 'pengguna.daftar.google';

    private const SESSION_DAFTAR_GOOGLE_AT = 'pengguna.daftar.google_at';

    /**
     * Penanda verifikasi OTP untuk alur UBAH TELEPON di laman Pengaturan.
     * Namespace sengaja TERPISAH dari penanda form daftar supaya OTP yang
     * dikirim untuk satu alur tidak bisa dipakai menyelesaikan alur lain.
     */
    private const SESSION_UBAH_TELEPON = 'pengguna.verifikasi.ubah-telepon';

    private const SESSION_UBAH_TELEPON_AT = 'pengguna.verifikasi.ubah-telepon_at';

    /**
     * `email_terverifikasi` tetap fillable demi konsistensi dengan pola
     * `Warung`; controller WAJIB memakai array eksplisit (bukan
     * `$request->all()`) saat membuat Pengguna. Hardening gaya `forceFill`
     * hanya dipakai untuk `google_id`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nama',
        'telepon',
        'email',
        'email_terverifikasi',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_terverifikasi' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Pengguna $pengguna) {
            if ($pengguna->getAttribute('uid') === null || $pengguna->getAttribute('uid') === '') {
                $pengguna->setAttribute('uid', app(UidGenerator::class)->buat());
            }
        });
    }

    /**
     * Warung yang boleh dibuka pengguna ini beserta perannya.
     */
    public function warungs(): BelongsToMany
    {
        return $this->belongsToMany(Warung::class, 'anggota_warung')
            ->withPivot('peran', 'status');
    }

    /**
     * Punya akses ke warung tertentu?
     *
     * Hanya baris pivot berstatus AKTIF yang dihitung: undangan PENDING
     * belum memberi akses apa pun sampai diterima lewat tombol Surat.
     */
    public function aksesWarung(int $warungId): bool
    {
        return $this->warungs()
            ->whereKey($warungId)
            ->wherePivot('status', AnggotaWarung::STATUS_AKTIF)
            ->exists();
    }

    /**
     * Tandai nomor (sudah E.164) lolos OTP pada alur daftar pengguna.
     */
    public static function tandaiTeleponTerverifikasi(string $e164): void
    {
        session([
            self::SESSION_TELEPON => $e164,
            self::SESSION_TELEPON_AT => now()->getTimestamp(),
        ]);
    }

    /**
     * Nomor yang terverifikasi bila penandanya masih berlaku; null bila
     * belum/tidak ada. Sesudah 5 menit penanda dianggap gugur.
     */
    public static function teleponTerverifikasi(): ?string
    {
        $nomor = session(self::SESSION_TELEPON);

        if (! is_string($nomor) || $nomor === '' || ! self::penandaBerlaku(session(self::SESSION_TELEPON_AT))) {
            return null;
        }

        return $nomor;
    }

    /**
     * Tandai email (lowercase) terverifikasi lewat OAuth Google.
     */
    public static function tandaiEmailTerverifikasi(string $email): void
    {
        session([
            self::SESSION_EMAIL => mb_strtolower(trim($email)),
            self::SESSION_EMAIL_AT => now()->getTimestamp(),
        ]);
    }

    /**
     * Email yang terverifikasi bila penandanya masih berlaku; null bila
     * belum/tidak ada.
     */
    public static function emailTerverifikasi(): ?string
    {
        $email = session(self::SESSION_EMAIL);

        if (! is_string($email) || $email === '' || ! self::penandaBerlaku(session(self::SESSION_EMAIL_AT))) {
            return null;
        }

        return $email;
    }

    /**
     * Hapus semua penanda verifikasi setelah pendaftaran berhasil (sekali pakai).
     */
    public static function bersihkanVerifikasi(): void
    {
        session()->forget([
            self::SESSION_TELEPON,
            self::SESSION_TELEPON_AT,
            self::SESSION_EMAIL,
            self::SESSION_EMAIL_AT,
        ]);
    }

    /**
     * Buang penanda verifikasi TELEPON saja (dipakai saat form daftar dibuka
     * ulang supaya mulai bersih tanpa menyentuh penanda lain).
     */
    public static function buangTeleponTerverifikasi(): void
    {
        session()->forget([
            self::SESSION_TELEPON,
            self::SESSION_TELEPON_AT,
        ]);
    }

    /**
     * Buang penanda verifikasi EMAIL saja.
     */
    public static function buangEmailTerverifikasi(): void
    {
        session()->forget([
            self::SESSION_EMAIL,
            self::SESSION_EMAIL_AT,
        ]);
    }

    /**
     * Tandai nomor baru (E.164) lolos OTP pada alur UBAH TELEPON.
     */
    public static function tandaiTeleponBaruTerverifikasi(string $e164): void
    {
        session([
            self::SESSION_UBAH_TELEPON => $e164,
            self::SESSION_UBAH_TELEPON_AT => now()->getTimestamp(),
        ]);
    }

    /**
     * Nomor baru yang lolos OTP ubah-telepon bila penandanya masih berlaku;
     * null bila belum/tidak ada atau sudah gugur (5 menit).
     */
    public static function teleponBaruTerverifikasi(): ?string
    {
        $nomor = session(self::SESSION_UBAH_TELEPON);

        if (! is_string($nomor) || $nomor === '' || ! self::penandaBerlaku(session(self::SESSION_UBAH_TELEPON_AT))) {
            return null;
        }

        return $nomor;
    }

    /**
     * Buang penanda ubah telepon (sekali pakai).
     */
    public static function bersihkanTeleponBaruTerverifikasi(): void
    {
        session()->forget([
            self::SESSION_UBAH_TELEPON,
            self::SESSION_UBAH_TELEPON_AT,
        ]);
    }

    /**
     * Simpan data akun Google (email + google_id + nama) untuk melengkapi
     * pendaftaran lewat laman `/daftar/lengkapi` (5 menit, sekali pakai).
     *
     * @param  array{email: string, google_id: string, nama: string}  $data
     */
    public static function tandaiDaftarGoogle(array $data): void
    {
        session([
            self::SESSION_DAFTAR_GOOGLE => [
                'email' => mb_strtolower(trim((string) $data['email'])),
                'google_id' => trim((string) $data['google_id']),
                'nama' => trim((string) $data['nama']),
            ],
            self::SESSION_DAFTAR_GOOGLE_AT => now()->getTimestamp(),
        ]);
    }

    /**
     * Data akun Google yang menunggu dilengkapi; null bila belum/tidak ada
     * atau penandanya sudah kedaluwarsa.
     *
     * @return array{email: string, google_id: string, nama: string}|null
     */
    public static function daftarGoogle(): ?array
    {
        $data = session(self::SESSION_DAFTAR_GOOGLE);
        $waktu = session(self::SESSION_DAFTAR_GOOGLE_AT);

        if (! is_array($data) || ! self::penandaBerlaku($waktu, self::DAFTAR_GOOGLE_BERLAKU_MENIT)) {
            return null;
        }

        $email = isset($data['email']) ? (string) $data['email'] : '';
        $googleId = isset($data['google_id']) ? (string) $data['google_id'] : '';

        if ($email === '' || $googleId === '') {
            return null;
        }

        return [
            'email' => $email,
            'google_id' => $googleId,
            'nama' => isset($data['nama']) ? (string) $data['nama'] : '',
        ];
    }

    /**
     * Buang penanda lengkapi-data daftar Google (sekali pakai).
     */
    public static function bersihkanDaftarGoogle(): void
    {
        session()->forget([
            self::SESSION_DAFTAR_GOOGLE,
            self::SESSION_DAFTAR_GOOGLE_AT,
        ]);
    }

    private static function penandaBerlaku(mixed $waktu, int $menit = self::VERIFIKASI_BERLAKU_MENIT): bool
    {
        if (! is_int($waktu) && ! ctype_digit((string) $waktu)) {
            return false;
        }

        return Carbon::createFromTimestamp((int) $waktu)
            ->addMinutes($menit)
            ->isFuture();
    }
}
