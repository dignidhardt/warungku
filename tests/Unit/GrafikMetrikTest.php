<?php

namespace Tests\Unit;

use App\Support\GrafikMetrik;
use Carbon\Carbon;
use Tests\TestCase;

class GrafikMetrikTest extends TestCase
{
    public function test_bulan_29_hari_tetap_31_titik_dan_hari_ekstra_kosong(): void
    {
        // Februari 2027 punya 28 hari; sumbu tetap 1–31 dan hari 29–31 null.
        $grafik = GrafikMetrik::susun(
            [1 => 1000, 28 => 2000],
            Carbon::parse('2027-02-01'),
            Carbon::parse('2027-02-28')
        );

        $this->assertCount(31, $grafik['nilai']);
        $this->assertSame(1000, $grafik['nilai'][1]);
        $this->assertSame(2000, $grafik['nilai'][28]);
        $this->assertNull($grafik['nilai'][29]);
        $this->assertNull($grafik['nilai'][30]);
        $this->assertNull($grafik['nilai'][31]);

        $hariTitik = array_column($grafik['titik'], 'hari');
        $this->assertContains(1, $hariTitik);
        $this->assertContains(28, $hariTitik);
        $this->assertNotContains(29, $hariTitik);
        $this->assertNotContains(31, $hariTitik);
    }

    public function test_hari_masa_depan_kosong_dan_warna_sesuai_umur(): void
    {
        $grafik = GrafikMetrik::susun(
            array_fill_keys(range(1, 27), 100),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-27')
        );

        $this->assertNull($grafik['nilai'][28]);

        $kelasSegmen = [];
        foreach ($grafik['segmen'] as $segmen) {
            $kelasSegmen[$segmen['ke']] = $segmen['kelas'];
        }

        $this->assertSame('segmen-hari-ini', $kelasSegmen[27]);
        $this->assertSame('segmen-lewat', $kelasSegmen[21]);
        $this->assertSame('segmen-lewat', $kelasSegmen[20]);

        $kelasTitik = [];
        foreach ($grafik['titik'] as $titik) {
            $kelasTitik[$titik['hari']] = $titik['kelas'];
        }
        $this->assertStringContainsString('titik-hari-ini', $kelasTitik[27]);
        $this->assertStringContainsString('titik-lewat', $kelasTitik[21]);
        $this->assertNotContains(28, array_column($grafik['titik'], 'hari'));
    }

    public function test_semua_nol_memberi_label_rp0(): void
    {
        $grafik = GrafikMetrik::susun(
            [1 => 0, 2 => 0],
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-27')
        );

        $this->assertSame(['Rp0', 'Rp0', 'Rp0'], array_column($grafik['label_y'], 'teks'));
    }
}
