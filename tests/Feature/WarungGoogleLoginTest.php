<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Rute Google warung pasca S2: seluruh alur Google WARUNG (redirect
 * persetujuan, callback, binding google_id warung, tombol di laman masuk
 * warung, throttle rute) DIHAPUS. Rute `/auth/google/warung` kini hanya
 * redirect 302 ke laman masuk pengguna; alur Google terkini ter-cover
 * test `test_callback_*` & `test_tombol_google_*` di PenggunaAuthTest.
 */
class WarungGoogleLoginTest extends TestCase
{
    public function test_rute_google_warung_dialihkan_ke_laman_masuk_pengguna(): void
    {
        $this->get('/auth/google/warung')->assertRedirect(route('pengguna.masuk'));
    }
}
