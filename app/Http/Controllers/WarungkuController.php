<?php

namespace App\Http\Controllers;

use App\Models\AnggotaWarung;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\PembuatWarung;
use App\Services\SesiWarung;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tab Warungku: daftar warung yang boleh dibuka akun pengguna, form buat
 * warung baru, dan gerbang memilih warung aktif.
 *
 * Semua aksi hanya untuk pengguna platform (guard `pengguna`); penjagaannya
 * ada di middleware EnsurePengguna pada rute.
 *
 * Sejak patch login terpadu, memilih warung TIDAK lagi menuju laman login
 * staf: akun panel (`users`) diprovision otomatis per pasangan
 * (pengguna, warung), perannya disinkronkan dari pivot `anggota_warung`, lalu
 * pengguna langsung masuk panel (guard `web` + sesi warung) menuju Beranda.
 */
class WarungkuController extends Controller
{
    public function index()
    {
        $pengguna = Auth::guard('pengguna')->user();

        $warungs = $pengguna->warungs()->orderBy('nama')->get();

        // Daftar anggota hanya ditampilkan pada warung yang perannya admin
        // (dulu "pemilik"). Dikumpulkan untuk SEMUA warung admin dalam satu
        // query (hindari N+1), bukan query per baris di view.
        $warungAdmin = $warungs
            ->filter(fn (Warung $warung) => $warung->pivot->peran === AnggotaWarung::PERAN_ADMIN)
            ->modelKeys();

        return view('warungku.index', [
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warungs' => $warungs,
            'jumlahAnggota' => $this->jumlahAnggota($warungs->modelKeys()),
            'anggotaWarung' => $this->anggotaPerWarung($warungAdmin),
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
            ->with('success', "Warung berhasil dibuat. Admin pertama: {$username}");
    }

    public function pilih(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        // Wajib punya baris pivot (peran apa pun) dan warung harus aktif.
        // Tanpa itu guard `warung` TIDAK boleh diset. Pesan dibedakan:
        // tanpa akses vs warung non-aktif (admin berhak tahu bedanya).
        $keanggotaan = $pengguna->warungs()
            ->where('warungs.id', $warung->getKey())
            ->first();

        if ($keanggotaan === null) {
            return back()->with('error', 'Kamu tidak punya akses ke warung ini.');
        }

        if (! $warung->aktif) {
            return back()->with('error', 'Warung ini tidak aktif.');
        }

        $peran = (string) $keanggotaan->pivot->peran;

        // Pastikan akun panel per pasangan (pengguna, warung) ada, lalu
        // sinkronkan perannya dari pivot (sumber kebenaran).
        $userPanel = $this->pastikanAkunPanel($pengguna, $warung, $peran);

        if ($userPanel === null) {
            return back()->with('error', 'Akun panel untuk warung ini gagal disiapkan. Coba lagi.');
        }

        // Sesi warung (guard `warung`) tetap dipakai seperti sebelumnya; ia
        // juga mengevict sesi web milik warung LAIN. Sesudah itu, login akun
        // panel di guard `web`.
        app(SesiWarung::class)->masukSesi($request, $warung);
        Auth::guard('web')->login($userPanel);

        // Pendengar CatatLogin (login_logs) berjalan otomatis dari login web.
        return redirect()->route('home');
    }

    /**
     * Undang pengguna lain ke warung lewat UID publiknya.
     *
     * Hanya ADMIN warung (dulu "pemilik") yang boleh mengundang. Undangan
     * memberi baris pivot peran `kasir`; akun panel dibuat otomatis saat
     * pengguna itu memilih warung (peran disinkronkan dari pivot).
     */
    public function undang(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        // Wajib admin pada pivot warung ini. Anggota lain maupun bukan
        // anggota sama-sama ditolak lewat 403 (bukan redirect).
        $keanggotaan = $pengguna->warungs()
            ->where('warungs.id', $warung->getKey())
            ->first();

        if ($keanggotaan === null || $keanggotaan->pivot->peran !== AnggotaWarung::PERAN_ADMIN) {
            abort(403, 'Hanya admin warung yang bisa mengundang anggota.');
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

        // Sudah anggota warung ini (peran apa pun, termasuk diri sendiri)?
        // Pivot UNIQUE menjamin tetap idempoten, tetapi lebih ramah memberi
        // pesan jelas ketimbang sukses palsu.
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
                $warung->getKey() => ['peran' => AnggotaWarung::PERAN_KASIR],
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
            "{$target->nama} berhasil diundang ke {$warung->nama}. Peran awalnya Kasir dan bisa diubah di menu Anggota."
        );
    }

    /**
     * Temukan atau buat akun panel (`users`) untuk pasangan (pengguna, warung),
     * lalu sinkronkan `role` dari peran pivot.
     *
     * Akun panel adalah "shell": kata sandi acak yang tak pernah diumumkan,
     * email placeholder `@warung.local` berpola username unik. Bila create
     * gagal karena duplikat (balapan), baris yang ada dipakai ulang; bila
     * masih gagal, pemanggil menerima null dan menampilkan pesan.
     */
    private function pastikanAkunPanel(Pengguna $pengguna, Warung $warung, string $peran): ?User
    {
        $role = in_array($peran, AnggotaWarung::SEMUA_PERAN, true)
            ? $peran
            : AnggotaWarung::PERAN_KASIR;

        // withoutGlobalScope: sesi panel warung lain bisa aktif saat lookup,
        // dan akun ini bisa saja terikat ke warung lain.
        $userPanel = User::withoutGlobalScope('warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();

        if ($userPanel !== null) {
            if ($userPanel->role !== $role) {
                $userPanel->forceFill(['role' => $role])->save();
            }

            return $userPanel;
        }

        $username = $this->usernameUnik($pengguna->nama);

        try {
            $userPanel = User::withoutGlobalScope('warung')->create([
                'name' => $pengguna->nama,
                'username' => $username,
                'email' => $username.'@warung.local',
                // Kata sandi acak yang tak pernah diumumkan: login lewat pilih
                // warung, bukan kata sandi akun panel.
                'password' => Str::random(40),
                'role' => $role,
                'warung_id' => $warung->getKey(),
                'pengguna_id' => $pengguna->getKey(),
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            // Balapan: baris mungkin sudah dibuat request lain. Pakai bila ada.
            $userPanel = User::withoutGlobalScope('warung')
                ->where('pengguna_id', $pengguna->getKey())
                ->where('warung_id', $warung->getKey())
                ->first();

            if ($userPanel === null) {
                Log::warning('Gagal membuat akun panel warung: '.$e->getMessage(), [
                    'pengguna_id' => $pengguna->getKey(),
                    'warung_id' => $warung->getKey(),
                ]);

                return null;
            }

            if ($userPanel->role !== $role) {
                $userPanel->forceFill(['role' => $role])->save();
            }

            return $userPanel;
        }

        // Verifikasi baris benar-benar ada (create bisa "sukses" tanpa baris
        // hanya pada kasus ekstrem); tanpa itu, jangan login ke akun hantu.
        $tersimpan = User::withoutGlobalScope('warung')->whereKey($userPanel->getKey())->exists();

        if (! $tersimpan) {
            Log::warning('Akun panel warung tidak ditemukan setelah dibuat.', [
                'pengguna_id' => $pengguna->getKey(),
                'warung_id' => $warung->getKey(),
            ]);

            return null;
        }

        return $userPanel;
    }

    /**
     * Username unik: slug nama pengguna + akhiran angka bila bentrok.
     * Dicek lintas warung (`withoutGlobalScope`) karena kolomnya UNIQUE.
     */
    private function usernameUnik(string $nama): string
    {
        $dasar = Str::slug($nama, '-') ?: 'anggota';
        $dasar = substr($dasar, 0, 40);
        $username = $dasar;
        $i = 2;

        while (User::withoutGlobalScope('warung')->where('username', $username)->exists()) {
            $username = $dasar.'-'.$i++;
        }

        return $username;
    }

    /**
     * Daftar anggota (nama + peran) untuk tiap warung dalam SATU query,
     * dikunci per id warung. Dipakai view agar tidak query per baris.
     *
     * @param  list<int|string>  $warungIds
     * @return array<int, list<array{pengguna_id: int, nama: string, peran: string}>>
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
            ->get(['anggota_warung.warung_id', 'anggota_warung.pengguna_id', 'penggunas.nama', 'anggota_warung.peran']);

        $hasil = [];

        foreach ($baris as $item) {
            $hasil[(int) $item->warung_id][] = [
                'pengguna_id' => (int) $item->pengguna_id,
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
