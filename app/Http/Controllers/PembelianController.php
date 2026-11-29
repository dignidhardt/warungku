<?php

namespace App\Http\Controllers;

use App\Models\Pembelian;
use App\Models\Stok;
use App\Rules\MilikWarungRule;
use App\Services\LaporanService;
use App\Services\PembelianService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Riwayat, detail, pencatatan, dan pembatalan pembelian.
 *
 * Pintu input pembelian ada di laman Inventaris; laman /pembelian hanya
 * menampilkan riwayat per bulan.
 */
class PembelianController extends Controller
{
    public function __construct(
        private readonly PembelianService $service,
        private readonly LaporanService $laporan,
    ) {}

    public function index(Request $request)
    {
        $bulan = (int) $request->input('bulan', now()->month);
        $tahun = (int) $request->input('tahun', now()->year);
        [$mulai, $selesai] = $this->laporan->rentangBulan($bulan, $tahun);

        return view('pembelian.index', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'pembelians' => Pembelian::with('user')
                ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
                ->latest('tanggal')
                ->paginate(25)
                ->withQueryString(),
            'daftarTahun' => $this->laporan->daftarTahun(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', new MilikWarungRule(Stok::class)],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.harga_beli' => ['required', 'integer', 'min:0'],
            'items.*.satuan' => ['nullable', 'string'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
        ]);

        try {
            $pembelian = $this->service->simpan(
                $data['items'],
                $data['tanggal'],
                $data['keterangan'] ?? null,
                $request->user()
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('stok.index')
            ->with('success', 'Pembelian '.$pembelian->nomor_pembelian.' tersimpan, stok sudah bertambah.');
    }

    public function show(Pembelian $pembelian)
    {
        $pembelian->load(['items.produk', 'items.supplier', 'user']);

        return view('pembelian.show', ['pembelian' => $pembelian]);
    }

    public function destroy(Request $request, Pembelian $pembelian)
    {
        try {
            $this->service->batalkan($pembelian, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('stok.index')
            ->with('success', 'Pembelian dibatalkan, stok ditarik kembali.');
    }
}
