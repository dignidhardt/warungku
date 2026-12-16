<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris arsip backup per warung per tujuan.
 *
 * Tabel ini hanya menyimpan metadata arsip; isi arsipnya sendiri berada di
 * disk lokal server (`Backup lokal server Warungku`) atau di Google Drive
 * admin warung. Kolom waktu memakai `dibuat_pada` manual (tanpa timestamps
 * Eloquent) supaya kriteria retensi persis memakai kolom rencana.
 */
class BackupArsip extends Model
{
    use MilikWarung;

    public const TUJUAN_LOKAL = 'lokal';

    public const TUJUAN_GOOGLE_DRIVE = 'google_drive';

    public const STATUS_SUKSES = 'sukses';

    public const STATUS_GAGAL = 'gagal';

    public const PEMICU_MANUAL = 'manual';

    public const PEMICU_OTOMATIS = 'otomatis';

    protected $table = 'backup_arsips';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'kode_id',
        'nama_berkas',
        'tujuan',
        'ukuran_byte',
        'sha256',
        'drive_file_id',
        'manifest_version',
        'pemicu',
        'status',
        'pesan_gagal',
        'dibuat_pada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ukuran_byte' => 'integer',
            'manifest_version' => 'integer',
            'dibuat_pada' => 'datetime',
        ];
    }
}
