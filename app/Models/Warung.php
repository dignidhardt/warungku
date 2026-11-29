<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Akun warung (tenant) — fondasi multi-tenant S3a.
 *
 * Warung login dengan NAMA + kata sandi (bukan email), sehingga `nama`
 * diperlakukan seperti identitas: unik dan tidak membedakan huruf besar/kecil.
 * Kata sandi di-hash otomatis lewat cast `hashed`; jangan pernah menyimpan
 * teks mentah.
 *
 * `google_id` sengaja TIDAK fillable: hanya controller yang boleh
 * mengikatnya lewat forceFill(), supaya tidak bisa diisi dari input massal
 * (pola yang sama dengan User).
 */
class Warung extends Authenticatable
{
    /** Masa berlaku penanda verifikasi daftar (menit). */
    public const VERIFIKASI_BERLAKU_MENIT = 5;

    private const SESSION_TELEPON = 'warung.verifikasi.telepon';

    private const SESSION_TELEPON_AT = 'warung.verifikasi.telepon_at';

    private const SESSION_EMAIL = 'warung.verifikasi.email';

    private const SESSION_EMAIL_AT = 'warung.verifikasi.email_at';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nama',
        'telepon',
        'email',
        'email_terverifikasi',
        'password',
        'aktif',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_terverifikasi' => 'boolean',
            'aktif' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Seluruh user (admin/kasir/gudang) milik warung ini.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Riwayat login warung ini (warung sendiri + semua usernya).
     */
    public function loginLogs(): HasMany
    {
        return $this->hasMany(LoginLog::class);
    }

    /**
     * Normalisasi nomor telepon ke E.164 Indonesia (hanya digit, diawali
     * "62").
     *
     * Aturan sama dengan OtpService agar nomor yang diverifikasi OTP dan
     * nomor yang disimpan di kolom `telepon` selalu identik:
     * - `0` di depan        -> `62`
     * - `+62` / `62`        -> tetap `62`
     * - awalan `00` (internasional) DITOLAK
     * - hasil wajib `62` diikuti 8–11 digit (total 10–13 digit)
     *
     * Mengembalikan null bila nomor tidak valid.
     */
    public static function normalisasiTelepon(?string $nilai): ?string
    {
        $digit = preg_replace('/\D+/', '', formatTelepon($nilai));

        if ($digit === '') {
            return null;
        }

        if (str_starts_with($digit, '00')) {
            return null;
        }

        if (str_starts_with($digit, '0')) {
            $digit = '62'.substr($digit, 1);
        }

        if (preg_match('/^62\d{8,11}$/', $digit) !== 1) {
            return null;
        }

        return $digit;
    }

    /**
     * Tandai nomor (sudah E.164) lolos OTP pada alur daftar warung.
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

    private static function penandaBerlaku(mixed $waktu): bool
    {
        if (! is_int($waktu) && ! ctype_digit((string) $waktu)) {
            return false;
        }

        return Carbon::createFromTimestamp((int) $waktu)
            ->addMinutes(self::VERIFIKASI_BERLAKU_MENIT)
            ->isFuture();
    }
}
