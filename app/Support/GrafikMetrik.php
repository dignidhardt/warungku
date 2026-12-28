<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Carbon\Carbon;

/**
 * Menyusun data grafik satu metrik untuk satu bulan kalender.
 *
 * Grafik selalu punya 31 titik X (tanggal 1–31). Hari yang belum dilewati
 * (atau di luar jumlah hari bulan itu) bernilai null dan tidak menghasilkan
 * segmen/titik data. Koordinat X/Y memakai persen supaya SVG/HTML grafik
 * mengisi lebar kartu tanpa distorsi teks.
 */
final class GrafikMetrik
{
    public const JUMLAH_HARI = 31;

    /**
     * @param  array<int, array<string, int>|null>  $nilaiHarian  Kunci 1..31.
     * @return array{
     *     nilai: array<int, int|null>,
     *     min: int,
     *     max: int,
     *     label_y: list<array{persen: int, teks: string}>,
     *     segmen: list<array{dari: int, ke: int, x1: float, y1: float, x2: float, y2: float, kelas: string}>,
     *     titik: list<array{hari: int, x: float, y: float, kelas: string}>,
     *     jumlah_hari: int,
     *     hari_ini: int|null
     * }
     */
    public static function susun(array $nilaiHarian, CarbonInterface $awalBulan, ?CarbonInterface $hariIni = null): array
    {
        $awal = Carbon::instance($awalBulan)->startOfMonth();
        $hariIni = Carbon::instance($hariIni ?? Carbon::today())->startOfDay();
        $jumlahHari = (int) $awal->daysInMonth;

        $nilai = [];
        for ($hari = 1; $hari <= self::JUMLAH_HARI; $hari++) {
            $tanggalHari = $awal->copy()->addDays($hari - 1);

            $nilai[$hari] = $hari <= $jumlahHari
                && $tanggalHari->lessThanOrEqualTo($hariIni)
                && array_key_exists($hari, $nilaiHarian)
                    ? ($nilaiHarian[$hari] === null ? null : (int) $nilaiHarian[$hari])
                    : null;
        }

        $tersedia = array_values(array_filter($nilai, fn ($n) => $n !== null));
        $min = min([0, ...$tersedia]);
        $max = max([0, ...$tersedia]);

        // Semua nilai nol: beri ruang Y agar garis dan titik tetap punya sumbu.
        // Label tetap Rp0 agar tidak menyesatkan (skala internal memakai +1).
        $semuaNol = $min === $max;
        if ($semuaNol) {
            $max = $min + 1;
        }

        $rentang = $max - $min;

        $y = function (int $angka) use ($max, $rentang): float {
            return round(($max - $angka) / $rentang, 6);
        };

        $x = fn (int $hari): float => round(($hari - 0.5) / self::JUMLAH_HARI, 6);

        $hariIniDiBulanIni = $awal->isSameMonth($hariIni) ? (int) $hariIni->day : null;
        $batasTujuhHari = $hariIni->copy()->subDays(7);

        $kelasTanggal = function (CarbonInterface $tanggal) use ($hariIni, $batasTujuhHari): string {
            if ($tanggal->isSameDay($hariIni)) {
                return 'hari-ini';
            }

            if ($tanggal->greaterThanOrEqualTo($batasTujuhHari) && $tanggal->lessThan($hariIni)) {
                return 'lewat';
            }

            return 'lama';
        };

        $labelY = [
            ['persen' => 0.0, 'teks' => self::formatNominal($semuaNol ? 0 : $max)],
            ['persen' => 50.0, 'teks' => self::formatNominal($semuaNol ? 0 : (int) round(($max + $min) / 2))],
            ['persen' => 100.0, 'teks' => self::formatNominal($min)],
        ];

        $segmen = [];
        for ($hari = 2; $hari <= self::JUMLAH_HARI; $hari++) {
            $sebelum = $nilai[$hari - 1] ?? null;
            $sekarang = $nilai[$hari] ?? null;

            if ($sebelum === null || $sekarang === null) {
                continue;
            }

            $tanggal = $awal->copy()->addDays($hari - 1);

            $segmen[] = [
                'dari' => $hari - 1,
                'ke' => $hari,
                'x1' => $x($hari - 1),
                'y1' => $y($nilai[$hari - 1]),
                'x2' => $x($hari),
                'y2' => $y($sekarang),
                'kelas' => 'segmen-'.$kelasTanggal($tanggal),
            ];
        }

        $titik = [];
        foreach ($nilai as $hari => $angka) {
            if ($angka === null) {
                continue;
            }

            $tanggal = $awal->copy()->addDays($hari - 1);
            $kelas = 'titik-data';
            $jenis = $kelasTanggal($tanggal);

            if ($jenis === 'hari-ini') {
                $kelas .= ' titik-hari-ini';
            } elseif ($jenis === 'lewat') {
                $kelas .= ' titik-lewat';
            }

            $titik[] = [
                'hari' => $hari,
                'x' => $x($hari),
                'y' => $y($angka),
                'kelas' => $kelas,
            ];
        }

        return [
            'nilai' => $nilai,
            'min' => $min,
            'max' => $max,
            'label_y' => $labelY,
            'segmen' => $segmen,
            'titik' => $titik,
            'jumlah_hari' => $jumlahHari,
            'hari_ini' => $hariIniDiBulanIni,
        ];
    }

    /**
     * Nominal rupiah ringkas untuk label sumbu Y, mis. Rp1,2jt / Rp500rb.
     */
    public static function formatNominal(int $nilai): string
    {
        $tanda = $nilai < 0 ? '-Rp' : 'Rp';
        $angka = abs($nilai);

        if ($angka >= 1_000_000_000) {
            return $tanda.self::angkaRingkas($angka / 1_000_000_000).'M';
        }

        if ($angka >= 1_000_000) {
            return $tanda.self::angkaRingkas($angka / 1_000_000).'jt';
        }

        if ($angka >= 1_000) {
            return $tanda.self::angkaRingkas($angka / 1_000).'rb';
        }

        return $tanda.$angka;
    }

    private static function angkaRingkas(float $angka): string
    {
        $teks = number_format($angka, 1, ',', '.');

        return rtrim(rtrim($teks, '0'), ',');
    }
}
