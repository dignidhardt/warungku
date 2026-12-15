<?php

namespace App\Models;

use App\Models\Concerns\MilikWarung;
use Illuminate\Database\Eloquent\Model;

/**
 * Koneksi Google Drive satu warung (OAuth admin warung).
 *
 * Token akses/refresh disimpan terenkripsi lewat cast `encrypted`
 * (kunci APP_KEY) dan tidak pernah ditampilkan di UI/log. Disconnect
 * bersifat soft: baris tetap, token dan folder_id dikosongkan, `putus_pada`
 * diisi supaya riwayat arsip Drive lama tidak hilang.
 */
class BackupGoogleDrive extends Model
{
    use MilikWarung;

    protected $table = 'backup_google_drives';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warung_id',
        'email_drive',
        'access_token',
        'refresh_token',
        'token_berlaku_sampai',
        'folder_id',
        'terhubung_pada',
        'putus_pada',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_berlaku_sampai' => 'datetime',
            'terhubung_pada' => 'datetime',
            'putus_pada' => 'datetime',
        ];
    }

    /**
     * Koneksi masih dianggap hidup: belum diputus dan punya refresh token.
     */
    public function terhubung(): bool
    {
        return $this->putus_pada === null
            && filled($this->refresh_token);
    }
}
