<?php

namespace App\Http\Controllers;

use App\Models\AnggotaWarung;
use App\Models\Notifikasi;
use App\Models\Pengguna;
use App\Models\User;
use App\Models\Warung;
use App\Services\PembuatWarung;
use App\Services\SesiWarung;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

        // Seluruh baris pivot milik pengguna (AKTIF maupun PENDING): undangan
        // yang belum dijawab tetap perlu terlihat agar pengguna tahu harus
        // menerimanya lewat tombol Surat.
        $warungs = $pengguna->warungs()->orderBy('nama')->get();

        // Dua container di laman: peran admin = "Warungku", kasir/gudang =
        // "Warung Rekan". Pemisahan dilakukan di sini supaya view tinggal
        // merender dua daftar; penomoran 1..n dihitung oleh loop view.
        // Undangan PENDING tidak masuk container Warungku (tak boleh
        // konfigurasi); ia tampil di Warung Rekan dengan lencana Menunggu.
        $warungAdmin = $warungs
            ->filter(fn (Warung $warung) => $warung->pivot->peran === AnggotaWarung::PERAN_ADMIN
                && $warung->pivot->status === AnggotaWarung::STATUS_AKTIF)
            ->values();

        $warungRekan = $warungs
            ->reject(fn (Warung $warung) => $warung->pivot->peran === AnggotaWarung::PERAN_ADMIN
                && $warung->pivot->status === AnggotaWarung::STATUS_AKTIF)
            ->values();

        return view('warungku.index', [
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warungs' => $warungs,
            'warungAdmin' => $warungAdmin,
            'warungRekan' => $warungRekan,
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
            ->with('success', "Warung berhasil dibuat. Admin pertama: {$username}");
    }

    public function pilih(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        // Wajib punya baris pivot berstatus AKTIF dan warung harus aktif.
        // Tanpa itu guard `warung` TIDAK boleh diset. Undangan PENDING belum
        // memberi akses: pesan mengarahkan ke tombol Surat. Tanpa baris sama
        // sekali → pesan "tidak punya akses".
        $keanggotaan = $pengguna->warungs()
            ->where('warungs.id', $warung->getKey())
            ->wherePivot('status', AnggotaWarung::STATUS_AKTIF)
            ->first();

        if ($keanggotaan === null) {
            $adaUndangan = $pengguna->warungs()
                ->where('warungs.id', $warung->getKey())
                ->wherePivot('status', AnggotaWarung::STATUS_PENDING)
                ->exists();

            if ($adaUndangan) {
                return back()->with('error', 'Terima undangan ini dulu lewat tombol Surat.');
            }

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

        // Sudah ada baris pivot untuk warung ini? Bedakan dua keadaan:
        // - AKTIF  → sudah jadi anggota sungguhan;
        // - PENDING → undangannya masih menunggu jawaban.
        $pivotTarget = DB::table('anggota_warung')
            ->where('pengguna_id', $target->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();

        if ($pivotTarget !== null) {
            if ((string) $pivotTarget->status === AnggotaWarung::STATUS_PENDING) {
                return back()->with('error', "Undangan untuk {$target->nama} masih menunggu jawaban.");
            }

            return back()->with('error', 'Pengguna sudah jadi anggota warung ini.');
        }

        if (! $warung->aktif) {
            return back()->with('error', 'Warung ini tidak aktif.');
        }

        // Undangan baru = baris pivot PENDING berperan Kasir. syncWithoutDetaching
        // idempoten bila ada request balapan; UNIQUE(pengguna_id, warung_id)
        // menjadi penjaga terakhir di DB. Balapan yang benar-benar serentak bisa
        // kena 23000 sebelum sempat mengecek — terjemahkan ke pesan jelas.
        try {
            $target->warungs()->syncWithoutDetaching([
                $warung->getKey() => [
                    'peran' => AnggotaWarung::PERAN_KASIR,
                    'status' => AnggotaWarung::STATUS_PENDING,
                ],
            ]);
        } catch (QueryException $e) {
            // getCode() = SQLSTATE ('23000' untuk duplikat); errorInfo[1] adalah
            // kode DRIVER (MySQL 1062 / SQLite 19) — jangan dicampur.
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            return back()->with('error', 'Pengguna sudah diundang atau sudah jadi anggota warung ini.');
        }

        // Kabari pengguna yang diundang (nama mentah disimpan; view meng-escape
        // lewat {{ }}). Judul/isi dipangkas agar muat kolom string(100/255).
        Notifikasi::kirim(
            (int) $target->getKey(),
            'UNDANGAN',
            Str::limit("Undangan dari {$pengguna->nama}", 100, ''),
            Str::limit("{$pengguna->nama} mengundangmu bergabung ke {$warung->nama}.", 255, '')
        );

        return back()->with(
            'success',
            "Undangan terkirim ke {$target->nama} untuk bergabung ke {$warung->nama}. Peran awalnya Kasir dan bisa diubah di menu Anggota."
        );
    }

    /**
     * Terima undangan warung yang masih PENDING.
     *
     * Hanya baris pivot milik pengguna login yang boleh dijawab; tidak ada
     * baris PENDING → pesan polos, bukan 403. Setelah AKTIF, para admin warung
     * diberi notifikasi agar tahu undangan dijawab.
     */
    public function terimaUndangan(Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $pivot = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('status', AnggotaWarung::STATUS_PENDING)
            ->first();

        if ($pivot === null) {
            return back()->with('error', 'Tidak ada undangan menunggu.');
        }

        DB::table('anggota_warung')
            ->where('id', $pivot->id)
            ->update([
                'status' => AnggotaWarung::STATUS_AKTIF,
                'updated_at' => now(),
            ]);

        $this->notifikasiAdmin(
            $warung,
            'UNDANGAN_DITERIMA',
            'Undangan diterima',
            "{$pengguna->nama} menerima undangan bergabung ke {$warung->nama}."
        );

        return redirect()
            ->route('warungku.index')
            ->with('success', "Kamu bergabung ke {$warung->nama}.");
    }

    /**
     * Tolak undangan warung: baris pivot PENDING dihapus, admin dikabari.
     */
    public function tolakUndangan(Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $pivot = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('status', AnggotaWarung::STATUS_PENDING)
            ->first();

        if ($pivot === null) {
            return back()->with('error', 'Tidak ada undangan menunggu.');
        }

        DB::table('anggota_warung')->where('id', $pivot->id)->delete();

        $this->notifikasiAdmin(
            $warung,
            'UNDANGAN_DITOLAK',
            'Undangan ditolak',
            "{$pengguna->nama} menolak undangan bergabung ke {$warung->nama}."
        );

        return redirect()
            ->route('warungku.index')
            ->with('success', "Undangan ke {$warung->nama} ditolak.");
    }

    /**
     * Tandai semua notifikasi pengguna login sudah dibaca.
     *
     * Dipicu tombol eksplisit di footer panel lonceng (membuka panel saja
     * TIDAK menandai). Setelah ini badge & panel kosong sampai ada
     * notifikasi baru.
     */
    public function tandaiNotifikasiDibaca()
    {
        $pengguna = Auth::guard('pengguna')->user();

        Notifikasi::query()
            ->where('pengguna_id', $pengguna->getKey())
            ->belumDibaca()
            ->update(['dibaca_at' => now()]);

        return back();
    }

    /**
     * Laman Konfigurasi Warung: kelola anggota (ganti peran/hapus), undang
     * anggota baru, dan lihat log akses warung.
     *
     * Hanya admin warung ini (baris pivot AKTIF) yang boleh membuka; selain
     * itu 403.
     */
    public function konfigurasi(Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $pivotAdmin = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->first();

        if ($pivotAdmin === null) {
            abort(403, 'Hanya admin warung yang bisa membuka konfigurasi.');
        }

        // Anggota AKTIF warung ini beserta UID publiknya. Diurutkan agar
        // baris admin (pengundang & admin lain) tampil lebih dulu.
        $anggota = DB::table('anggota_warung as aw')
            ->join('penggunas as p', 'p.id', '=', 'aw.pengguna_id')
            ->where('aw.warung_id', $warung->getKey())
            ->where('aw.status', AnggotaWarung::STATUS_AKTIF)
            ->orderByRaw("CASE WHEN aw.peran = ? THEN 0 ELSE 1 END", [AnggotaWarung::PERAN_ADMIN])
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

        // Log akses warung: login_logs terbaru dulu. `user_id` bisa null
        // (login warung lama) atau sudah terhapus (nullOnDelete).
        $logAkses = DB::table('login_logs as ll')
            ->leftJoin('users as u', 'u.id', '=', 'll.user_id')
            ->where('ll.warung_id', $warung->getKey())
            ->orderByDesc('ll.logged_in_at')
            ->orderByDesc('ll.id')
            ->limit(50)
            ->get(['ll.role', 'll.logged_in_at', 'u.name'])
            ->map(fn ($baris) => [
                'nama' => $baris->name !== null ? (string) $baris->name : AnggotaWarung::label((string) $baris->role),
                'waktu' => $this->formatWaktu($baris->logged_in_at),
            ])
            ->all();

        return view('warungku.konfigurasi', [
            'aktif' => 'warungku',
            'pengguna' => $pengguna,
            'warung' => $warung,
            'anggota' => $anggota,
            'logAkses' => $logAkses,
        ]);
    }

    /**
     * Ganti peran anggota (Kasir/Gudang) dari laman Konfigurasi Warung.
     *
     * Hanya baris pivot AKTIF warung ini yang bukan admin yang boleh diubah;
     * `users.role` ikut disinkronkan bila akun panelnya sudah ada.
     */
    public function ubahPeranKonfigurasi(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $this->pastikanAdminWarung($pengguna, $warung);

        $data = $request->validate([
            'keanggotaan' => ['required', 'integer'],
            'peran' => ['required', 'string', Rule::in([AnggotaWarung::PERAN_KASIR, AnggotaWarung::PERAN_GUDANG])],
        ]);

        $baris = DB::table('anggota_warung')
            ->where('id', (int) $data['keanggotaan'])
            ->where('warung_id', $warung->getKey())
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->first();

        if ($baris === null || $baris->peran === AnggotaWarung::PERAN_ADMIN) {
            return back()->with('error', 'Anggota itu tidak bisa diubah perannya.');
        }

        DB::table('anggota_warung')
            ->where('id', $baris->id)
            ->update(['peran' => $data['peran'], 'updated_at' => now()]);

        // Sinkronkan akun panel bila sudah ada (tidak membuat baru).
        User::withoutGlobalScope('warung')
            ->where('pengguna_id', $baris->pengguna_id)
            ->where('warung_id', $warung->getKey())
            ->update(['role' => $data['peran']]);

        return redirect()
            ->route('warungku.konfigurasi', $warung)
            ->with('success', 'Peran anggota berhasil diperbarui.');
    }

    /**
     * Hapus anggota dari warung (baris pivot AKTIF + akun panel pasangan ini)
     * lalu kabari pengguna lewat notifikasi AKSES_DIHAPUS.
     */
    public function hapusAnggotaKonfigurasi(Request $request, Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $this->pastikanAdminWarung($pengguna, $warung);

        $data = $request->validate([
            'keanggotaan' => ['required', 'integer'],
        ]);

        $baris = DB::table('anggota_warung')
            ->where('id', (int) $data['keanggotaan'])
            ->where('warung_id', $warung->getKey())
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->first();

        if ($baris === null) {
            return back()->with('error', 'Anggota itu tidak ditemukan.');
        }

        // Admin tidak boleh menghapus dirinya sendiri (bisa mengunci warung).
        if ((int) $baris->pengguna_id === (int) $pengguna->getKey()) {
            return back()->with('error', 'Kamu tidak bisa menghapus dirimu sendiri dari warung.');
        }

        DB::table('anggota_warung')->where('id', $baris->id)->delete();

        // Akun panel pasangan (pengguna, warung) ikut dihapus — login lain
        // milik pengguna di warung lain tidak tersentuh.
        User::withoutGlobalScope('warung')
            ->where('pengguna_id', $baris->pengguna_id)
            ->where('warung_id', $warung->getKey())
            ->delete();

        $nama = DB::table('penggunas')->where('id', $baris->pengguna_id)->value('nama');
        $nama = $nama !== null ? (string) $nama : 'Anggota';

        Notifikasi::kirim(
            (int) $baris->pengguna_id,
            'AKSES_DIHAPUS',
            Str::limit('Akses warung dihapus', 100, ''),
            Str::limit("Aksesmu ke {$warung->nama} dihapus.", 255, '')
        );

        return redirect()
            ->route('warungku.konfigurasi', $warung)
            ->with('success', "{$nama} dihapus dari {$warung->nama}.");
    }

    /**
     * Keluar dari warung rekan: hapus baris pivot AKTIF milik pengguna login,
     * lalu kabari semua admin warung.
     */
    public function keluar(Warung $warung)
    {
        $pengguna = Auth::guard('pengguna')->user();

        $pivot = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->first();

        if ($pivot === null) {
            return back()->with('error', 'Kamu bukan anggota aktif warung ini.');
        }

        DB::table('anggota_warung')->where('id', $pivot->id)->delete();

        $this->notifikasiAdmin(
            $warung,
            'ANGGOTA_KELUAR',
            'Anggota keluar',
            "{$pengguna->nama} keluar dari {$warung->nama}."
        );

        return redirect()
            ->route('warungku.index')
            ->with('success', "Kamu keluar dari {$warung->nama}.");
    }

    /**
     * Tolak (403) bila pengguna bukan admin AKTIF warung ini.
     */
    private function pastikanAdminWarung(Pengguna $pengguna, Warung $warung): void
    {
        $admin = DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->exists();

        if (! $admin) {
            abort(403, 'Hanya admin warung yang bisa mengelola anggota.');
        }
    }

    /**
     * Format waktu log: "Senin, 02/12/2026 14:05:09" (hari Indonesia).
     */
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

    /**
     * Kirim notifikasi ke SEMUA admin warung (bisa lebih dari satu).
     */
    private function notifikasiAdmin(Warung $warung, string $tipe, string $judul, string $isi): void
    {
        $adminIds = DB::table('anggota_warung')
            ->where('warung_id', $warung->getKey())
            ->where('peran', AnggotaWarung::PERAN_ADMIN)
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->pluck('pengguna_id');

        foreach ($adminIds as $adminId) {
            Notifikasi::kirim(
                (int) $adminId,
                $tipe,
                Str::limit($judul, 100, ''),
                Str::limit($isi, 255, '')
            );
        }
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
            ->where('status', AnggotaWarung::STATUS_AKTIF)
            ->groupBy('warung_id')
            ->get();

        $hasil = [];

        foreach ($baris as $item) {
            $hasil[(int) $item->warung_id] = (int) $item->jumlah;
        }

        return $hasil;
    }
}
