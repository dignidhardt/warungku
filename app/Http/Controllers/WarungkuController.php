<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Warung;
use App\Services\PembuatWarung;
use App\Services\SesiWarung;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tab Warungku: daftar warung yang boleh dibuka akun pengguna, form buat
 * warung baru, dan gerbang memilih warung aktif.
 *
 * Semua aksi hanya untuk pengguna platform (guard `pengguna`); penjagaannya
 * ada di middleware EnsurePengguna pada rute. Memilih warung memakai alur lama
 * `/warung/user/login` (Admin/Kasir/Gudang) — alur panel tidak diubah.
 */
class WarungkuController extends Controller
{
    public function index()
    {
        $pengguna = Auth::guard('pengguna')->user();

        $warungs = $pengguna->warungs()->orderBy('nama')->get();

        return view('warungku.index', [
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warungs' => $warungs,
            'jumlahAnggota' => $this->jumlahAnggota($warungs->modelKeys()),
        ]);
    }

    public function buat(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $nama = trim($data['nama']);

        // Unik tanpa membedakan kapitalisasi: "Warung Adi" = "warung adi".
        $namaDipakai = Warung::query()
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->exists();

        if ($namaDipakai) {
            throw ValidationException::withMessages([
                'nama' => 'Nama warung sudah dipakai.',
            ]);
        }

        $pengguna = Auth::guard('pengguna')->user();

        try {
            $warung = app(PembuatWarung::class)->buat($pengguna, $nama, $data['password']);
        } catch (QueryException $e) {
            // Hanya galat duplikat (SQLSTATE 23000) yang diterjemahkan jadi
            // pesan validasi. Galat lain — mis. bentrokan users.username atau
            // users.email, atau galat seed — dibiarkan naik sebagai 500 asli,
            // bukan pesan "nama sudah dipakai" yang menyesatkan.
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            throw ValidationException::withMessages([
                'nama' => 'Nama warung sudah dipakai.',
            ]);
        }

        $username = User::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('role', User::ROLE_ADMIN)
            ->value('username');

        return redirect()
            ->route('warungku.index')
            ->with('success', "Warung berhasil dibuat. Login panel dengan admin pertama: {$username}");
    }

    public function pilih(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        // Wajib punya baris pivot (peran apa pun) dan warung harus aktif.
        // Tanpa itu guard `warung` TIDAK boleh diset.
        if (! $pengguna->aksesWarung((int) $warung->getKey()) || ! $warung->aktif) {
            return back()->with('error', 'Kamu tidak punya akses ke warung ini.');
        }

        app(SesiWarung::class)->masukSesi($request, $warung);

        return redirect()->route('warung.user.login');
    }

    /**
     * Jumlah anggota per warung dalam SATU query agregat (hindari N+1).
     *
     * @param  list<int|string>  $warungIds
     * @return array<int, int>
     */
    private function jumlahAnggota(array $warungIds): array
    {
        if ($warungIds === []) {
            return [];
        }

        $baris = DB::table('anggota_warung')
            ->select('warung_id')
            ->selectRaw('COUNT(*) as jumlah')
            ->whereIn('warung_id', $warungIds)
            ->groupBy('warung_id')
            ->get();

        $hasil = [];

        foreach ($baris as $item) {
            $hasil[(int) $item->warung_id] = (int) $item->jumlah;
        }

        return $hasil;
    }
}
