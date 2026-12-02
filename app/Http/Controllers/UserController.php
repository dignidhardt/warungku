<?php

namespace App\Http\Controllers;

use App\Models\AnggotaWarung;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kelola anggota & peran warung aktif (dulu "Manajemen Karyawan").
 *
 * Peran adalah sumber kebenaran di pivot `anggota_warung` (admin/kasir/gudang).
 * Akun panel (`users`) hanyalah shell yang disinkronkan saat anggota memilih
 * warung. Karena itu laman ini TIDAK lagi membuat akun dengan kata sandi:
 * anggota baru masuk lewat undangan UID dari tab Warungku. Yang bisa diubah
 * di sini adalah peran anggota warung.
 *
 * Semua aksi ter-scope ke warung panel aktif (middleware auth + IsAdmin);
 * tanpa warung aktif, 403.
 */
class UserController extends Controller
{
    public function index()
    {
        $warung = $this->warungAktif();

        $anggota = DB::table('anggota_warung')
            ->join('penggunas', 'penggunas.id', '=', 'anggota_warung.pengguna_id')
            ->where('anggota_warung.warung_id', $warung->getKey())
            ->orderBy('penggunas.nama')
            ->get([
                'anggota_warung.id as keanggotaan_id',
                'anggota_warung.pengguna_id',
                'anggota_warung.peran',
                'penggunas.nama',
                'penggunas.uid',
            ]);

        return view('users.index', [
            'warung' => $warung,
            'anggota' => $anggota,
            'peranTersedia' => AnggotaWarung::SEMUA_PERAN,
        ]);
    }

    /**
     * Ubah peran seorang anggota (admin/kasir/gudang).
     *
     * Minimal satu admin harus tersisa di warung: menurunkan admin terakhir
     * ditolak supaya panel tidak terkunci tanpa pengelola.
     */
    public function ubahPeran(Request $request, int $keanggotaan)
    {
        $warung = $this->warungAktif();

        $baris = DB::table('anggota_warung')
            ->where('id', $keanggotaan)
            ->where('warung_id', $warung->getKey())
            ->first();

        abort_if($baris === null, 404);

        $data = $request->validate([
            'peran' => ['required', Rule::in(AnggotaWarung::SEMUA_PERAN)],
        ]);

        $peranBaru = $data['peran'];

        // Admin terakhir tidak boleh diturunkan.
        if ($baris->peran === AnggotaWarung::PERAN_ADMIN && $peranBaru !== AnggotaWarung::PERAN_ADMIN) {
            $jumlahAdmin = DB::table('anggota_warung')
                ->where('warung_id', $warung->getKey())
                ->where('peran', AnggotaWarung::PERAN_ADMIN)
                ->count();

            if ($jumlahAdmin <= 1) {
                return back()->with('error', 'Minimal harus ada satu admin di warung ini.');
            }
        }

        DB::table('anggota_warung')
            ->where('id', $keanggotaan)
            ->update(['peran' => $peranBaru, 'updated_at' => now()]);

        // Sinkronkan shell akun panel bila sudah ada (tanpa membuat baru).
        $this->sinkronRolePanel((int) $baris->pengguna_id, (int) $warung->getKey(), $peranBaru);

        return back()->with('success', 'Peran anggota berhasil diperbarui.');
    }

    /**
     * Samakan `users.role` dengan peran pivot untuk pasangan yang sudah punya
     * akun panel. Tidak membuat akun baru — itu terjadi saat memilih warung.
     */
    private function sinkronRolePanel(int $penggunaId, int $warungId, string $peran): void
    {
        try {
            User::withoutGlobalScope('warung')
                ->where('pengguna_id', $penggunaId)
                ->where('warung_id', $warungId)
                ->update(['role' => $peran]);
        } catch (QueryException) {
            // Sinkron role adalah efek samping; kegagalan di sini tidak boleh
            // menggagalkan perubahan peran pivot yang sudah tersimpan.
        }
    }

    /**
     * Warung panel aktif; 403 bila tidak terikat warung.
     */
    private function warungAktif(): \App\Models\Warung
    {
        abort_unless(currentWarung() !== null, 403, 'Tidak terikat warung.');

        return currentWarung();
    }
}
