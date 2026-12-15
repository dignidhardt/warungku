<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UmpanBalikHalamanTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_bisa_mengirim_suara_suka(): void
    {
        $respons = $this->from('/')->post('/umpan-balik', [
            'suara' => 'suka',
            'halaman' => '/',
        ]);

        $respons->assertRedirect();
        $this->assertDatabaseHas('umpan_balik_halamans', [
            'halaman' => '/',
            'suara' => 'suka',
        ]);
    }

    public function test_tamu_bisa_mengirim_suara_tidak_suka(): void
    {
        $respons = $this->from('/')->post('/umpan-balik', [
            'suara' => 'tidak_suka',
            'halaman' => '/',
        ]);

        $respons->assertRedirect();
        $this->assertDatabaseHas('umpan_balik_halamans', [
            'halaman' => '/',
            'suara' => 'tidak_suka',
        ]);
    }

    public function test_suara_tidak_valid_ditolak(): void
    {
        $respons = $this->from('/')->post('/umpan-balik', [
            'suara' => 'netral',
            'halaman' => '/',
        ]);

        $respons->assertSessionHasErrors('suara');
        $this->assertDatabaseCount('umpan_balik_halamans', 0);
    }

    public function test_halaman_kosong_ditolak(): void
    {
        $respons = $this->from('/')->post('/umpan-balik', [
            'suara' => 'suka',
        ]);

        $respons->assertSessionHasErrors('halaman');
        $this->assertDatabaseCount('umpan_balik_halamans', 0);
    }

    public function test_setelah_suara_tampil_pesan_terima_kasih_tanpa_tombol(): void
    {
        $this->from('/')->post('/umpan-balik', [
            'suara' => 'suka',
            'halaman' => '/',
        ])->assertRedirect();

        $respons = $this->get('/');

        $respons->assertOk();
        $respons->assertSee('Terima kasih, masukannya sudah tercatat.', false);
        $respons->assertDontSee('name="suara"', false);
    }
}
