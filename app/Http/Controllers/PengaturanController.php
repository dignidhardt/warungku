<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

/**
 * Laman Pengaturan akun pengguna platform: toggle tema Gelap/Terang dan info
 * akun (nama, UID, telepon, email).
 *
 * Hanya untuk pengguna yang sudah login ke guard `pengguna`; penjagaannya
 * ada di middleware EnsurePengguna pada rute.
 */
class PengaturanController extends Controller
{
    public function show()
    {
        return view('pengaturan', [
            'aktif' => 'pengaturan',
            'pengguna' => Auth::guard('pengguna')->user(),
        ]);
    }
}
