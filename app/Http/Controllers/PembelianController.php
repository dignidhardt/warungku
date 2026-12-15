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
        // Filter satu tanggal (Y-m-d), sama seperti Riwayat Pemasukan dan
        // Pengeluaran. Tanpa tanggal valid, tampilkan semua pembelian.
        $tanggal = (string) $request->input('tanggal', '');
        $aktif = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $cocok)
            && checkdate((int) $cocok[2], (int) $cocok[3], (int) $cocok[1]);

        $query = Pembelian::with('user');

        if ($aktif) {
            $query->whereDate('tanggal', $tanggal);
        }

        return view('pembelian.index', [
            'tanggal' => $aktif ? $tanggal : null,
            'adaFilter' => $aktif,
            'pembelians' => $query
                ->latest('tanggal')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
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
