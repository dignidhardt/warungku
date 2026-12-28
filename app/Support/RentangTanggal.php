<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RentangTanggal
{
    /**
     * Putuskan rentang tanggal dari query string request.
     *
     * Urutan prioritas:
     * 1. `rentang` valid: preset tombol (31 Hari, Bulan ini, Hari ini,
     *    Minggu ini, 7 Hari) — sama persis dengan peta di KeuanganController.
     * 2. `dari` dan `sampai` keduanya valid (YYYY-MM-DD + checkdate) →
     *    dipakai; bila `dari` > `sampai`, tukar.
     * 3. `tanggal` valid → dari = sampai = tanggal.
     * 4. `periode` YYYY-MM dengan bulan 1..12 → rentang bulan itu.
     * 5. Ada `bulan` atau `tahun` → pakai nilai valid (bulan 1..12,
     *    tahun 2000..2999) dengan default bulan/tahun berjalan; bila salah
     *    satu tidak valid → abaikan keduanya, jatuh ke default.
     * 6. Default: awal s.d. akhir bulan berjalan.
     *
     * `dari` selalu startOfDay, `sampai` selalu endOfDay.
     *
     * Awalan `$awalan` dipakai Beranda untuk memisahkan filter tiap baris
     * metrik (mis. `omzet_` → `omzet_rentang`, `omzet_dari`, ...). Tanpa
     * awalan, pembacaan query identik dengan pemakaian lama.
     *
     * @return array{dari: Carbon, sampai: Carbon, dariInput: string, sampaiInput: string}
     */
    public static function putuskan(Request $request, string $awalan = ''): array
    {
        $hariIni = Carbon::today();

        $presetRentang = [
            '31-hari' => [$hariIni->copy()->subDays(31), $hariIni->copy()],
            'hari-ini' => [$hariIni->copy(), $hariIni->copy()],
            'bulan-ini' => [$hariIni->copy()->startOfMonth(), $hariIni->copy()],
            'minggu-ini' => [$hariIni->copy()->startOfWeek(Carbon::MONDAY), $hariIni->copy()],
            '7-hari' => [$hariIni->copy()->subDays(7), $hariIni->copy()],
        ];

        $rentang = trim((string) $request->query($awalan.'rentang', ''));

        if (isset($presetRentang[$rentang])) {
            [$dari, $sampai] = $presetRentang[$rentang];
            $sampai = $sampai->copy()->endOfDay();

            return self::hasil($dari->copy()->startOfDay(), $sampai);
        }

        $dariInput = trim((string) $request->query($awalan.'dari', ''));
        $sampaiInput = trim((string) $request->query($awalan.'sampai', ''));

        $dariValid = self::tanggalValid($dariInput);
        $sampaiValid = self::tanggalValid($sampaiInput);

        if ($dariValid && $sampaiValid) {
            $dari = Carbon::createFromFormat('Y-m-d', $dariInput)->startOfDay();
            $sampai = Carbon::createFromFormat('Y-m-d', $sampaiInput)->startOfDay();

            if ($dari->gt($sampai)) {
                [$dari, $sampai] = [$sampai, $dari];
            }

            return self::hasil($dari, $sampai->copy()->endOfDay());
        }

        $tanggal = trim((string) $request->query($awalan.'tanggal', ''));

        if (self::tanggalValid($tanggal)) {
            $dari = Carbon::createFromFormat('Y-m-d', $tanggal)->startOfDay();

            return self::hasil($dari, $dari->copy()->endOfDay());
        }

        $periode = trim((string) $request->query($awalan.'periode', ''));

        if (preg_match('/^(\d{4})-(\d{2})$/', $periode, $cocokPeriode)
            && (int) $cocokPeriode[2] >= 1 && (int) $cocokPeriode[2] <= 12) {
            $mulai = Carbon::create((int) $cocokPeriode[1], (int) $cocokPeriode[2], 1)->startOfDay();

            return self::hasil($mulai, $mulai->copy()->endOfMonth()->endOfDay());
        }

        if ($request->query($awalan.'bulan') !== null || $request->query($awalan.'tahun') !== null) {
            $bulanMentah = $request->query($awalan.'bulan');
            $tahunMentah = $request->query($awalan.'tahun');

            $bulanValid = $bulanMentah === null
                || (is_numeric($bulanMentah) && (int) $bulanMentah >= 1 && (int) $bulanMentah <= 12);
            $tahunValid = $tahunMentah === null
                || (is_numeric($tahunMentah) && (int) $tahunMentah >= 2000 && (int) $tahunMentah <= 2999);

            if ($bulanValid && $tahunValid) {
                $bulan = $bulanMentah !== null ? (int) $bulanMentah : (int) now()->month;
                $tahun = $tahunMentah !== null ? (int) $tahunMentah : (int) now()->year;

                $mulai = Carbon::create($tahun, $bulan, 1)->startOfDay();

                return self::hasil($mulai, $mulai->copy()->endOfMonth()->endOfDay());
            }
        }

        return self::hasil(
            now()->startOfMonth()->startOfDay(),
            now()->endOfMonth()->endOfDay()
        );
    }

    private static function tanggalValid(string $nilai): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $cocok) === 1
            && checkdate((int) $cocok[2], (int) $cocok[3], (int) $cocok[1]);
    }

    /**
     * @return array{dari: Carbon, sampai: Carbon, dariInput: string, sampaiInput: string}
     */
    private static function hasil(Carbon $dari, Carbon $sampai): array
    {
        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'dariInput' => $dari->toDateString(),
            'sampaiInput' => $sampai->toDateString(),
        ];
    }
}
