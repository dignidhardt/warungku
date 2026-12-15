<?php

namespace App\Console\Commands;

use App\Models\Warung;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Backup harian semua warung (`warungku:backup-harian`).
 *
 * Dijadwalkan pukul 03:00 lewat `routes/console.php`. Passphrase kosong
 * = gagal jelas dan berhenti (fail-fast, tanpa fallback arsip polos).
 * Kegagalan satu warung tidak menghentikan warung berikutnya; tujuan
 * lokal selalu dicoba, tujuan Drive mengikuti koneksi tiap warung, dan
 * retensi diterapkan per warung di dalam BackupService.
 */
class BackupHarian extends Command
{
    protected $signature = 'warungku:backup-harian {--warung=} {--tujuan=}';

    protected $description = 'Backup harian seluruh warung ke lokal dan Google Drive bila terhubung';

    public function __construct(private BackupService $backup)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (blank(config('backup.passphrase'))) {
            $pesan = 'WARUNGKU_BACKUP_PASSPHRASE kosong — backup harian dibatalkan (fail-fast, tanpa fallback tanpa enkripsi).';

            $this->error($pesan);
            Log::error($pesan);

            return self::FAILURE;
        }

        $query = Warung::query()->orderBy('id');

        if (filled($this->option('warung'))) {
            $query->whereKey((int) $this->option('warung'));
        }

        $tujuanDiminta = $this->option('tujuan') !== null && $this->option('tujuan') !== ''
            ? (string) $this->option('tujuan')
            : null;

        $gagalTotal = 0;

        foreach ($query->get() as $warung) {
            try {
                $hasil = $this->backup->jalankan($warung, 'otomatis');

                // Opsi --tujuan hanya membatasi ringkasan/ekspektasi untuk
                // operasi manual terarah; pembuatan arsip tetap mengikuti
                // aturan default (lokal selalu, Drive bila terhubung).
                if ($tujuanDiminta === 'lokal' && ($hasil['lokal'] === null || $hasil['lokal']->status !== 'sukses')) {
                    $gagalTotal++;
                } elseif ($tujuanDiminta === 'google_drive' && isset($hasil['drive']) && $hasil['drive'] !== null && $hasil['drive']->status !== 'sukses') {
                    $gagalTotal++;
                } elseif ($tujuanDiminta === null
                    && (($hasil['lokal'] !== null && $hasil['lokal']->status !== 'sukses')
                        || (isset($hasil['drive']) && $hasil['drive'] !== null && $hasil['drive']->status !== 'sukses'))
                ) {
                    $gagalTotal++;
                }

                $this->info('Warung '.$warung->getKey().' ('.$warung->nama.'): lokal='
                    .(($hasil['lokal'] !== null && $hasil['lokal']->status === 'sukses') ? 'sukses' : 'gagal')
                    .', drive='
                    .(isset($hasil['drive']) && $hasil['drive'] !== null
                        ? ($hasil['drive']->status === 'sukses' ? 'sukses' : 'gagal')
                        : 'tidak terhubung'));
            } catch (\Throwable $e) {
                $gagalTotal++;
                $this->error('Warung '.$warung->getKey().' gagal: '.$e->getMessage());
                Log::error('Backup harian warung gagal.', [
                    'warung_id' => $warung->getKey(),
                    'pesan' => $e->getMessage(),
                ]);
            }
        }

        return $gagalTotal > 0 ? self::FAILURE : self::SUCCESS;
    }
}
