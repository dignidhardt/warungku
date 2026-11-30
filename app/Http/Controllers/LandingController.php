<?php

namespace App\Http\Controllers;

/**
 * Landing page publik: halaman pertama sebelum pengguna masuk ke panel
 * warung. Sesi S1 hanya menyediakan shell (top-bar + hero); isi Home dan
 * tautan akun menyusul di sesi berikutnya.
 */
class LandingController extends Controller
{
    public function home()
    {
        // `aktif` diturunkan ke layout lewat data view (extends ikut
        // membagikan data) untuk menandai tab yang sedang dibuka.
        return view('landing.home', ['aktif' => 'home']);
    }
}
