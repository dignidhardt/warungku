<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use App\Models\Warung;
use App\Services\OtpService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Laman Pengaturan akun pengguna platform: info akun (nama, UID, telepon,
 * email) beserta indikator verifikasi dan aksi edit per baris.
 *
 * Toggle tema Gelap/Terang TIDAK lagi berada di laman ini: sejak S4 tombol
 * tema dipindah ke top-bar landing (layouts/landing.blade.php) dan berlaku
 * global. Controller ini murni mengurus data akun.
 *
 * Semua aksi edit dijaga middleware EnsurePengguna pada rute, sehingga tamu
 * tidak bisa memanggilnya. `@csrf` + throttle ada di definisi rute.
 *
 * Alur ubah telepon: nomor baru WAJIB lolos OTP (konteks server
 * `ubah-telepon`) sebelum disimpan. Nomor lama tetap utuh sampai verifikasi
 * berhasil — `periksaOtpTelepon` adalah satu-satunya titik yang menulis kolom
 * `telepon`.
 *
 * Alur ubah email: email baru WAJIB berasal dari Google yang verified
 * (marker sesi `pengguna.verifikasi.email` yang hanya diisi callback OAuth
 * setelah `verified_email`/`email_verified` Google dipastikan true). Email
 * dari klien tidak pernah dipercaya tanpa marker yang cocok.
 */
class PengaturanController extends Controller
{
    public function show()
    {
        $pengguna = Auth::guard('pengguna')->user();

        return view('pengaturan', [
            'aktif' => 'pengaturan',
            'pengguna' => $pengguna,
            // Telepon dianggap terverifikasi bila terisi: akun dibuat lewat
            // OTP, jadi tidak ada kolom penanda tersendiri untuk telepon.
            'teleponTerverifikasi' => filled($pengguna->telepon),
            'emailTerverifikasi' => (bool) $pengguna->email_terverifikasi,
        ]);
    }

    /**
     * Simpan nama baru langsung (tanpa verifikasi tambahan).
     */
    public function ubahNama(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
        ]);

        $pengguna = Auth::guard('pengguna')->user();
        $pengguna->forceFill(['nama' => trim($data['nama'])])->save();

        return redirect()
            ->route('pengaturan.show')
            ->with('success', 'Nama berhasil diperbarui.');
    }

    /**
     * Kirim OTP ke nomor baru (belum disimpan). Konteks dipaksa konstanta
     * server `ubah-telepon`; klien tidak bisa memilih konteks.
     */
    public function kirimOtpTelepon(Request $request, OtpService $otp)
    {
        $data = $request->validate([
            'telepon' => ['required', 'string', 'max:30'],
        ]);

        $pengguna = Auth::guard('pengguna')->user();
        $e164 = Warung::normalisasiTelepon($data['telepon']);

        if ($e164 === null) {
            return response()->json(['success' => false, 'message' => 'Nomor telepon tidak valid.'], 422);
        }

        if ($e164 === $pengguna->telepon) {
            return response()->json(['success' => false, 'message' => 'Nomor ini sudah menjadi nomor akunmu.'], 422);
        }

        if (Pengguna::query()
            ->where('telepon', $e164)
            ->where('id', '!=', $pengguna->getKey())
            ->exists()) {
            return response()->json(['success' => false, 'message' => 'Nomor telepon sudah dipakai akun lain.'], 422);
        }

        $hasil = $otp->kirim($data['telepon'], OtpService::KONTEKS_UBAH_TELEPON);

        return response()->json($hasil, $hasil['success'] ? 200 : 422);
    }

    /**
     * Periksa OTP nomor baru lalu simpan. Nomor lama utuh sampai titik ini.
     */
    public function periksaOtpTelepon(Request $request, OtpService $otp)
    {
        $data = $request->validate([
            'telepon' => ['required', 'string', 'max:30'],
            'kode' => ['required', 'string', 'max:10'],
        ]);

        $pengguna = Auth::guard('pengguna')->user();
        $e164 = Warung::normalisasiTelepon($data['telepon']);

        if ($e164 === null) {
            return response()->json(['success' => false, 'message' => 'Nomor telepon tidak valid.'], 422);
        }

        $sah = $otp->verifikasi($data['telepon'], $data['kode'], OtpService::KONTEKS_UBAH_TELEPON);

        if (! $sah) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi salah atau sudah kedaluwarsa.',
            ], 422);
        }

        // Tandai nomor baru lolos OTP di namespace TERPISAH dari form daftar
        // (`pengguna.verifikasi.ubah-telepon`, 5 menit, sekali pakai). Sumber
        // kebenaran untuk penyimpanan adalah penanda ini — bukan nilai mentah
        // dari request — persis pola `daftar()` yang membaca
        // `teleponTerverifikasi()`.
        Pengguna::tandaiTeleponBaruTerverifikasi($e164);
        $nomorBaru = Pengguna::teleponBaruTerverifikasi();

        if ($nomorBaru === null || ! hash_equals($nomorBaru, $e164)) {
            Pengguna::bersihkanTeleponBaruTerverifikasi();

            return response()->json(['success' => false, 'message' => 'Verifikasi tidak valid. Coba lagi.'], 422);
        }

        // Sudah nomor sendiri: tidak ada yang perlu diubah, tapi OTP sah.
        if ($nomorBaru === $pengguna->telepon) {
            Pengguna::bersihkanTeleponBaruTerverifikasi();

            return response()->json(['success' => true, 'message' => 'Nomor akun tidak berubah.']);
        }

        if (Pengguna::query()
            ->where('telepon', $nomorBaru)
            ->where('id', '!=', $pengguna->getKey())
            ->exists()) {
            Pengguna::bersihkanTeleponBaruTerverifikasi();

            return response()->json(['success' => false, 'message' => 'Nomor telepon sudah dipakai akun lain.'], 422);
        }

        try {
            $pengguna->forceFill(['telepon' => $nomorBaru])->save();
        } catch (QueryException) {
            // Race: akun lain memakai nomor ini di antara cek dan simpan.
            Pengguna::bersihkanTeleponBaruTerverifikasi();

            return response()->json(['success' => false, 'message' => 'Nomor telepon sudah dipakai akun lain.'], 422);
        }

        Pengguna::bersihkanTeleponBaruTerverifikasi();

        return response()->json(['success' => true, 'message' => 'Nomor telepon berhasil diperbarui.']);
    }

    /**
     * Simpan email baru HANYA bila sudah diverifikasi Google (marker sesi
     * cocok dengan email yang dikirim).
     */
    public function ubahEmail(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim((string) $data['email']));

        // Bukti dari Google: marker sesi pengguna yang hanya diisi callback
        // OAuth setelah email Google dipastikan terverifikasi. Tanpa marker
        // yang cocok, email dari klien tidak dipercaya.
        $terverifikasi = Pengguna::emailTerverifikasi();

        if ($terverifikasi === null || ! hash_equals($terverifikasi, $email)) {
            throw ValidationException::withMessages([
                'email' => 'Email belum diverifikasi lewat Google. Klik Verifikasi lalu coba lagi.',
            ]);
        }

        $pengguna = Auth::guard('pengguna')->user();

        if (Pengguna::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('id', '!=', $pengguna->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email sudah dipakai akun lain.',
            ]);
        }

        try {
            $pengguna->forceFill([
                'email' => $email,
                'email_terverifikasi' => true,
            ])->save();
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'email' => 'Email sudah dipakai akun lain.',
            ]);
        }

        // Marker sekali pakai.
        Pengguna::buangEmailTerverifikasi();

        return redirect()
            ->route('pengaturan.show')
            ->with('success', 'Email berhasil diverifikasi dan disimpan.');
    }
}
