<?php

namespace App\Http\Controllers;

use App\Exports\LaporanExport;
use App\Services\LaporanService;
use App\Support\RentangTanggal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class LaporanController extends Controller
{
    public function index(Request $request, LaporanService $laporan)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dari = $rentang['dari'];
        $sampai = $rentang['sampai'];

        $transaksi = $laporan->transaksiRentang($dari, $sampai);

        return view('laporan.index', [
            'transaksi' => $transaksi,
            'ringkasan' => $laporan->ringkasan($transaksi),
            'hariIni' => $laporan->ringkasan($laporan->transaksiHariIni()),
            'produkTerlaris' => $laporan->produkTerlaris($transaksi),
            'dariInput' => $rentang['dariInput'],
            'sampaiInput' => $rentang['sampaiInput'],
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    public function exportExcel(Request $request)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dariInput = $rentang['dariInput'];
        $sampaiInput = $rentang['sampaiInput'];

        return Excel::download(
            new LaporanExport($rentang['dari'], $rentang['sampai']),
            "laporan-{$dariInput}_{$sampaiInput}.xlsx"
        );
    }

    public function exportPdf(Request $request, LaporanService $laporan)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dari = $rentang['dari'];
        $sampai = $rentang['sampai'];
        $dariInput = $rentang['dariInput'];
        $sampaiInput = $rentang['sampaiInput'];

        $transaksi = $laporan->transaksiRentang($dari, $sampai);

        $pdf = Pdf::loadView('laporan.pdf', [
            'transaksi' => $transaksi,
            'ringkasan' => $laporan->ringkasan($transaksi),
            'produkTerlaris' => $laporan->produkTerlaris($transaksi),
            'dariLabel' => $dari->translatedFormat('d M Y'),
            'sampaiLabel' => $sampai->translatedFormat('d M Y'),
            'namaToko' => config('warungku.nama_toko'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download("laporan-{$dariInput}_{$sampaiInput}.pdf");
    }
}
