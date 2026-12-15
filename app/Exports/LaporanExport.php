<?php

namespace App\Exports;

use App\Services\LaporanService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class LaporanExport implements FromView, ShouldAutoSize
{
    public function __construct(
        private readonly Carbon $dari,
        private readonly Carbon $sampai
    ) {}

    public function view(): View
    {
        // Dihitung lewat service yang sama dengan halaman laporan, supaya
        // angka di Excel tidak mungkin berbeda dari yang tampil di layar.
        $laporan = app(LaporanService::class);
        $transaksi = $laporan->transaksiRentang($this->dari, $this->sampai);

        return view('laporan.excel', [
            'transaksi' => $transaksi,
            'ringkasan' => $laporan->ringkasan($transaksi),
            'dariLabel' => $this->dari->translatedFormat('d M Y'),
            'sampaiLabel' => $this->sampai->translatedFormat('d M Y'),
            'namaToko' => config('warungku.nama_toko'),
        ]);
    }
}
