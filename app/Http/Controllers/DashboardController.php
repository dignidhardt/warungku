<?php

namespace App\Http\Controllers;

use App\Services\LaporanService;
use App\Support\GrafikMetrik;
use App\Support\RentangTanggal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke(Request $request, LaporanService $laporan)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dari = $rentang['dari'];
        $sampai = $rentang['sampai'];

        $labaRugi = $laporan->labaRugiRentang($dari, $sampai);

        $awalBulan = $dari->copy()->startOfMonth();
        $seri = $laporan->seriHarianBulan($awalBulan);
        $hariIni = Carbon::today();

        $definisi = [
            'omzet' => ['judul' => 'Omzet', 'kolom' => 'penjualan'],
            'omzet_bersih' => ['judul' => 'Omzet Bersih', 'kolom' => 'omzet_bersih'],
            'laba_kotor' => ['judul' => 'Laba Kotor', 'kolom' => 'laba_kotor'],
            'laba_bersih' => ['judul' => 'Laba Bersih', 'kolom' => 'laba_bersih'],
        ];

        $info = [
            'omzet' => null,
            'omzet_bersih' => $labaRugi['jumlah_transaksi'].' nota',
            'laba_kotor' => 'HPP '.uang($labaRugi['hpp']),
            'laba_bersih' => 'Setelah biaya operasional',
        ];

        $metrik = [];

        foreach ($definisi as $kunci => $baris) {
            $seriMetrik = [];
            foreach ($seri['harian'] as $hari => $dataHari) {
                $seriMetrik[$hari] = $dataHari === null ? null : (int) $dataHari[$baris['kolom']];
            }

            $metrik[] = [
                'kunci' => $kunci,
                'judul' => $baris['judul'],
                'nilai' => (int) $labaRugi[$baris['kolom']],
                'rupiah' => true,
                'info' => $info[$kunci],
                'seri' => $seriMetrik,
                'grafik' => GrafikMetrik::susun($seriMetrik, $awalBulan, $hariIni),
            ];
        }

        return view('home', [
            'metrik' => $metrik,
            'bulanGrafik' => $seri['bulan'],
            'dariInput' => $rentang['dariInput'],
            'sampaiInput' => $rentang['sampaiInput'],
        ]);
    }
}
