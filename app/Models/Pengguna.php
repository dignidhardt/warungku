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
 * Kata sandi di-hash otomatis lewat cast `hashed`. Karena itu, bila perlu
 * menyalin hash dari tabel lain (mis. migrasi warung lama), JANGAN lewat
 * model — cast akan meng-hash ulang hash tersebut. Salin lewat query builder.
 */
class Pengguna extends Authenticatable
{
    /** Masa berlaku penanda verifikasi daftar (menit). */
    public const VERIFIKASI_BERLAKU_MENIT = 5;

    private const SESSION_TELEPON = 'pengguna.verifikasi.telepon';

    private const SESSION_TELEPON_AT = 'pengguna.verifikasi.telepon_at';

    private const SESSION_EMAIL = 'pengguna.verifikasi.email';

    private const SESSION_EMAIL_AT = 'pengguna.verifikasi.email_at';

    /**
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
            ->withPivot('peran');
    }

    /**
     * Punya akses (peran apa pun) ke warung tertentu?
     */
    public function aksesWarung(int $warungId): bool
    {
        return $this->warungs()->whereKey($warungId)->exists();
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
