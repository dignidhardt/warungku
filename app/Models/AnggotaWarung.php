<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Baris pivot `anggota_warung` — keanggotaan seorang pengguna di satu warung.
 *
 * `peran` adalah SUMBER KEBENARAN hak akses (admin/kasir/gudang). Akun panel
 * (`users`) hanyalah "shell" yang perannya disinkronkan dari pivot ini.
 *
 * Nilai `pemilik`/`anggota` lama dimigrasikan: pemilik → admin, anggota →
 * kasir (lihat migrasi ubah peran).
 */
class AnggotaWarung extends Model
{
    public const PERAN_ADMIN = 'admin';

    public const PERAN_KASIR = 'kasir';

    public const PERAN_GUDANG = 'gudang';

    /** @var list<string> */
    public const SEMUA_PERAN = [
        self::PERAN_ADMIN,
        self::PERAN_KASIR,
        self::PERAN_GUDANG,
    ];

    /** Undangan yang belum dijawab: belum memberi akses apa pun. */
    public const STATUS_PENDING = 'PENDING';

    /** Keanggotaan yang sudah diterima: memberi akses sesuai peran. */
    public const STATUS_AKTIF = 'AKTIF';

    protected $table = 'anggota_warung';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pengguna_id',
        'warung_id',
        'peran',
        'status',
    ];

    /**
     * Label tampilan peran: "admin" → "Admin", dst.
     */
    public static function label(string $peran): string
    {
        return match ($peran) {
            self::PERAN_ADMIN => 'Admin',
            self::PERAN_GUDANG => 'Gudang',
            self::PERAN_KASIR => 'Kasir',
            default => ucfirst($peran),
        };
    }

    /**
     * Kelas lencana CSS per peran, konsisten dengan navbar panel:
     * admin = biru, gudang = hijau, kasir = abu.
     */
    public static function lencana(string $peran): string
    {
        return match ($peran) {
            self::PERAN_ADMIN => 'biru',
            self::PERAN_GUDANG => 'hijau',
            default => 'abu',
        };
    }
}
