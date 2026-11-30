<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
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

        // Daftar anggota hanya ditampilkan pada warung yang perannya pemilik.
        // Dikumpulkan untuk SEMUA warung pemilik dalam satu query (hindari
        // N+1), bukan query per baris di view.
        $warungPemilik = $warungs
            ->filter(fn (Warung $warung) => $warung->pivot->peran === 'pemilik')
            ->modelKeys();

        return view('warungku.index', [
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warungs' => $warungs,
            'jumlahAnggota' => $this->jumlahAnggota($warungs->modelKeys()),
            'anggotaWarung' => $this->anggotaPerWarung($warungPemilik),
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
        // Tanpa itu guard `warung` TIDAK boleh diset. Pesan dibedakan:
        // tanpa akses vs warung non-aktif (pemilik berhak tahu bedanya).
        if (! $pengguna->aksesWarung((int) $warung->getKey())) {
            return back()->with('error', 'Kamu tidak punya akses ke warung ini.');
        }

        if (! $warung->aktif) {
            return back()->with('error', 'Warung ini tidak aktif.');
        }

        app(SesiWarung::class)->masukSesi($request, $warung);

        return redirect()->route('warung.user.login');
    }

    /**
     * Undang pengguna lain ke warung lewat UID publiknya.
     *
     * Hanya PEMILIK warung yang boleh mengundang. Undangan hanya memberi
     * akses ke daftar warung (baris pivot `anggota`): akun panel
     * (Admin/Kasir/Gudang) TETAP dibuat admin warung lewat menu Karyawan.
     * Itu sebabnya pesan sukses menyebut langkah tersebut agar tidak
     * menimbulkan harapan bahwa undangan otomatis membuat akun panel.
     */
    public function undang(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        // Wajib pemilik pada pivot warung ini. Anggota biasa maupun bukan
        // anggota sama-sama ditolak lewat 403 (bukan redirect).
        $keanggotaan = $pengguna->warungs()
            ->where('warungs.id', $warung->getKey())
            ->first();

        if ($keanggotaan === null || $keanggotaan->pivot->peran !== 'pemilik') {
            abort(403, 'Hanya pemilik warung yang bisa mengundang anggota.');
        }

        // Trim SEBELUM validasi supaya batas max:12 menghitung UID murni,
        // bukan spasi tempelan (UID 8 char + 6 spasi tak pantas ditolak
        // dengan pesan "terlalu panjang").
        $request->merge(['uid' => trim((string) $request->input('uid'))]);

        $data = $request->validate([
            'uid' => ['required', 'string', 'max:12'],
        ]);

        // UID tersimpan uppercase; normalisasi input agar huruf kecil + spasi
        // tetap cocok (mis. "  ab2c9dxk ").
        $uid = strtoupper(trim($data['uid']));

        $target = Pengguna::query()->where('uid', $uid)->first();

        if ($target === null) {
            return back()->with('error', 'UID tidak ditemukan. Minta kode UID yang tertera di menu Akun pengguna tersebut.');
        }

        // Sudah anggota warung ini (peran apa pun, termasuk diri sendiri atau
        // pemilik lain)? Pivot UNIQUE menjamin tetap idempoten, tetapi lebih
        // ramah memberi pesan jelas ketimbang sukses palsu.
        if ($target->aksesWarung((int) $warung->getKey())) {
            return back()->with('error', 'Pengguna sudah jadi anggota warung ini.');
        }

        if (! $warung->aktif) {
            return back()->with('error', 'Warung ini tidak aktif.');
        }

        // syncWithoutDetaching: idempoten bila ada request balapan;
        // UNIQUE(pengguna_id, warung_id) menjadi penjaga terakhir di DB.
        // Balapan yang benar-benar serentak bisa kena 23000 sebelum sempat
        // mengecek — terjemahkan ke pesan "sudah anggota", bukan 500.
        try {
            $target->warungs()->syncWithoutDetaching([
                $warung->getKey() => ['peran' => 'anggota'],
            ]);
        } catch (QueryException $e) {
            // getCode() = SQLSTATE ('23000' untuk duplikat); errorInfo[1] adalah
            // kode DRIVER (MySQL 1062 / SQLite 19) — jangan dicampur.
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            return back()->with('error', 'Pengguna sudah jadi anggota warung ini.');
        }

        return back()->with(
            'success',
            "{$target->nama} berhasil diundang ke {$warung->nama}. Untuk masuk panel, admin warung membuatkan akun Admin/Kasir/Gudang lewat menu Karyawan."
        );
    }

    /**
     * Daftar anggota (nama + peran) untuk tiap warung dalam SATU query,
     * dikunci per id warung. Dipakai view agar tidak query per baris.
     *
     * @param  list<int|string>  $warungIds
     * @return array<int, list<array{nama: string, peran: string}>>
     */
    private function anggotaPerWarung(array $warungIds): array
    {
        if ($warungIds === []) {
            return [];
        }

        $baris = DB::table('anggota_warung')
            ->join('penggunas', 'penggunas.id', '=', 'anggota_warung.pengguna_id')
            ->whereIn('anggota_warung.warung_id', $warungIds)
            ->orderBy('penggunas.nama')
            ->get(['anggota_warung.warung_id', 'penggunas.nama', 'anggota_warung.peran']);

        $hasil = [];

        foreach ($baris as $item) {
            $hasil[(int) $item->warung_id][] = [
                'nama' => (string) $item->nama,
                'peran' => (string) $item->peran,
            ];
        }

        return $hasil;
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
