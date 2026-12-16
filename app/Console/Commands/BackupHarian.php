<?php

namespace App\Console\Commands;

use App\Models\Warung;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Backup harian semua warung (`warungku:backup-harian`).
 *
 * Dijadwalkan pukul 03:00 lewat `routes/console.php`. Setiap warung
 * memakai kode pemulihan aktifnya sendiri (dibuat otomatis bila belum ada);
 * backup ditulis HANYA ke lokal. Google Drive diisi manual oleh admin via
 * tombol "Sync ke Google Drive". Kegagalan satu warung tidak menghentikan
 * warung berikutnya; retensi diterapkan per warung di dalam BackupService.
 */
class BackupHarian extends Command
{
    protected $signature = 'warungku:backup-harian {--warung=}';

    protected $description = 'Backup harian seluruh warung ke penyimpanan lokal server Warungku';

    public function __construct(private BackupService $backup)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $query = Warung::query()->orderBy('id');

        if (filled($this->option('warung'))) {
            $query->whereKey((int) $this->option('warung'));
        }

        $gagalTotal = 0;

        foreach ($query->get() as $warung) {
            try {
                $hasil = $this->backup->jalankan($warung, 'otomatis');
                $sukses = $hasil['lokal'] !== null && $hasil['lokal']->status === 'sukses';

                if (! $sukses) {
                    $gagalTotal++;
                }

                $this->info('Warung '.$warung->getKey().' ('.$warung->nama.'): lokal='
                    .($sukses ? 'sukses' : 'gagal'));
            } catch (\Throwable $e) {
                $gagalTotal++;
                $this->error('Warung '.$warung->getKey().' gagal: '.$e->getMessage());
                Log::error('Backup harian warung gagal', [
                    'warung_id' => $warung->getKey(),
                    'pesan' => $e->getMessage(),
                ]);
            }
        }

        return $gagalTotal > 0 ? self::FAILURE : self::SUCCESS;
    }
}
