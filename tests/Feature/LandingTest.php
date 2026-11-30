<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Landing shell publik (Sesi S1): root `/` kini merender halaman landing,
 * bukan lagi redirect ke laman Warung. Yang diuji hanya struktur yang
 * dijanjikan sesi ini (top-bar + hero); isi lanjutan menyusul di S2/S4.
 * Tanpa RefreshDatabase: landing tidak menyentuh DB sama sekali.
 */
class LandingTest extends TestCase
{
    public function test_landing_tampil_dengan_brand_menu_dan_lonceng(): void
    {
        $respons = $this->get('/');

        $respons->assertOk();

        // Brand + menu tengah.
        $respons->assertSee('Warungku', false);
        $respons->assertSee('Home', false);
        $respons->assertSee('Masuk', false);

        // Hero: CTA Masuk & Daftar.
        $respons->assertSee('Daftar', false);

        // Lonceng placeholder (aria-label) beserta teks kosongnya.
        $respons->assertSee('Notifikasi', false);
        $respons->assertSee('Belum ada notifikasi', false);

        // Markup href eksplisit (bukan substring longgar) supaya hilangnya
        // link menu tengah tidak lolos dari asersi. Warungku memakai route()
        // agar satu sumber kebenaran dengan rutenya.
        $respons->assertSee('href="'.url('/masuk').'"', false);
        $respons->assertSee('href="'.route('warungku.index').'"', false);
        $respons->assertSee('href="'.url('/daftar').'"', false);
    }

    public function test_root_tidak_lagi_redirect_ke_laman_warung(): void
    {
        $respons = $this->get('/');

        $respons->assertStatus(200);
        $respons->assertSee('Satu akun untuk semua warungmu.', false);
    }

    public function test_topbar_memakai_class_menu_tengah(): void
    {
        // Center-aligned dicek lewat CSS; di sisi HTML cukup pastikan class
        // menu-tengah ada sehingga aturan CSS itu menempel.
        $this->get('/')->assertOk()->assertSee('menu-tengah', false);
    }

    public function test_rute_warung_masuk_lama_dialihkan_ke_masuk(): void
    {
        // Rute dialihkan ke laman masuk pengguna sejak sesi S2.
        $this->get('/warung/masuk')->assertRedirect(route('pengguna.masuk'));
    }
}
