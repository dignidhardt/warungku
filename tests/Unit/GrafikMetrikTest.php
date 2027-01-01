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

    public function test_susun_rentang_satu_hari_satu_titik_tanpa_segmen(): void
    {
        // Hari ini versi Carbon::today() di test bisa bergeser; pakai tanggal
        // lampau yang pasti sudah lewat (2026-11-05, ada transaksi dev).
        $grafik = GrafikMetrik::susunRentang(
            ['2026-11-05' => 12000],
            Carbon::parse('2026-11-05'),
            Carbon::parse('2026-11-05')
        );

        $this->assertSame(['2026-11-05' => 12000], $grafik['nilai']);
        $this->assertCount(1, $grafik['titik']);
        $this->assertSame(0.5, $grafik['titik'][0]['x']);
        $this->assertCount(0, $grafik['segmen']);
        $this->assertSame([], $grafik['label_x']);
    }

    public function test_susun_rentang_delapan_hari_lintas_bulan(): void
    {
        $nilai = [
            '2026-11-28' => 144000,
            '2026-11-29' => 0,
            '2026-11-30' => 50000,
            '2026-12-01' => 25000,
        ];
        $grafik = GrafikMetrik::susunRentang(
            $nilai,
            Carbon::parse('2026-11-28'),
            Carbon::parse('2026-12-05')
        );

        $this->assertCount(8, $grafik['nilai']);
        // 2–5 Des masa depan relatif terhadap 28 Des? Tidak: hari ini runtime
        // adalah tanggal test berjalan; nilai yang hilang dari peta = null.
        $this->assertSame(144000, $grafik['nilai']['2026-11-28']);
        $this->assertNull($grafik['nilai']['2026-12-02']);
        $this->assertCount(5, $grafik['label_x']);
        $this->assertSame('28/11', $grafik['label_x'][0]['teks']);
        $this->assertSame('5/12', $grafik['label_x'][4]['teks']);
        $this->assertGreaterThan(0, count($grafik['segmen']));
    }

    public function test_susun_rentang_semua_nol_label_rp0(): void
    {
        $grafik = GrafikMetrik::susunRentang(
            ['2026-11-01' => 0, '2026-11-02' => 0],
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-02')
        );

        $this->assertSame(['Rp0', 'Rp0', 'Rp0'], array_column($grafik['label_y'], 'teks'));
        $this->assertCount(1, $grafik['segmen']);
    }
}
