<?php

namespace App\Services;

use App\Models\AnggotaWarung;
use App\Models\BackupArsip;
use App\Models\BackupGoogleDrive;
use App\Models\BackupKode;
use App\Models\Pengguna;
use App\Models\Warung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class KonfigurasiWarungService
{
    public function __construct(private BackupService $backup) {}

    public function pastikanAdmin(Warung $warung): Pengguna
    {
        $pengguna = Auth::guard('pengguna')->user();

        if ($pengguna === null) {
            abort(403, 'Hanya admin warung yang bisa membuka konfigurasi.');
        }

        $admin = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->exists();

        if (! $admin) {
            abort(403, 'Hanya admin warung yang bisa membuka konfigurasi.');
        }

        return $pengguna;
    }

    /**
     * @return list<Warung>
     */
    public function warungKosong(Pengguna $pengguna): array
    {
        return $this->backup->warungKosongMilik($pengguna);
    }

    public function dataHalaman(Warung $warung, Pengguna $pengguna, array $tambahan = []): array
    {
        $anggota = DB::table('anggota_warung as aw')
            ->join('penggunas as p', 'p.id', '=', 'aw.pengguna_id')
            ->where('aw.warung_id', $warung->getKey())
            ->where('aw.status', AnggotaWarung::STATUS_AKTIF)
            ->orderByRaw('CASE WHEN aw.peran = ? THEN 0 ELSE 1 END', [AnggotaWarung::PERAN_ADMIN])
            ->orderBy('p.nama')
            ->get([
                'aw.id',
                'aw.pengguna_id',
                'aw.peran',
                'p.nama',
                'p.uid',
            ])
            ->map(fn ($baris) => [
                'id' => (int) $baris->id,
                'pengguna_id' => (int) $baris->pengguna_id,
                'peran' => (string) $baris->peran,
                'nama' => (string) $baris->nama,
                'uid' => (string) $baris->uid,
            ])
            ->all();

        $logAkses = DB::table('login_logs as ll')
            ->leftJoin('users as u', 'u.id', '=', 'll.user_id')
            ->where('ll.warung_id', $warung->getKey())
            ->orderByDesc('ll.logged_in_at')
            ->orderByDesc('ll.id')
            ->limit(10)
            ->get(['ll.role', 'll.logged_in_at', 'u.name'])
            ->map(fn ($baris) => [
                'nama' => $baris->name !== null ? (string) $baris->name : AnggotaWarung::label((string) $baris->role),
                'waktu' => $this->formatWaktu($baris->logged_in_at),
            ])
            ->all();

        $warungId = (int) $warung->getKey();

        $arsips = BackupArsip::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->get();

        $drive = BackupGoogleDrive::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->first();

        $totalUkuran = $arsips->where('tujuan', BackupArsip::TUJUAN_LOKAL)
            ->where('status', BackupArsip::STATUS_SUKSES)
            ->sum('ukuran_byte');

        $kodeAktifBaris = BackupKode::aktifUntuk($warung);

        $arsipBelumSync = 0;
        foreach ($arsips->where('tujuan', BackupArsip::TUJUAN_LOKAL)->where('status', BackupArsip::STATUS_SUKSES) as $lokal) {
            $sudahAda = BackupArsip::withoutGlobalScope('warung')
                ->where('warung_id', $warungId)
                ->where('tujuan', BackupArsip::TUJUAN_GOOGLE_DRIVE)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->where('nama_berkas', $lokal->nama_berkas)
                ->exists();

            if (! $sudahAda) {
                $arsipBelumSync++;
            }
        }

        $idsHasilCari = session('backup_hasil_cari_ids');
        $arsipHasilCari = null;
        $kodeCariId = null;

        if (is_array($idsHasilCari) && $idsHasilCari !== []) {
            $kodeCariId = (int) session('backup_hasil_cari_kode_id');
            $arsipHasilCari = BackupArsip::withoutGlobalScope('warung')
                ->whereIn('id', array_map('intval', $idsHasilCari))
                ->where('kode_id', $kodeCariId)
                ->where('tujuan', BackupArsip::TUJUAN_LOKAL)
                ->where('status', BackupArsip::STATUS_SUKSES)
                ->orderByDesc('dibuat_pada')
                ->orderByDesc('id')
                ->get();
        }

        return array_merge([
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warung' => $warung,
            'anggota' => $anggota,
            'peranTersedia' => AnggotaWarung::SEMUA_PERAN,
            'logAkses' => $logAkses,
            'arsips' => $arsips,
            'drive' => $drive,
            'driveTerhubung' => $drive !== null && $drive->terhubung(),
            'warungKosong' => $this->warungKosong($pengguna),
            'totalUkuranLokal' => (int) $totalUkuran,
            'kuotaLokalByte' => (int) config('backup.kuota_lokal_byte', 2 * 1024 * 1024 * 1024),
            'kodeAktif' => (string) $kodeAktifBaris->kode,
            'kodeSebelumnya' => BackupKode::sebelumnyaUntuk($warung),
            'arsipBelumSync' => $arsipBelumSync,
            'arsipHasilCari' => $arsipHasilCari,
            'kodeCariId' => $kodeCariId,
        ], $tambahan);
    }

    private function formatWaktu(mixed $waktu): string
    {
        if ($waktu === null || $waktu === '') {
            return '-';
        }

        $carbon = $waktu instanceof Carbon ? $waktu : Carbon::parse((string) $waktu);

        $hari = [
            'Sunday' => 'Minggu',
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
        ][$carbon->format('l')] ?? $carbon->format('l');

        return $hari.', '.$carbon->format('d/m/Y H:i:s');
    }
}
