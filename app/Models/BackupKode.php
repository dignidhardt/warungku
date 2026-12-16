<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kode pemulihan per warung ( Backup Warungku mandiri).
 *
 * Nilai `kode` disimpan sebagai ciphertext APP_KEY (cast `encrypted`) dan
 * TIDAK pernah diekspos ke JSON/log (`$hidden`). Kode tampilan berupa 52
 * karakter base32 RFC 4648, dikelompokkan 4 karakter dengan tanda `-`.
 * Satu kode aktif per warung dipakai arsip baru; kode lama disimpan supaya
 * arsip lama tetap dipulihkan.
 */
class BackupKode extends Model
{
    use MilikWarung;

    private const ALFABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    protected $table = 'backup_kodes';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'kode',
        'kode_hash',
        'aktif',
        'dibuat_pada',
        'diganti_pada',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['kode'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kode' => 'encrypted',
            'aktif' => 'boolean',
            'dibuat_pada' => 'datetime',
            'diganti_pada' => 'datetime',
        ];
    }

    /**
     * Kode aktif warung, dibuat otomatis bila belum ada.
     *
     * `withoutGlobalScope('warung')` WAJIB: scope MilikWarung menyaring
     * `warung_id IS NULL` bila tidak ada warung aktif (mis. command harian),
     * sehingga tanpa ini tiap run akan membuat kode aktif duplikat.
     */
    public static function aktifUntuk(Warung $warung): self
    {
        return DB::transaction(function () use ($warung) {
            $ada = static::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('aktif', true)
                ->first();

            if ($ada !== null) {
                return $ada;
            }

            return static::buatUntuk($warung);
        });
    }

    /**
     * Nonaktifkan kode aktif lama lalu buat kode baru. Arsip lama TIDAK
     * diubah/re-enkripsi dan tetap memakai kode lama.
     */
    public static function ganti(Warung $warung): self
    {
        return DB::transaction(function () use ($warung) {
            static::withoutGlobalScope('warung')
                ->where('warung_id', $warung->getKey())
                ->where('aktif', true)
                ->update(['aktif' => false, 'diganti_pada' => now()]);

            return static::buatUntuk($warung);
        });
    }

    /**
     * Kode lama (nonaktif) milik warung, terbaru lebih dulu.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function sebelumnyaUntuk(Warung $warung)
    {
        return static::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('aktif', false)
            ->orderByDesc('diganti_pada')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Cari baris kode dari input pengguna (normaisasi + hash, lintas warung).
     * Kode mentah tidak pernah disimpan di session/flash/URL.
     */
    public static function cariDenganKode(string $input): ?self
    {
        $kode = self::normalisasi($input);

        if ($kode === null) {
            return null;
        }

        return static::withoutGlobalScope('warung')
            ->where('kode_hash', hash('sha256', $kode))
            ->first();
    }

    /**
     * 32 byte acak -> base32 RFC 4648 tanpa padding = 52 karakter A-Z2-7.
     */
    public static function buatAcak(): string
    {
        $byte = random_bytes(32);
        $hasil = '';
        $sisa = 0;
        $jumlahSisa = 0;

        $panjang = strlen($byte);
        for ($i = 0; $i < $panjang; $i++) {
            $nilai = ord($byte[$i]);
            $sisa = ($sisa << 8) | $nilai;
            $jumlahSisa += 8;

            while ($jumlahSisa >= 5) {
                $jumlahSisa -= 5;
                $hasil .= self::ALFABET[($sisa >> $jumlahSisa) & 31];
            }
        }

        if ($jumlahSisa > 0) {
            $hasil .= self::ALFABET[($sisa << (5 - $jumlahSisa)) & 31];
        }

        return $hasil;
    }

    /**
     * Tampilan berkelompok: 13 kelompok x 4 karakter dipisah `-`.
     */
    public static function format(string $kode): string
    {
        return implode('-', str_split($kode, 4));
    }

    /**
     * Normalisasi input pengguna: huruf besar, buang semua selain A-Z2-7,
     * wajib tepat 52 karakter. Mengembalikan null bila tidak valid.
     */
    public static function normalisasi(string $input): ?string
    {
        $kode = preg_replace('/[^A-Z2-7]/', '', strtoupper($input)) ?? '';

        return strlen($kode) === 52 ? $kode : null;
    }

    private static function buatUntuk(Warung $warung): self
    {
        $kode = self::buatAcak();

        return static::withoutGlobalScope('warung')->create([
            'warung_id' => $warung->getKey(),
            'kode' => $kode,
            'kode_hash' => hash('sha256', $kode),
            'aktif' => true,
            'dibuat_pada' => now(),
        ]);
    }
}
